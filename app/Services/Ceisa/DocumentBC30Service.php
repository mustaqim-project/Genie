<?php

namespace App\Services\Ceisa;

use App\Models\CeisaDocument;
use App\Models\CeisaReference;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class DocumentBC30Service
{
    /**
     * Generate Nomor Aju 26 digit secara atomic untuk BC 3.0 (PEB)
     * Pola: [4 digit kantor] [2 digit tipe doc: 30] [6 digit id perusahaan] [8 digit YYYYMMDD] [6 digit sequence]
     */
    public static function generateNomorAju(?string $kodeKantor = null): string
    {
        $kantor = $kodeKantor ?? config('ceisa.company.default_kode_kantor', '040300');
        $kantor4 = substr((string) $kantor, 0, 4);
        $jenisDoc = '30';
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
            // Fallback jika tabel migrasi belum tersedia
        }

        $seq = $nextFromDocs() + 1;
        return $prefix . str_pad((string) $seq, 6, '0', STR_PAD_LEFT);
    }

    /**
     * Susun Payload JSON standar resmi CEISA 4.0 untuk BC 3.0 (PEB v.0.5.29+)
     * Struktur: Flat Root Object + kompartemen header/pungutan/entitas/kesiapanBarang/bankDevisa/barang sesuai skema DJBC.
     */
    public static function buildPayload(array $data): array
    {
        $nomorAju = $data['nomor_aju'] ?? self::generateNomorAju($data['kode_kantor'] ?? null);
        $kodeKantor = (string) ($data['kode_kantor'] ?? config('ceisa.company.default_kode_kantor', '040300'));
        $kurs = (float) ($data['ndpbm'] ?? ($data['ndbm_kurs'] ?? 15850.00));
        if ($kurs <= 0) {
            $kurs = 15850.00;
        }
        $rawBarang = $data['barang'] ?? [];
        $fob = (float) ($data['fob'] ?? 0);
        if ($fob <= 0 && !empty($rawBarang) && is_array($rawBarang)) {
            $itemSumFob = 0.0;
            foreach ($rawBarang as $it) {
                $itemSumFob += (float) ($it['fob'] ?? ($it['nilai_fob'] ?? ($it['nilaiBarang'] ?? 0)));
            }
            if ($itemSumFob > 0) {
                $fob = round($itemSumFob, 2);
            }
        }
        $fobRupiah = round($fob * $kurs);
        $freight = (float) ($data['freight'] ?? 0);
        $asuransi = (float) ($data['asuransi'] ?? 0);
        $cif = $fob + $freight + $asuransi;
        $kodeValuta = strtoupper(trim((string) ($data['kode_valuta'] ?? ''))) ?: 'USD';

        // 1. Entitas Data (Eksportir, Pemilik, Penerima, Pembeli, PPJK)
        $rawEkspNpwp = trim((string) ($data['eksportir_npwp'] ?? '')) !== '' ? (string) $data['eksportir_npwp'] : (string) config('ceisa.company.npwp', '012345678012000');
        $eksportirNpwp = preg_replace('/[^0-9]/', '', $rawEkspNpwp);
        $eksportirJenisId = CeisaPayloadSerializer::resolveIdentityType($eksportirNpwp, $data['eksportir_jenis_identitas'] ?? null);
        $eksportirStatus = trim((string) ($data['eksportir_status'] ?? '')) ?: 'LAINNYA';
        $eksportirNama = trim((string) ($data['eksportir_nama'] ?? '')) !== ''
            ? trim((string) $data['eksportir_nama'])
            : (string) config('ceisa.company.name', 'PT AGUNG TRANS SOLUSINDO');
        $eksportirAlamat = trim((string) ($data['eksportir_alamat'] ?? '')) !== ''
            ? trim((string) $data['eksportir_alamat'])
            : (string) config('ceisa.company.address', 'Jl. Pelabuhan Nusantara II No. 12, Tanjung Priok, Jakarta Utara');
        $eksportirNib = trim((string) ($data['eksportir_nib'] ?? '')) !== ''
            ? trim((string) $data['eksportir_nib'])
            : (string) config('ceisa.company.nib', '9120009876543');

        $buyerNama = trim((string) ($data['buyer_nama'] ?? ($data['pembeli_nama'] ?? '')));
        $buyerAlamat = trim((string) ($data['buyer_alamat'] ?? ($data['pembeli_alamat'] ?? '')));
        $buyerNegara = strtoupper(substr(trim((string) ($data['buyer_negara'] ?? ($data['pembeli_negara'] ?? ''))), 0, 2));
        if ($buyerNegara === '' && !empty($data['negara_tujuan'])) {
            $buyerNegara = strtoupper(substr(trim((string) $data['negara_tujuan']), 0, 2));
        }

        $rawPemNpwp = trim((string) ($data['pemilik_npwp'] ?? '')) !== '' ? (string) $data['pemilik_npwp'] : $eksportirNpwp;
        $pemilikNpwp = preg_replace('/[^0-9]/', '', $rawPemNpwp);
        $pemilikJenisId = CeisaPayloadSerializer::resolveIdentityType($pemilikNpwp, $data['pemilik_jenis_identitas'] ?? null);
        $pemilikNama = trim((string) ($data['pemilik_nama'] ?? '')) ?: $eksportirNama;
        $pemilikAlamat = trim((string) ($data['pemilik_alamat'] ?? '')) ?: $eksportirAlamat;

        $consigneeNama = trim((string) ($data['consignee_nama'] ?? '')) ?: $buyerNama;
        $consigneeAlamat = trim((string) ($data['consignee_alamat'] ?? '')) ?: $buyerAlamat;
        $consigneeNegara = strtoupper(substr(trim((string) ($data['consignee_negara'] ?? '')), 0, 2)) ?: $buyerNegara;

        $ppjkNpwp = preg_replace('/[^0-9]/', '', (string) ($data['ppjk_npwp'] ?? ''));
        $ppjkNama = trim((string) ($data['ppjk_nama'] ?? ''));
        $ppjkAlamat = trim((string) ($data['ppjk_alamat'] ?? ''));

        $entitas = [
            [
                'seriEntitas' => 1,
                'kodeEntitas' => '2', // Eksportir
                'kodeJenisIdentitas' => $eksportirJenisId,
                'nomorIdentitas' => $eksportirNpwp,
                'nibEntitas' => $eksportirNib,
                'namaEntitas' => $eksportirNama,
                'alamatEntitas' => $eksportirAlamat,
                'kodeStatus' => $eksportirStatus,
            ],
            [
                'seriEntitas' => 2,
                'kodeEntitas' => '7', // Pemilik Barang
                'kodeJenisIdentitas' => $pemilikJenisId,
                'nomorIdentitas' => $pemilikNpwp,
                'nibEntitas' => $eksportirNib,
                'namaEntitas' => $pemilikNama,
                'alamatEntitas' => $pemilikAlamat,
            ],
            [
                'seriEntitas' => 3,
                'kodeEntitas' => '8', // Penerima LN (Consignee)
                'kodeNegara' => $consigneeNegara,
                'namaEntitas' => $consigneeNama,
                'alamatEntitas' => $consigneeAlamat,
            ],
            [
                'seriEntitas' => 4,
                'kodeEntitas' => '6', // Pembeli LN (Buyer)
                'kodeNegara' => $buyerNegara,
                'namaEntitas' => $buyerNama,
                'alamatEntitas' => $buyerAlamat,
            ],
        ];

        if ($ppjkNpwp !== '' || $ppjkNama !== '') {
            $idPpjk = CeisaPayloadSerializer::normalizeIdentity($ppjkNpwp, $data['ppjk_jenis_identitas'] ?? null);
            $entitas[] = [
                'seriEntitas' => 5,
                'kodeEntitas' => '4', // PPJK
                'kodeJenisIdentitas' => $idPpjk['type'],
                'nomorIdentitas' => $idPpjk['number'],
                'namaEntitas' => $ppjkNama,
                'alamatEntitas' => $ppjkAlamat,
            ];
        }

        // 2. Array Barang, Bea Keluar & Dana Sawit
        $formattedBarang = [];
        $totalBkDibayar = 0.0;
        $totalBkDitangguhkan = 0.0;
        $totalBkDibebaskan = 0.0;
        $totalDanaSawit = 0.0;
        $totalItemKemasan = 0;

        foreach ($rawBarang as $index => $item) {
            $seri = (int) ($item['seriBarang'] ?? ($item['seri'] ?? ($index + 1)));
            $itemFob = (float) ($item['fob'] ?? ($fob / max(1, count($rawBarang))));
            $itemFobRupiah = round($itemFob * $kurs);
            $itemJumlah = (float) ($item['jumlah'] ?? ($item['jumlah_satuan'] ?? ($item['jumlahSatuan'] ?? 1)));
            $itemNetto = (float) ($item['netto'] ?? ($item['berat_netto'] ?? 0));
            $itemBruto = (float) ($item['bruto'] ?? ($item['berat_bruto'] ?? $itemNetto));
            $satuan = strtoupper(trim((string) ($item['satuan'] ?? ($item['kode_satuan'] ?? ($item['kodeSatuan'] ?? ($item['kodeSatuanBarang'] ?? 'KGM'))))));
            $itemKemasanCount = (int) ($item['jumlah_kemasan'] ?? ($item['jumlahKemasan'] ?? 1));
            $totalItemKemasan += max(0, $itemKemasanCount);
            $jenisKemasan = strtoupper(trim((string) ($item['jenis_kemasan'] ?? ($item['kemasan'] ?? ($item['kode_jenis_kemasan'] ?? ($item['kodeJenisKemasan'] ?? ($data['kode_kemasan'] ?? 'PK')))))));

            $kodeFasilitas = (string) ($item['kode_fasilitas_tarif'] ?? ($item['kodeFasilitasTarif'] ?? '1'));
            if ($kodeFasilitas === '1' && !empty($item['barangTarif'][0]['kodeFasilitasTarif'])) {
                $kodeFasilitas = (string) $item['barangTarif'][0]['kodeFasilitasTarif'];
            }

            // Tarif Bea Keluar & Dana Sawit
            $tarifBk = (float) ($item['tarif_bk'] ?? ($item['tarifBk'] ?? ($item['bk'] ?? 0)));
            $nilaiBk = round(($tarifBk / 100) * $itemFobRupiah);
            $nilaiBkBayar = 0.0;
            $nilaiBkFasilitas = 0.0;
            if ($kodeFasilitas === '1') {
                $nilaiBkBayar = $nilaiBk;
                $totalBkDibayar += $nilaiBk;
            } elseif (in_array($kodeFasilitas, ['3', '4'], true)) {
                $nilaiBkFasilitas = $nilaiBk;
                $totalBkDitangguhkan += $nilaiBk;
            } else {
                $nilaiBkFasilitas = $nilaiBk;
                $totalBkDibebaskan += $nilaiBk;
            }

            $nilaiSawit = (float) ($item['nilai_dana_sawit'] ?? ($item['nilaiDanaSawit'] ?? 0));
            $totalDanaSawit += $nilaiSawit;

            $merk = trim((string) ($item['merk'] ?? ($item['merek'] ?? '')));
            $tipe = trim((string) ($item['tipe'] ?? ''));
            $ukuran = trim((string) ($item['ukuran'] ?? ''));

            $posTarif = preg_replace('/[^0-9]/', '', (string) ($item['hs_code'] ?? ($item['pos_tarif'] ?? ($item['posTarif'] ?? ($item['kode_hs'] ?? '')))));
            $pernyataanLartas = strtoupper((string) ($item['pernyataan_lartas'] ?? ($item['pernyataanLartas'] ?? 'T')));
            $pernyataanLartas = in_array($pernyataanLartas, ['Y', 'T'], true) ? $pernyataanLartas : 'T';

            $rawBarangDok = $item['barangDokumen'] ?? ($item['barang_dokumen'] ?? []);
            $barangDokumen = [];
            if (is_array($rawBarangDok)) {
                foreach ($rawBarangDok as $bd) {
                    if (is_array($bd) && isset($bd['seriDokumen'])) {
                        $barangDokumen[] = ['seriDokumen' => (int) $bd['seriDokumen']];
                    } elseif (is_numeric($bd)) {
                        $barangDokumen[] = ['seriDokumen' => (int) $bd];
                    }
                }
            }

            $hargaEkspor = (float) ($item['harga_ekspor'] ?? ($item['hargaEkspor'] ?? $itemFobRupiah));
            $hargaPatokan = (float) ($item['harga_patokan'] ?? ($item['hargaPatokan'] ?? 0.0));

            $rawUraian = trim((string) ($item['uraian'] ?? ($item['uraian_barang'] ?? '')));
            $sanitizedUraian = CustomsItemSanitizer::sanitizeUraianAndUnit($rawUraian, $satuan);

            $formattedBarang[] = [
                'seriBarang' => $seri,
                'kodeBarang' => $item['kode_barang'] ?? ($item['kodeBarang'] ?? ('BRG-EXP-' . str_pad((string) $seri, 3, '0', STR_PAD_LEFT))),
                'posTarif' => $posTarif,
                'uraian' => $sanitizedUraian['uraian'],
                'merk' => $merk !== '' ? $merk : '-',
                'tipe' => $tipe !== '' ? $tipe : '-',
                'ukuran' => $ukuran !== '' ? $ukuran : '-',
                'spesifikasiLain' => $item['spesifikasi'] ?? ($item['spesifikasiLain'] ?? '-'),
                'kodeSatuanBarang' => $satuan !== '' ? $satuan : 'KGM',
                'satuanCipl' => !empty($item['satuan_cipl'] ?? ($item['satuanCipl'] ?? null)) ? strtoupper(trim((string) ($item['satuan_cipl'] ?? $item['satuanCipl']))) : null,
                'jumlahSatuan' => $itemJumlah,
                'jumlahKemasan' => (float) max(1, $itemKemasanCount),
                'kodeJenisKemasan' => $jenisKemasan !== '' ? $jenisKemasan : 'PK',
                'netto' => $itemNetto,
                'bruto' => $itemBruto,
                'fob' => $itemFob,
                'fobRupiah' => $itemFobRupiah,
                'hargaSatuan' => $itemJumlah > 0 ? round($itemFob / $itemJumlah, 4) : 0.0,
                'hargaPatokan' => $hargaPatokan,
                'hargaPerolehan' => $itemFobRupiah,
                'hargaEkspor' => $hargaEkspor,
                'kodeDaerahAsal' => substr((string) ($item['kode_daerah_asal'] ?? ($item['daerah_asal'] ?? ($item['kodeDaerahAsal'] ?? '3171'))), 0, 4),
                'kodeNegaraAsal' => strtoupper(substr((string) ($item['kode_negara_asal'] ?? ($item['kodeNegaraAsal'] ?? 'ID')), 0, 2)),
                'kodeDokumen' => '30',
                'kodeJenisEkspor' => (string) ($data['kode_jenis_ekspor'] ?? '1'),
                'ndpbm' => $kurs,
                'nilaiBarang' => $itemFob,
                'nilaiDanaSawit' => $nilaiSawit,
                'pernyataanLartas' => $pernyataanLartas,
                'kodeFasilitasTarif' => $kodeFasilitas,
                'barangTarif' => [
                    [
                        'kodeJenisPungutan' => 'BK',
                        'kodeJenisTarif' => '1',
                        'kodeFasilitasTarif' => $kodeFasilitas,
                        'tarif' => $tarifBk,
                        'nilaiBayar' => $nilaiBkBayar,
                        'nilaiFasilitas' => $nilaiBkFasilitas,
                        'tarifFasilitas' => $kodeFasilitas === '1' ? 0.0 : 100.0,
                        'jumlahSatuan' => $itemJumlah,
                        'kodeSatuanBarang' => $satuan !== '' ? $satuan : 'KGM',
                        'seriBarang' => $seri,
                    ],
                ],
                'barangDokumen' => $barangDokumen,
                'barangSpekKhusus' => [],
                'barangPemilik' => [],
            ];
        }

        // 3. Kemasan (Multi-Row Support)
        $kemasanRows = [];
        if (!empty($data['kemasan']) && is_array($data['kemasan'])) {
            foreach (array_values($data['kemasan']) as $idx => $k) {
                $qty = (int) ($k['jumlahKemasan'] ?? ($k['jumlah'] ?? 0));
                $jenis = strtoupper(trim((string) ($k['kodeJenisKemasan'] ?? ($k['jenis'] ?? 'PK'))));
                if ($qty > 0 || $jenis !== '') {
                    $kemasanRows[] = [
                        'seriKemasan' => (int) ($k['seriKemasan'] ?? ($k['seri'] ?? ($idx + 1))),
                        'kodeJenisKemasan' => $jenis !== '' ? $jenis : 'PK',
                        'jumlahKemasan' => max(1, $qty),
                        'merkKemasan' => trim((string) ($k['merkKemasan'] ?? ($k['merk'] ?? '-'))) ?: '-',
                    ];
                }
            }
        }
        if (empty($kemasanRows)) {
            $fallbackQty = (int) ($data['jumlah_kemasan'] ?? ($totalItemKemasan > 0 ? $totalItemKemasan : 1));
            $kemasanRows[] = [
                'seriKemasan' => 1,
                'kodeJenisKemasan' => strtoupper(trim((string) ($data['kode_kemasan'] ?? 'PK'))) ?: 'PK',
                'jumlahKemasan' => max(1, $fallbackQty),
                'merkKemasan' => trim((string) ($data['merek_kemasan'] ?? '-')) ?: '-',
            ];
        }

        // 4. Peti Kemas / Kontainer (Multi-Row Support; 0 kontainer valid untuk LCL / Udara)
        $kontainerRows = [];
        if (!empty($data['kontainer']) && is_array($data['kontainer'])) {
            foreach (array_values($data['kontainer']) as $idx => $c) {
                $no = strtoupper(preg_replace('/\s+/', '', (string) ($c['nomorKontainer'] ?? ($c['nomor'] ?? ''))));
                if ($no !== '') {
                    $kontainerRows[] = [
                        'seriKontainer' => count($kontainerRows) + 1,
                        'nomorKontainer' => $no,
                        'kodeUkuranKontainer' => (string) ($c['kodeUkuranKontainer'] ?? ($c['ukuran'] ?? '40')),
                        'kodeJenisKontainer' => (string) ($c['kodeJenisKontainer'] ?? ($c['jenis'] ?? '8')),
                        'kodeTipeKontainer' => (string) ($c['kodeTipeKontainer'] ?? ($c['tipe'] ?? '1')),
                    ];
                }
            }
        } elseif (!empty($data['nomor_kontainer'])) {
            $no = strtoupper(preg_replace('/\s+/', '', (string) $data['nomor_kontainer']));
            if ($no !== '') {
                $kontainerRows[] = [
                    'seriKontainer' => 1,
                    'nomorKontainer' => $no,
                    'kodeUkuranKontainer' => (string) ($data['ukuran_kontainer'] ?? ($data['kode_ukuran_kontainer'] ?? '40')),
                    'kodeJenisKontainer' => (string) ($data['tipe_kontainer'] ?? ($data['kode_jenis_kontainer'] ?? '8')),
                    'kodeTipeKontainer' => (string) ($data['kode_tipe_kontainer'] ?? '1'),
                ];
            }
        }

        $count20 = 0;
        $count40 = 0;
        foreach ($kontainerRows as $c) {
            $sz = (string) ($c['kodeUkuranKontainer'] ?? '40');
            if ($sz === '20') {
                $count20++;
            } else {
                $count40++;
            }
        }
        if (empty($kontainerRows) && isset($data['jumlah_container_20'])) {
            $count20 = max(0, (int) $data['jumlah_container_20']);
        }
        if (empty($kontainerRows) && isset($data['jumlah_container_40'])) {
            $count40 = max(0, (int) $data['jumlah_container_40']);
        }

        // 5. Data Pelabuhan, Pengangkut & Kantor
        $caraAngkut = (string) ($data['cara_angkut'] ?? ($data['kode_cara_angkut'] ?? ($data['kode_jenis_pengangkutan'] ?? '1')));
        $kodePelEkspor = strtoupper(trim((string) ($data['pelabuhan_ekspor'] ?? ($data['pelabuhan_muat'] ?? 'IDTPP'))));
        $kodePelMuat = strtoupper(trim((string) ($data['pelabuhan_muat'] ?? ($data['pelabuhan_muat_asal'] ?? $kodePelEkspor))));
        $kodePelTujuan = strtoupper(trim((string) ($data['pelabuhan_bongkar'] ?? ($data['pelabuhan_tujuan'] ?? ''))));
        $kodePelBongkar = strtoupper(trim((string) ($data['pelabuhan_bongkar'] ?? $kodePelTujuan)));
        $kodeKantorEkspor = (string) ($data['kode_kantor_ekspor'] ?? $kodeKantor);
        $kodeKantorMuat = (string) ($data['kode_kantor_muat'] ?? $kodeKantor);
        $kodeKantorPeriksa = (string) ($data['kode_kantor_periksa'] ?? $kodeKantor);

        $namaPengangkut = trim((string) ($data['nama_sarana_pengangkut'] ?? ($data['nama_pengangkut'] ?? '')));
        $nomorVoyage = trim((string) ($data['nomor_voyage'] ?? ($data['voyage_no'] ?? '')));
        $benderaKapal = strtoupper(trim((string) ($data['bendera_kapal'] ?? ($data['bendera_sarana_pengangkut'] ?? ''))));

        // 6. Data Dokumen Pelengkap Pabean
        $dokumenRows = [];
        if (!empty($data['dokumen']) && is_array($data['dokumen'])) {
            foreach (array_values($data['dokumen']) as $idx => $d) {
                $dokumenRows[] = array_merge($d, [
                    'seriDokumen' => (int) ($d['seriDokumen'] ?? ($idx + 1)),
                    'kodeDokumen' => (string) ($d['kodeDokumen'] ?? '999'),
                    'nomorDokumen' => trim((string) ($d['nomorDokumen'] ?? '')),
                    'tanggalDokumen' => (string) ($d['tanggalDokumen'] ?? date('Y-m-d')),
                ]);
            }
        } else {
            if (!empty($data['invoice_no'])) {
                $dokumenRows[] = [
                    'seriDokumen' => count($dokumenRows) + 1,
                    'kodeDokumen' => '380',
                    'nomorDokumen' => trim((string) $data['invoice_no']),
                    'tanggalDokumen' => $data['invoice_date'] ?? date('Y-m-d'),
                ];
            }
            if (!empty($data['pl_no'])) {
                $dokumenRows[] = [
                    'seriDokumen' => count($dokumenRows) + 1,
                    'kodeDokumen' => '217',
                    'nomorDokumen' => trim((string) $data['pl_no']),
                    'tanggalDokumen' => $data['pl_date'] ?? ($data['invoice_date'] ?? date('Y-m-d')),
                ];
            }
            if (!empty($data['bl_no'])) {
                $dokumenRows[] = [
                    'seriDokumen' => count($dokumenRows) + 1,
                    'kodeDokumen' => $caraAngkut === '4' ? '740' : '705',
                    'nomorDokumen' => trim((string) $data['bl_no']),
                    'tanggalDokumen' => $data['bl_date'] ?? ($data['invoice_date'] ?? date('Y-m-d')),
                ];
            }
        }

        // Auto-tautkan seluruh dokumen Lartas CEISA 4.0 & Fasilitas KITE/TPB ke barangDokumen
        $exportLartasCodes = CustomsDocumentClassifierService::LARTAS_CODES;
        $exportFacilityCodes = CustomsDocumentClassifierService::FACILITY_CODES;
        $isKiteExport = ((string) ($data['kode_jenis_ekspor'] ?? '1') === '2');
        foreach ($formattedBarang as &$fb) {
            $existingSeris = array_map(
                static fn ($bd) => (int) (is_array($bd) ? ($bd['seriDokumen'] ?? 0) : $bd),
                $fb['barangDokumen'] ?? []
            );
            $needLartas = ($fb['pernyataanLartas'] ?? 'T') === 'Y';
            $needFacility = $isKiteExport || ((string) ($fb['kodeFasilitasTarif'] ?? '1') !== '1');

            foreach ($dokumenRows as $dr) {
                $dKode = (string) ($dr['kodeDokumen'] ?? '');
                $dSeri = (int) ($dr['seriDokumen'] ?? 0);
                if ($dSeri <= 0 || in_array($dSeri, $existingSeris, true)) {
                    continue;
                }
                if (($needLartas && in_array($dKode, $exportLartasCodes, true))
                    || ($needFacility && in_array($dKode, $exportFacilityCodes, true))) {
                    $fb['barangDokumen'][] = ['seriDokumen' => $dSeri];
                    $existingSeris[] = $dSeri;
                }
            }
        }
        unset($fb);

        // 7. Data Kesiapan Barang (PKB), Bank DHE & Penandatangan
        $picPembuat = trim((string) ($data['pic_pembuat'] ?? ($data['pic_kesiapan'] ?? ''))) ?: (auth()->user()?->name ?? $eksportirNama);
        $teleponPembuat = trim((string) ($data['telepon_pembuat'] ?? ($data['telp_pic'] ?? '')));
        $lokasiSiap = trim((string) ($data['lokasi_siap_periksa'] ?? '')) ?: ($data['kode_tps'] ?? 'GUDANG EKSPORTIR');
        $alamatKesiapan = trim((string) ($data['alamat_kesiapan'] ?? '')) ?: $eksportirAlamat;
        $tanggalPeriksa = (string) ($data['tanggal_periksa'] ?? ($data['tanggal_pkb'] ?? date('Y-m-d')));
        $waktuPkb = trim((string) ($data['waktu_pkb'] ?? '')) ?: ($tanggalPeriksa . 'T09:00:00.000Z');
        $tanggalEkspor = (string) ($data['tanggal_ekspor'] ?? date('Y-m-d'));

        $bankKode = strtoupper(trim((string) ($data['bank_kode'] ?? ($data['kode_bank'] ?? 'BMRI'))));
        $bankNama = trim((string) ($data['bank_nama'] ?? ($data['nama_bank'] ?? 'PT BANK MANDIRI (PERSERO) TBK')));

        $namaTtd = trim((string) ($data['nama_ttd'] ?? '')) ?: $picPembuat;
        $jabatanTtd = trim((string) ($data['jabatan_ttd'] ?? '')) ?: 'KUASA EKSPORTIR / PPJK';
        $kotaTtd = trim((string) ($data['kota_ttd'] ?? '')) ?: 'JAKARTA';
        $tanggalTtd = (string) ($data['tanggal_ttd'] ?? date('Y-m-d'));

        $totalBeaKeluar = $totalBkDibayar;
        $totalPungutanIdr = $totalBeaKeluar + $totalDanaSawit;

        // 8. Matriks Pungutan Ekspor
        $pungutan = [
            [
                'kodeJenisPungutan' => 'BK',
                'keterangan' => 'Bea Keluar',
                'dibayar' => round($totalBkDibayar),
                'ditangguhkan' => round($totalBkDitangguhkan),
                'dibebaskan' => round($totalBkDibebaskan),
            ],
            [
                'kodeJenisPungutan' => 'DANA_SAWIT',
                'keterangan' => 'Pungutan Ekspor Kelapa Sawit / CPO (BPDPKS)',
                'dibayar' => round($totalDanaSawit),
                'ditangguhkan' => 0,
                'dibebaskan' => 0,
            ],
            [
                'kodeJenisPungutan' => 'TOTAL',
                'keterangan' => 'Total Kewajiban Pungutan Ekspor',
                'dibayar' => round($totalPungutanIdr),
                'ditangguhkan' => round($totalBkDitangguhkan),
                'dibebaskan' => round($totalBkDibebaskan),
            ],
        ];

        $flagBarkir = strtoupper((string) ($data['flag_barkir'] ?? 'T'));
        $flagCurah = (string) ($data['flag_curah'] ?? '2');
        $flagMigas = (string) ($data['flag_migas'] ?? '2');
        $nilaiMaklon = (float) ($data['nilai_maklon'] ?? 0.0);

        return [
            'asalData' => 'S',
            'nomorAju' => $nomorAju,
            'kodeDokumen' => '30',
            'kodeKantor' => $kodeKantor,
            'kodeKantorEkspor' => $kodeKantorEkspor,
            'kodeKantorMuat' => $kodeKantorMuat,
            'kodeKantorPeriksa' => $kodeKantorPeriksa,
            'kodeJenisEkspor' => (string) ($data['kode_jenis_ekspor'] ?? '1'),
            'kodeKategoriEkspor' => (string) ($data['kode_kategori_ekspor'] ?? '1'),
            'kodeJenisProsedur' => (string) ($data['kode_jenis_prosedur'] ?? '1'),
            'kodeCaraDagang' => (string) ($data['kode_cara_dagang'] ?? '1'),
            'kodeCaraBayar' => (string) ($data['kode_cara_bayar'] ?? '1'),
            'kodeJenisPengangkutan' => $caraAngkut,
            'kodeValuta' => $kodeValuta,
            'ndpbm' => $kurs,
            'fob' => $fob,
            'freight' => $freight,
            'asuransi' => $asuransi,
            'cif' => $cif,
            'bruto' => (float) ($data['bruto'] ?? 0),
            'netto' => (float) ($data['netto'] ?? 0),
            'nilaiMaklon' => $nilaiMaklon,
            'totalDanaSawit' => round($totalDanaSawit),
            'disclaimer' => '1',
            'flagBarkir' => $flagBarkir,
            'flagCurah' => $flagCurah,
            'flagMigas' => $flagMigas,
            'idPengguna' => config('ceisa.api.username') ?: 'agungtrans_api',
            'jumlahKontainer' => count($kontainerRows),
            'kodeAsuransi' => (string) ($data['kode_asuransi'] ?? 'DN'),
            'kodeIncoterm' => strtoupper((string) ($data['kode_incoterm'] ?? 'FOB')),
            'kodeJenisNilai' => (string) ($data['kode_jenis_nilai'] ?? '1'),
            'kodeLokasi' => (string) ($data['kode_lokasi'] ?? '1'),
            'lokasiAsal' => (string) ($data['lokasi_asal'] ?? '1'),
            'kodePembayar' => (string) ($data['kode_pembayar'] ?? '1'),
            'kodeNegaraTujuan' => $buyerNegara,
            'kodePelEkspor' => $kodePelEkspor,
            'kodePelMuat' => $kodePelMuat,
            'kodePelTujuan' => $kodePelTujuan,
            'kodePelBongkar' => $kodePelBongkar,
            'kodeTps' => (string) ($data['kode_tps'] ?? 'TPS1'),
            'namaTtd' => $namaTtd,
            'jabatanTtd' => $jabatanTtd,
            'kotaTtd' => $kotaTtd,
            'tanggalAju' => date('Y-m-d'),
            'tanggalEkspor' => $tanggalEkspor,
            'tanggalPeriksa' => $tanggalPeriksa,
            'tanggalTtd' => $tanggalTtd,
            'seri' => 1,

            // Kesiapan Barang (Mandatory array di BC 3.0)
            'kesiapanBarang' => [
                [
                    'kodeJenisBarang' => (string) ($data['kode_jenis_barang'] ?? '1'),
                    'kodeJenisGudang' => (string) ($data['kode_jenis_gudang'] ?? '2'),
                    'namaPic' => $picPembuat,
                    'alamat' => $alamatKesiapan,
                    'nomorTelpPic' => $teleponPembuat,
                    'jumlahContainer20' => $count20,
                    'jumlahContainer40' => $count40,
                    'lokasiSiapPeriksa' => $lokasiSiap,
                    'kodeCaraStuffing' => count($kontainerRows) > 0 ? '8' : '4',
                    'tanggalPkb' => $tanggalPeriksa,
                    'waktuSiapPeriksa' => $waktuPkb,
                ],
            ],

            // Bank Devisa Hasil Ekspor (DHE - Mandatory array di BC 3.0)
            'bankDevisa' => [
                [
                    'seriBank' => 1,
                    'kodeBank' => $bankKode,
                    'namaBank' => $bankNama,
                ],
            ],

            'entitas' => $entitas,
            'dokumen' => $dokumenRows,
            'pengangkut' => [
                [
                    'seriPengangkut' => 1,
                    'kodeCaraAngkut' => $caraAngkut,
                    'namaPengangkut' => $namaPengangkut,
                    'nomorPengangkut' => $nomorVoyage,
                    'kodeBendera' => $benderaKapal,
                ],
            ],
            'kemasan' => $kemasanRows,
            'kontainer' => $kontainerRows,
            'barang' => $formattedBarang,
            'pungutan' => $pungutan,

            // Kompatibilitas untuk Controller, Show & Analytics
            'header' => [
                'nomorAju' => $nomorAju,
                'kodeDokumen' => '30',
                'kodeKantor' => $kodeKantor,
                'kodeKantorEkspor' => $kodeKantorEkspor,
                'kodeJenisEkspor' => (string) ($data['kode_jenis_ekspor'] ?? '1'),
                'kodeKategoriEkspor' => (string) ($data['kode_kategori_ekspor'] ?? '1'),
                'kodeCaraDagang' => (string) ($data['kode_cara_dagang'] ?? '1'),
                'kodeCaraBayar' => (string) ($data['kode_cara_bayar'] ?? '1'),
                'kodeIncoterm' => strtoupper((string) ($data['kode_incoterm'] ?? 'FOB')),
                'kodeValuta' => $kodeValuta,
                'ndbm' => $kurs,
                'fob' => $fob,
                'fobRupiah' => $fobRupiah,
                'freight' => $freight,
                'asuransi' => $asuransi,
                'bruto' => (float) ($data['bruto'] ?? 0),
                'netto' => (float) ($data['netto'] ?? 0),
                'totalBeaKeluar' => round($totalBeaKeluar),
                'totalBkIdr' => round($totalBeaKeluar),
                'totalDanaSawitIdr' => round($totalDanaSawit),
                'totalPungutanIdr' => round($totalPungutanIdr),
                'nilaiMaklon' => $nilaiMaklon,
            ],
        ];
    }

    /**
     * Audit kepatuhan & rekonsiliasi lokal CEISA 4.0 BC 3.0 (PEB Pre-Flight Check).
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
        $fob = (float) ($payload['fob'] ?? ($header['fob'] ?? 0));
        $bruto = (float) ($payload['bruto'] ?? ($header['bruto'] ?? 0));
        $netto = (float) ($payload['netto'] ?? ($header['netto'] ?? 0));

        // 1. Header Checks
        $addCheck(strlen(preg_replace('/[^0-9A-Za-z]/', '', $nomorAju)) === 26, 1, 'AJU_LENGTH', 'nomorAju', 'Nomor Aju BC 3.0 harus 26 karakter standar DJBC.');
        $addCheck(preg_match('/^\d{6}$/', trim($kodeKantor)) === 1, 1, 'KANTOR_CODE', 'kodeKantor', 'Kode Kantor Pabean Muat/Ekspor wajib 6 digit angka (misal: 040300).');
        $pelMuat = trim((string) ($payload['kodePelMuat'] ?? ($payload['kodePelEkspor'] ?? '')));
        $pelTujuan = trim((string) ($payload['kodePelTujuan'] ?? ($payload['kodePelBongkar'] ?? '')));
        $negaraTujuan = trim((string) ($payload['kodeNegaraTujuan'] ?? ''));
        $addCheck($pelMuat !== '' && $pelTujuan !== '', 1, 'EXPORT_PORTS', 'kodePelTujuan', 'Pelabuhan Muat Ekspor dan Pelabuhan Tujuan LN wajib diisi.');
        $addCheck(
            preg_match('/^[A-Z]{2}$/', strtoupper($negaraTujuan)) === 1
                && CeisaReference::isValidCode('negara', $negaraTujuan),
            1,
            'DEST_COUNTRY',
            'kodeNegaraTujuan',
            'Kode Negara Tujuan Ekspor wajib 2 huruf ISO dan sesuai referensi resmi (misal: SG, US, JP).'
        );

        // 2. Entitas Checks
        $entitasByKode = collect($payload['entitas'] ?? [])->keyBy('kodeEntitas');
        $eEksportir = $entitasByKode->get('2', []);
        $ePembeli = $entitasByKode->get('6', $entitasByKode->get('8', []));
        $ePpjk = $entitasByKode->get('4', []);
        $ekspNpwp = preg_replace('/[^0-9]/', '', (string) ($eEksportir['nomorIdentitas'] ?? ''));
        $addCheck(
            !empty($eEksportir['namaEntitas']) && in_array(strlen($ekspNpwp), [15, 16, 22], true),
            2,
            'EKSPORTIR_INVALID',
            'entitas.eksportir',
            'Nama & NPWP/NITKU Eksportir (15 digit NPWP atau 22 digit NITKU) wajib terisi valid.'
        );
        foreach ([$eEksportir, $entitasByKode->get('7', []), $ePpjk] as $entCheck) {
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
        $addCheck(
            !empty($ePembeli['namaEntitas']),
            2,
            'BUYER_REQUIRED',
            'entitas.pembeli',
            'Nama Pembeli / Penerima barang di Luar Negeri wajib diisi.'
        );
        $addCheck(!empty($ePpjk['namaEntitas']), 2, 'PPJK_EMPTY', 'entitas.ppjk', 'Data PPJK belum diisi (isi jika ekspor dikuasakan melalui PPJK).', false);

        // 3. Dokumen Pelengkap Checks
        $dokumen = $payload['dokumen'] ?? [];
        $hasValidInvoice = false;
        $docCodes = [];
        foreach ($dokumen as $d) {
            $kode = (string) ($d['kodeDokumen'] ?? '');
            $docCodes[] = $kode;
            if ($kode === '380' && trim((string) ($d['nomorDokumen'] ?? '')) !== '' && trim((string) ($d['tanggalDokumen'] ?? '')) !== '') {
                $hasValidInvoice = true;
            }
        }
        $hasPl = in_array('217', $docCodes, true);
        $hasTransportDoc = in_array('705', $docCodes, true) || in_array('740', $docCodes, true);
        $addCheck($hasValidInvoice, 3, 'DOC_INVOICE', 'dokumen.380', 'Commercial Invoice Ekspor (Kode 380) beserta Nomor & Tanggal wajib tercantum pada tab Dokumen.');
        $addCheck($hasPl, 3, 'DOC_PL', 'dokumen.217', 'Packing List Ekspor (Kode 217) sebaiknya dicantumkan pada tab Dokumen.', false);
        $addCheck($hasTransportDoc, 3, 'DOC_BL_AWB', 'dokumen.705', 'Booking Confirmation / B/L (705) atau Shipping Instruction / AWB (740) belum tercantum.', false);

        // 4. Sarana Pengangkut Checks
        $angkut = $payload['pengangkut'][0] ?? [];
        $caraAngkut = (string) ($angkut['kodeCaraAngkut'] ?? ($payload['kodeJenisPengangkutan'] ?? '1'));
        $validCaraAngkut = in_array($caraAngkut, ['1', '2', '3', '4', '5', '6', '7', '8', '9'], true);
        $addCheck(!empty(trim((string) ($angkut['namaPengangkut'] ?? ''))), 4, 'CARRIER_NAME', 'pengangkut.namaPengangkut', 'Nama Sarana Pengangkut (Kapal/Pesawat/Angkutan) wajib diisi.');
        $addCheck($validCaraAngkut, 4, 'CARA_ANGKUT_INVALID', 'pengangkut.kodeCaraAngkut', "Kode Cara Angkut '{$caraAngkut}' tidak sesuai referensi CEISA (1=Laut, 2=Kereta, 3=Darat, 4=Udara).");

        // 5. Kemasan, Kontainer & Kesiapan Barang (PKB)
        $kemasan = $payload['kemasan'] ?? [];
        $totalKemasanHeader = (int) collect($kemasan)->sum(fn ($k) => (int) ($k['jumlahKemasan'] ?? 0));
        $addCheck($totalKemasanHeader > 0, 5, 'KEMASAN_EMPTY', 'kemasan', 'Minimal 1 baris Kemasan dengan jumlah > 0 wajib diisi.');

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

        $kesiapan = $payload['kesiapanBarang'][0] ?? [];
        $hasKesiapanLoc = !empty(trim((string) ($kesiapan['lokasiSiapPeriksa'] ?? ''))) || !empty(trim((string) ($kesiapan['alamat'] ?? '')));
        $addCheck($hasKesiapanLoc && !empty(trim((string) ($kesiapan['namaPic'] ?? ''))), 5, 'PKB_INCOMPLETE', 'kesiapanBarang', 'Data Kesiapan Barang / PKB (Nama PIC & Lokasi Siap Periksa) sebaiknya dilengkapi.', false);
        $addCheck(!empty(trim((string) ($kesiapan['nomorTelpPic'] ?? ''))) && !empty(trim((string) ($kesiapan['tanggalPkb'] ?? ''))), 5, 'PKB_CONTACT_DATE', 'kesiapanBarang.tanggalPkb', 'Nomor telepon PIC & tanggal PKB kesiapan barang sebaiknya diisi.', false);

        // 6. Transaksi, Bank DHE & Berat Checks
        $bankDevisa = $payload['bankDevisa'][0] ?? [];
        $addCheck(
            preg_match('/^[A-Z]{3}$/', $kodeValuta) === 1 && CeisaReference::isValidCode('valuta', $kodeValuta),
            6,
            'VALUTA_CODE',
            'kodeValuta',
            'Kode Valuta wajib 3 huruf ISO dan sesuai referensi valuta resmi CEISA (misal: USD, EUR, JPY).'
        );
        $addCheck($kurs > 0, 6, 'KURS_ZERO', 'ndpbm', 'Kurs KMK / NDPBM harus lebih besar dari 0.');
        $addCheck($fob > 0, 6, 'FOB_ZERO', 'fob', 'Total Nilai Devisa Ekspor (FOB) harus lebih besar dari 0.');
        $addCheck($bruto > 0 && $netto > 0, 6, 'WEIGHT_ZERO', 'bruto', 'Berat Kotor (Bruto) dan Berat Bersih (Netto) wajib lebih besar dari 0.');
        $addCheck($bruto >= $netto, 6, 'BRUTO_LT_NETTO', 'netto', "Berat Kotor ({$bruto} KG) tidak boleh lebih kecil dari Berat Bersih ({$netto} KG).");
        $addCheck(!empty(trim((string) ($bankDevisa['kodeBank'] ?? ''))), 6, 'BANK_DHE_REQUIRED', 'bankDevisa.kodeBank', 'Bank Devisa Hasil Ekspor (DHE) wajib dipilih.');
        $addCheck(!empty(trim((string) ($bankDevisa['namaBank'] ?? ''))), 6, 'BANK_DHE_NAME', 'bankDevisa.namaBank', 'Nama Bank Devisa Hasil Ekspor (DHE) sebaiknya dilengkapi.', false);

        // 7. Barang & Rekonsiliasi Checks
        $barang = $payload['barang'] ?? [];
        $addCheck(count($barang) > 0, 7, 'BARANG_EMPTY', 'barang', 'Minimal harus ada 1 item komoditas barang dalam PEB BC 3.0.');

        $sumBarangFob = 0.0;
        $sumBarangNetto = 0.0;
        $sumBarangKemasan = 0;
        $totalBkIdr = 0.0;
        $totalDanaSawitIdr = 0.0;
        $badHsItems = [];
        $emptyUraianItems = [];
        $invalidQtyFobItems = [];
        $lartasUnlinked = [];
        $hasLicenseDoc = !empty(array_intersect($docCodes, array_merge(
            CustomsDocumentClassifierService::LARTAS_CODES,
            ['800', '820', '860', '861', '956', '958', '959'],
            CustomsDocumentClassifierService::FACILITY_CODES
        )));

        foreach ($barang as $idx => $item) {
            $seri = $item['seriBarang'] ?? ($idx + 1);
            $pos = preg_replace('/[^0-9]/', '', (string) ($item['posTarif'] ?? ''));
            $uraian = trim((string) ($item['uraian'] ?? ''));
            $qty = (float) ($item['jumlahSatuan'] ?? 0);
            $itemNetto = (float) ($item['netto'] ?? 0);
            $itemFob = (float) ($item['fob'] ?? 0);

            $sumBarangFob += $itemFob;
            $sumBarangNetto += $itemNetto;
            $sumBarangKemasan += (int) ($item['jumlahKemasan'] ?? 0);

            foreach (($item['barangTarif'] ?? []) as $bt) {
                if (strtoupper((string) ($bt['kodeJenisPungutan'] ?? '')) === 'BK') {
                    $totalBkIdr += (float) ($bt['nilaiBayar'] ?? 0);
                }
            }
            $totalDanaSawitIdr += (float) ($item['nilaiDanaSawit'] ?? 0);

            if (strlen($pos) !== 8) {
                $badHsItems[] = "Seri #{$seri}" . ($pos !== '' ? " ({$pos})" : '');
            }
            if ($uraian === '') {
                $emptyUraianItems[] = "Seri #{$seri}";
            }
            if ($qty <= 0 || $itemFob <= 0) {
                $invalidQtyFobItems[] = "Seri #{$seri}";
            }

            $isLartas = ($item['pernyataanLartas'] ?? 'T') === 'Y' || !empty($lartasMap[$pos]['has_lartas']);
            if ($isLartas && empty($item['barangDokumen']) && !$hasLicenseDoc) {
                $lartasUnlinked[] = "Seri #{$seri} (HS {$pos})";
            }
        }

        $addCheck(empty($badHsItems), 7, 'HS_8_DIGIT', 'barang.posTarif', 'Pos Tarif BTKI wajib 8 digit angka pada: ' . implode(', ', $badHsItems));
        $addCheck(empty($emptyUraianItems), 7, 'URAIAN_EMPTY', 'barang.uraian', 'Uraian barang ekspor wajib diisi pada: ' . implode(', ', $emptyUraianItems));
        $addCheck(empty($invalidQtyFobItems), 7, 'ITEM_QTY_FOB', 'barang.fob', 'Jumlah satuan & nilai FOB tiap barang harus > 0 pada: ' . implode(', ', $invalidQtyFobItems));
        $addCheck(empty($lartasUnlinked), 7, 'LARTAS_DOC_MISSING', 'barang.barangDokumen', 'Komoditas terindikasi Lartas Ekspor belum memiliki izin K/L (PE/LS/ET/V-Legal/Fito) terlampir: ' . implode(', ', $lartasUnlinked), false);

        // Rekonsiliasi FOB & Netto
        $fobDiff = round(abs($fob - $sumBarangFob), 2);
        $fobMajorMismatch = $fob > 0 && count($barang) > 0 && ($fobDiff > max(1.0, $fob * 0.05));
        $fobBalanced = $fob <= 0 || count($barang) === 0 || ($fobDiff <= max(0.5, $fob * 0.005));
        if ($fobMajorMismatch) {
            $addCheck(false, 7, 'RECONCILE_FOB_MAJOR', 'barang.fob', "Selisih besar antara Total FOB Barang (" . number_format($sumBarangFob, 2) . ") vs Header FOB (" . number_format($fob, 2) . "). Samakan sebelum kirim ke CEISA.");
        } else {
            $addCheck(
                $fobBalanced,
                7,
                'RECONCILE_FOB',
                'barang.fob',
                "Selisih Total FOB Barang (" . number_format($sumBarangFob, 2) . ") vs Header FOB (" . number_format($fob, 2) . ") sebesar " . number_format($fobDiff, 2) . ".",
                false
            );
        }

        $nettoDiff = round(abs($netto - $sumBarangNetto), 2);
        $nettoBalanced = $netto <= 0 || count($barang) === 0 || ($nettoDiff <= max(1.0, $netto * 0.01));
        $addCheck(
            $nettoBalanced,
            7,
            'RECONCILE_NETTO',
            'barang.netto',
            "Selisih Total Netto Barang (" . number_format($sumBarangNetto, 2) . " KG) vs Header Netto (" . number_format($netto, 2) . " KG).",
            false
        );

        // 8. Pernyataan Checks
        $hasTtd = !empty(trim((string) ($payload['namaTtd'] ?? '')))
            && !empty(trim((string) ($payload['kotaTtd'] ?? '')))
            && !empty(trim((string) ($payload['tanggalTtd'] ?? '')));
        $addCheck($hasTtd, 9, 'TTD_MISSING', 'namaTtd', 'Data penandatangan pernyataan (Nama, Kota, Tanggal) sebaiknya dilengkapi.', false);

        $officialSchema = CeisaPayloadSerializer::validateOfficialSchema(
            CeisaPayloadSerializer::serialize($payload, '30'),
            '30'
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
                'fob_diff' => $fobDiff,
                'fob_balanced' => $fobBalanced && !$fobMajorMismatch,
                'header_netto' => round($netto, 2),
                'items_netto' => round($sumBarangNetto, 2),
                'netto_diff' => $nettoDiff,
                'netto_balanced' => $nettoBalanced,
                'header_kemasan' => $totalKemasanHeader,
                'items_kemasan' => $sumBarangKemasan,
                'total_bk_idr' => round($totalBkIdr),
                'total_dana_sawit_idr' => round($totalDanaSawitIdr),
                'total_pungutan_idr' => round($totalBkIdr + $totalDanaSawitIdr),
            ],
        ];
    }
}

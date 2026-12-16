<?php

namespace App\Services\Ceisa;

class CeisaPayloadSerializer
{
    public const BC20_SCHEMA_VERSION = 'v.0.5.7.23';
    public const BC30_SCHEMA_VERSION = 'v.0.5.29';

    /**
     * Normalisasi pasangan kodeJenisIdentitas & nomorIdentitas sesuai aturan CEISA 4.0:
     * - '5' = NPWP 15 digit
     * - '6' = NITKU 22 digit (NPWP 16 digit otomatis dilengkapi akhiran '000000' TKU Pusat)
     *
     * @return array{type: string, number: string}
     */
    public static function normalizeIdentity(?string $idNumber, ?string $explicitType = null): array
    {
        $cleanDigits = preg_replace('/[^0-9]/', '', (string) $idNumber);
        $len = strlen($cleanDigits);

        if ($len === 22) {
            return ['type' => '6', 'number' => $cleanDigits];
        }
        if ($len === 16) {
            return ['type' => '6', 'number' => $cleanDigits . '000000'];
        }
        if ($len === 15) {
            return ['type' => '5', 'number' => $cleanDigits];
        }

        $type = ($explicitType !== null && in_array((string) $explicitType, ['2', '3', '4', '5', '6'], true))
            ? (string) $explicitType
            : '5';

        return ['type' => $type, 'number' => $cleanDigits];
    }

    /**
     * Tentukan kodeJenisIdentitas resmi DJBC berdasarkan jumlah digit NPWP/identitas.
     * '5' = NPWP 15 digit, '6' = NITKU 22 digit (atau NPWP 16 digit yang dipad ke 22 digit).
     */
    public static function resolveIdentityType(?string $idNumber, ?string $explicitType = null): string
    {
        return self::normalizeIdentity($idNumber, $explicitType)['type'];
    }

    /**
     * Serialisasi raw_payload internal ke struktur JSON murni sesuai Skema OpenAPI DJBC
     * tanpa key kompatibilitas internal (header, noaDocumentId, shipmentDocumentId, lartasLabel, dll).
     */
    public static function serialize(array $rawPayload, string $jenisDokumen = '20'): array
    {
        return (string) $jenisDokumen === '30'
            ? self::serializeBc30($rawPayload)
            : self::serializeBc20($rawPayload);
    }

    protected static function firstNonEmpty(mixed ...$candidates): string
    {
        foreach ($candidates as $c) {
            if ($c === null) {
                continue;
            }
            $s = trim((string) $c);
            if ($s !== '') {
                return $s;
            }
        }

        return '';
    }

    protected static function firstPositiveFloat(mixed ...$candidates): float
    {
        foreach ($candidates as $c) {
            if ($c === null || $c === '') {
                continue;
            }
            $val = (float) $c;
            if ($val > 0) {
                return $val;
            }
        }

        return 0.0;
    }

    protected static function serializeBc20(array $p): array
    {
        $h = is_array($p['header'] ?? null) ? $p['header'] : [];
        $nomorAju = preg_replace('/[^A-Za-z0-9]/', '', self::firstNonEmpty($p['nomorAju'] ?? null, $h['nomorAju'] ?? null));
        $kodeKantor = self::firstNonEmpty($p['kodeKantor'] ?? null, $h['kodeKantor'] ?? null, config('ceisa.company.default_kode_kantor', '040300'));
        $kurs = round(self::firstPositiveFloat($p['ndpbm'] ?? null, $p['ndbm_kurs'] ?? null, $h['ndbm'] ?? null, $h['ndpbm'] ?? null, 15850), 4);
        $fob = round(self::firstPositiveFloat($p['fob'] ?? null, $h['fob'] ?? null), 2);
        $freight = round((float) (($p['freight'] ?? null) !== '' && ($p['freight'] ?? null) !== null ? $p['freight'] : ($h['freight'] ?? 0)), 2);
        $asuransi = round((float) (($p['asuransi'] ?? null) !== '' && ($p['asuransi'] ?? null) !== null ? $p['asuransi'] : ($h['asuransi'] ?? 0)), 2);
        $biayaTambahan = round((float) (($p['biayaTambahan'] ?? null) !== '' && ($p['biayaTambahan'] ?? null) !== null ? $p['biayaTambahan'] : 0), 2);
        $biayaPengurang = round((float) (($p['biayaPengurang'] ?? null) !== '' && ($p['biayaPengurang'] ?? null) !== null ? $p['biayaPengurang'] : 0), 2);
        $cif = round(self::firstPositiveFloat($p['cif'] ?? null, $h['cif'] ?? null), 2);
        $bruto = round(self::firstPositiveFloat($p['bruto'] ?? null, $h['bruto'] ?? null), 4);
        $netto = round(self::firstPositiveFloat($p['netto'] ?? null, $h['netto'] ?? null), 4);
        $volume = round((float) (($p['volume'] ?? null) !== '' && ($p['volume'] ?? null) !== null ? $p['volume'] : 0), 4);

        $kontainer = self::normalizeKontainer($p['kontainer'] ?? []);
        $kemasan = self::normalizeKemasan($p['kemasan'] ?? []);
        $dokumenSeriMap = [];
        $dokumen = self::normalizeDokumenBc20($p['dokumen'] ?? [], $dokumenSeriMap);
        $entitas = self::normalizeEntitasBc20($p['entitas'] ?? []);
        $pengangkut = self::normalizePengangkut($p['pengangkut'] ?? []);
        $barang = self::normalizeBarangBc20($p['barang'] ?? [], $kurs, $dokumenSeriMap);

        if ($fob <= 0 && !empty($barang)) {
            $itemFobSum = round(array_sum(array_column($barang, 'fob')), 2);
            if ($itemFobSum > 0) {
                $fob = $itemFobSum;
            }
        }
        if ($cif <= 0) {
            $calcCif = round(max(0, $fob + $freight + $asuransi + $biayaTambahan - $biayaPengurang), 2);
            if ($calcCif > 0) {
                $cif = $calcCif;
            } elseif (!empty($barang)) {
                $cif = round(array_sum(array_column($barang, 'cif')), 2);
            }
        }
        if ($netto <= 0 && !empty($barang)) {
            $netto = round(array_sum(array_column($barang, 'netto')), 4);
        }
        if ($bruto <= 0 && $netto > 0) {
            $bruto = round(max($netto, array_sum(array_column($barang, 'bruto'))), 4);
        }
        $cifRupiah = round($cif * $kurs, 4);

        $out = [
            'asalData' => in_array((string) ($p['asalData'] ?? 'S'), ['S', 'SQ'], true) ? (string) ($p['asalData'] ?? 'S') : 'S',
            'asuransi' => $asuransi,
            'biayaPengurang' => $biayaPengurang,
            'biayaTambahan' => $biayaTambahan,
            'bruto' => $bruto,
            'cif' => $cif,
            'disclaimer' => in_array((string) ($p['disclaimer'] ?? '1'), ['0', '1'], true) ? (string) ($p['disclaimer'] ?? '1') : '1',
            'flagVd' => in_array((string) ($p['flagVd'] ?? 'T'), ['Y', 'T'], true) ? (string) ($p['flagVd'] ?? 'T') : 'T',
            'fob' => $fob,
            'freight' => $freight,
            'hargaPenyerahan' => round(self::firstPositiveFloat($p['hargaPenyerahan'] ?? null, $cifRupiah), 4),
            'idPengguna' => self::firstNonEmpty($p['idPengguna'] ?? null, config('ceisa.api.username', '')),
            'jabatanTtd' => self::firstNonEmpty($p['jabatanTtd'] ?? null, 'KUASA PENGUSAHA / PPJK'),
            'jumlahKontainer' => count($kontainer),
            'jumlahTandaPengaman' => (int) ($p['jumlahTandaPengaman'] ?? 0),
            'kodeAsuransi' => in_array(strtoupper(self::firstNonEmpty($p['kodeAsuransi'] ?? null, 'LN')), ['LN', 'DN'], true) ? strtoupper(self::firstNonEmpty($p['kodeAsuransi'] ?? null, 'LN')) : 'LN',
            'kodeCaraBayar' => self::firstNonEmpty($p['kodeCaraBayar'] ?? null, $h['kodeCaraBayar'] ?? null, '1'),
            'kodeDokumen' => '20',
            'kodeIncoterm' => strtoupper(self::firstNonEmpty($p['kodeIncoterm'] ?? null, $h['kodeIncoterm'] ?? null, 'CIF')),
            'kodeJenisImpor' => self::firstNonEmpty($p['kodeJenisImpor'] ?? null, $h['kodeJenisImpor'] ?? null, '1'),
            'kodeJenisNilai' => strtoupper(self::firstNonEmpty($p['kodeJenisNilai'] ?? null, 'NTR')),
            'kodeJenisProsedur' => self::firstNonEmpty($p['kodeJenisProsedur'] ?? null, $h['kodeJenisProsedur'] ?? null, '1'),
            'kodeKantor' => $kodeKantor,
            'kodePelMuat' => strtoupper(self::firstNonEmpty($p['kodePelMuat'] ?? null, $h['kodePelMuat'] ?? null)),
            'kodePelTujuan' => strtoupper(self::firstNonEmpty($p['kodePelTujuan'] ?? null, $h['kodePelTujuan'] ?? null)),
            'kodeTps' => strtoupper(self::firstNonEmpty($p['kodeTps'] ?? null, 'TPS1')),
            'kodeTutupPu' => in_array(self::firstNonEmpty($p['kodeTutupPu'] ?? null, '11'), ['11', '12', '14'], true) ? self::firstNonEmpty($p['kodeTutupPu'] ?? null, '11') : '11',
            'kodeValuta' => strtoupper(self::firstNonEmpty($p['kodeValuta'] ?? null, $h['kodeValuta'] ?? null, 'USD')),
            'kotaTtd' => self::firstNonEmpty($p['kotaTtd'] ?? null, 'JAKARTA'),
            'namaTtd' => self::firstNonEmpty($p['namaTtd'] ?? null),
            'ndpbm' => $kurs,
            'netto' => $netto,
            'nilaiBarang' => round(self::firstPositiveFloat($p['nilaiBarang'] ?? null, $cif), 2),
            'nilaiIncoterm' => round(self::firstPositiveFloat($p['nilaiIncoterm'] ?? null, $cif), 2),
            'nilaiMaklon' => round((float) ($p['nilaiMaklon'] ?? 0), 2),
            'nomorAju' => $nomorAju,
            'seri' => (int) ($p['seri'] ?? 1),
            'tanggalAju' => self::normalizeDate($p['tanggalAju'] ?? null),
            'tanggalTiba' => self::normalizeDate($p['tanggalTiba'] ?? null),
            'tanggalTtd' => self::normalizeDate($p['tanggalTtd'] ?? null),
            'totalDanaSawit' => round((float) ($p['totalDanaSawit'] ?? 0), 2),
            'vd' => round((float) ($p['vd'] ?? 0), 4),
            'volume' => $volume,
            'barang' => $barang,
            'entitas' => $entitas,
            'kemasan' => $kemasan,
            'kontainer' => $kontainer,
            'dokumen' => $dokumen,
            'pengangkut' => $pengangkut,
        ];

        if (!empty($p['kodePelTransit'])) {
            $out['kodePelTransit'] = strtoupper(trim((string) $p['kodePelTransit']));
        }
        if (!empty($p['nomorBc11'])) {
            $out['nomorBc11'] = (string) $p['nomorBc11'];
        }
        if (!empty($p['tanggalBc11'])) {
            $out['tanggalBc11'] = self::normalizeDate($p['tanggalBc11']);
        }
        if (!empty($p['posBc11'])) {
            $out['posBc11'] = (string) $p['posBc11'];
        }
        if (!empty($p['subposBc11'])) {
            $out['subposBc11'] = (string) $p['subposBc11'];
        }
        if (!empty($p['informasiKomponenBiaya']) && is_array($p['informasiKomponenBiaya'])) {
            $out['informasiKomponenBiaya'] = array_values($p['informasiKomponenBiaya']);
        }

        return $out;
    }

    protected static function serializeBc30(array $p): array
    {
        $h = is_array($p['header'] ?? null) ? $p['header'] : [];
        $nomorAju = preg_replace('/[^A-Za-z0-9]/', '', self::firstNonEmpty($p['nomorAju'] ?? null, $h['nomorAju'] ?? null));
        $kodeKantor = self::firstNonEmpty($p['kodeKantor'] ?? null, $h['kodeKantor'] ?? null, config('ceisa.company.default_kode_kantor', '040300'));
        $kurs = round(self::firstPositiveFloat($p['ndpbm'] ?? null, $p['ndbm_kurs'] ?? null, $h['ndbm'] ?? null, $h['ndpbm'] ?? null, 15850), 4);
        $fob = round(self::firstPositiveFloat($p['fob'] ?? null, $h['fob'] ?? null), 2);
        $freight = round((float) (($p['freight'] ?? null) !== '' && ($p['freight'] ?? null) !== null ? $p['freight'] : ($h['freight'] ?? 0)), 2);
        $asuransi = round((float) (($p['asuransi'] ?? null) !== '' && ($p['asuransi'] ?? null) !== null ? $p['asuransi'] : ($h['asuransi'] ?? 0)), 2);
        $bruto = round(self::firstPositiveFloat($p['bruto'] ?? null, $h['bruto'] ?? null), 4);
        $netto = round(self::firstPositiveFloat($p['netto'] ?? null, $h['netto'] ?? null), 4);

        $flagBarkir = in_array(strtoupper(self::firstNonEmpty($p['flagBarkir'] ?? null, 'T')), ['Y', 'T'], true) ? strtoupper(self::firstNonEmpty($p['flagBarkir'] ?? null, 'T')) : 'T';
        $flagCurah = in_array(self::firstNonEmpty($p['flagCurah'] ?? null, '2'), ['1', '2'], true) ? self::firstNonEmpty($p['flagCurah'] ?? null, '2') : '2';
        $flagMigas = in_array(self::firstNonEmpty($p['flagMigas'] ?? null, '2'), ['1', '2'], true) ? self::firstNonEmpty($p['flagMigas'] ?? null, '2') : '2';

        $pelMuat = strtoupper(self::firstNonEmpty($p['kodePelMuat'] ?? null, $h['kodePelMuat'] ?? null));
        $pelEkspor = strtoupper(self::firstNonEmpty($p['kodePelEkspor'] ?? null, $h['kodePelEkspor'] ?? null, $pelMuat));
        $pelTujuan = strtoupper(self::firstNonEmpty($p['kodePelTujuan'] ?? null, $h['kodePelTujuan'] ?? null));

        $kontainer = self::normalizeKontainer($p['kontainer'] ?? []);
        $kemasan = self::normalizeKemasan($p['kemasan'] ?? []);
        $dokumenSeriMap = [];
        $dokumen = self::normalizeDokumenBc30($p['dokumen'] ?? [], $dokumenSeriMap);
        $entitas = self::normalizeEntitasBc30($p['entitas'] ?? []);
        $pengangkut = self::normalizePengangkut($p['pengangkut'] ?? []);
        $kodeJenisEkspor = self::firstNonEmpty($p['kodeJenisEkspor'] ?? null, $h['kodeJenisEkspor'] ?? null, '1');
        $barang = self::normalizeBarangBc30($p['barang'] ?? [], $kurs, $kodeJenisEkspor, $dokumenSeriMap);
        $bankDevisa = self::normalizeBankDevisa($p['bankDevisa'] ?? []);
        $kesiapanBarang = self::normalizeKesiapanBarang($p['kesiapanBarang'] ?? [], $entitas, $kontainer, $p);

        if ($fob <= 0 && !empty($barang)) {
            $itemFobSum = round(array_sum(array_column($barang, 'fob')), 2);
            if ($itemFobSum > 0) {
                $fob = $itemFobSum;
            }
        }
        if ($netto <= 0 && !empty($barang)) {
            $netto = round(array_sum(array_column($barang, 'netto')), 4);
        }
        if ($bruto <= 0 && $netto > 0) {
            $bruto = round($netto, 4);
        }

        $kodeNegaraTujuan = strtoupper(self::firstNonEmpty($p['kodeNegaraTujuan'] ?? null));
        if ($kodeNegaraTujuan === '') {
            $ePenerima = collect($entitas)->firstWhere('kodeEntitas', '8');
            $kodeNegaraTujuan = strtoupper(trim((string) ($ePenerima['kodeNegara'] ?? '')));
        }

        $out = [
            'asalData' => 'S',
            'asuransi' => $asuransi,
            'bruto' => $bruto,
            'cif' => round(self::firstPositiveFloat($p['cif'] ?? null, $fob + $freight + $asuransi), 2),
            'disclaimer' => in_array(self::firstNonEmpty($p['disclaimer'] ?? null, '1'), ['0', '1'], true) ? self::firstNonEmpty($p['disclaimer'] ?? null, '1') : '1',
            'flagBarkir' => $flagBarkir,
            'flagCurah' => $flagCurah,
            'flagMigas' => $flagMigas,
            'fob' => $fob,
            'freight' => $freight,
            'idPengguna' => self::firstNonEmpty($p['idPengguna'] ?? null, config('ceisa.api.username', '')),
            'jabatanTtd' => self::firstNonEmpty($p['jabatanTtd'] ?? null, 'KUASA EKSPOR / PPJK'),
            'jumlahKontainer' => count($kontainer),
            'kodeAsuransi' => in_array(strtoupper(self::firstNonEmpty($p['kodeAsuransi'] ?? null, 'LN')), ['LN', 'DN'], true) ? strtoupper(self::firstNonEmpty($p['kodeAsuransi'] ?? null, 'LN')) : 'LN',
            'kodeCaraBayar' => self::firstNonEmpty($p['kodeCaraBayar'] ?? null, $h['kodeCaraBayar'] ?? null, '1'),
            'kodeCaraDagang' => self::firstNonEmpty($p['kodeCaraDagang'] ?? null, $h['kodeCaraDagang'] ?? null, '1'),
            'kodeDokumen' => '30',
            'kodeIncoterm' => strtoupper(self::firstNonEmpty($p['kodeIncoterm'] ?? null, $h['kodeIncoterm'] ?? null, 'FOB')),
            'kodeJenisEkspor' => $kodeJenisEkspor,
            'kodeJenisNilai' => strtoupper(self::firstNonEmpty($p['kodeJenisNilai'] ?? null, 'NTR')),
            'kodeJenisPengangkutan' => self::firstNonEmpty($p['kodeJenisPengangkutan'] ?? null, $pengangkut[0]['kodeCaraAngkut'] ?? null, '1'),
            'kodeJenisProsedur' => self::firstNonEmpty($p['kodeJenisProsedur'] ?? null, '1'),
            'kodeKantor' => $kodeKantor,
            'kodeKantorEkspor' => self::firstNonEmpty($p['kodeKantorEkspor'] ?? null, $h['kodeKantorEkspor'] ?? null, $kodeKantor),
            'kodeKantorMuat' => self::firstNonEmpty($p['kodeKantorMuat'] ?? null, $kodeKantor),
            'kodeKantorPeriksa' => self::firstNonEmpty($p['kodeKantorPeriksa'] ?? null, $kodeKantor),
            'kodeKategoriEkspor' => self::firstNonEmpty($p['kodeKategoriEkspor'] ?? null, $h['kodeKategoriEkspor'] ?? null, '1'),
            'kodeLokasi' => in_array(self::firstNonEmpty($p['kodeLokasi'] ?? null, '1'), ['1', '2', '3', '4', '5', '6', '7', '8'], true) ? self::firstNonEmpty($p['kodeLokasi'] ?? null, '1') : '1',
            'kodeNegaraTujuan' => $kodeNegaraTujuan,
            'kodePelEkspor' => $pelEkspor,
            'kodePelMuat' => $pelMuat,
            'kodePelTujuan' => $pelTujuan,
            'kodePelBongkar' => strtoupper(self::firstNonEmpty($p['kodePelBongkar'] ?? null, $pelTujuan)),
            'kodeTps' => strtoupper(self::firstNonEmpty($p['kodeTps'] ?? null, 'TPS1')),
            'kodeValuta' => strtoupper(self::firstNonEmpty($p['kodeValuta'] ?? null, $h['kodeValuta'] ?? null, 'USD')),
            'kotaTtd' => self::firstNonEmpty($p['kotaTtd'] ?? null, 'JAKARTA'),
            'namaTtd' => self::firstNonEmpty($p['namaTtd'] ?? null),
            'ndpbm' => $kurs,
            'netto' => $netto,
            'nilaiMaklon' => round((float) ($p['nilaiMaklon'] ?? 0), 2),
            'nomorAju' => $nomorAju,
            'seri' => (int) ($p['seri'] ?? 1),
            'tanggalAju' => self::normalizeDate($p['tanggalAju'] ?? null),
            'tanggalEkspor' => self::normalizeDate($p['tanggalEkspor'] ?? null),
            'tanggalPeriksa' => self::normalizeDate($p['tanggalPeriksa'] ?? ($kesiapanBarang[0]['tanggalPkb'] ?? null)),
            'tanggalTtd' => self::normalizeDate($p['tanggalTtd'] ?? null),
            'totalDanaSawit' => round((float) ($p['totalDanaSawit'] ?? 0), 2),
            'barang' => $barang,
            'entitas' => $entitas,
            'kemasan' => $kemasan,
            'kontainer' => $kontainer,
            'dokumen' => $dokumen,
            'pengangkut' => $pengangkut,
            'bankDevisa' => $bankDevisa,
            'kesiapanBarang' => $kesiapanBarang,
        ];

        if ((string) $out['kodeCaraBayar'] === '9' && !empty($p['kodePembayar'])) {
            $out['kodePembayar'] = (string) $p['kodePembayar'];
        }

        return $out;
    }

    /**
     * Validasi struktural terhadap spesifikasi JSON Schema Draft-07 resmi DJBC.
     *
     * @return array{valid: bool, schema_version: string, errors: array<int, array<string, string>>}
     */
    public static function validateOfficialSchema(array $serialized, string $jenisDokumen = '20'): array
    {
        $isExport = (string) $jenisDokumen === '30';
        $version = $isExport ? self::BC30_SCHEMA_VERSION : self::BC20_SCHEMA_VERSION;
        $errors = [];

        $addErr = function (string $field, string $message) use (&$errors): void {
            $errors[] = ['field' => $field, 'message' => $message];
        };

        $requiredTop = $isExport
            ? [
                'asuransi', 'bruto', 'flagBarkir', 'flagMigas', 'fob', 'freight', 'jabatanTtd',
                'jumlahKontainer', 'kodeAsuransi', 'kodeCaraBayar', 'kodeJenisEkspor', 'kodeJenisPengangkutan',
                'kodeKantor', 'kodeKantorEkspor', 'kodeKantorMuat', 'kodeKategoriEkspor', 'kodeLokasi',
                'kodePelEkspor', 'kodePelMuat', 'kodePelTujuan', 'kodeValuta', 'kotaTtd', 'namaTtd',
                'ndpbm', 'netto', 'nomorAju', 'tanggalPeriksa', 'tanggalTtd',
                'barang', 'entitas', 'kemasan', 'dokumen', 'pengangkut', 'bankDevisa', 'kesiapanBarang',
            ]
            : [
                'asuransi', 'bruto', 'cif', 'kodeJenisImpor', 'freight', 'jabatanTtd', 'jumlahKontainer',
                'kodeCaraBayar', 'kodeKantor', 'kodePelMuat', 'kodePelTujuan', 'kodeTps', 'kodeTutupPu',
                'kodeValuta', 'kotaTtd', 'namaTtd', 'ndpbm', 'netto', 'nomorAju', 'tanggalTtd', 'tanggalTiba',
                'biayaTambahan', 'biayaPengurang', 'barang', 'entitas', 'kemasan', 'dokumen', 'pengangkut',
            ];

        foreach ($requiredTop as $reqKey) {
            if (!array_key_exists($reqKey, $serialized) || $serialized[$reqKey] === '' || $serialized[$reqKey] === null) {
                $addErr($reqKey, "Field skema resmi wajib `{$reqKey}` belum terisi.");
            }
        }

        if ((float) ($serialized['ndpbm'] ?? 0) <= 0) {
            $addErr('ndpbm', 'Kurs NDPBM (ndpbm) wajib lebih besar dari 0.');
        }
        if ($isExport) {
            if ((float) ($serialized['fob'] ?? 0) <= 0) {
                $addErr('fob', 'Nilai FOB transaksi header wajib lebih besar dari 0.');
            }
        } elseif ((float) ($serialized['cif'] ?? 0) <= 0) {
            $addErr('cif', 'Nilai Pabean CIF header wajib lebih besar dari 0.');
        }

        $expectedKode = $isExport ? '30' : '20';
        if (($serialized['kodeDokumen'] ?? '') !== $expectedKode) {
            $addErr('kodeDokumen', "Field kodeDokumen harus bernilai '{$expectedKode}'.");
        }

        if (!preg_match('/^[A-Za-z0-9]{26}$/', (string) ($serialized['nomorAju'] ?? ''))) {
            $addErr('nomorAju', 'Field nomorAju harus tepat 26 karakter alfanumerik (pattern ^[A-Za-z0-9]{26}$).');
        }

        if ($isExport) {
            if (($serialized['flagBarkir'] ?? '') === 'T' && !in_array((string) ($serialized['flagCurah'] ?? ''), ['1', '2'], true)) {
                $addErr('flagCurah', 'Skema BC 3.0 mensyaratkan flagCurah (1/2) saat flagBarkir bernilai T.');
            }
            if ((string) ($serialized['kodeCaraBayar'] ?? '') === '9' && empty($serialized['kodePembayar'])) {
                $addErr('kodePembayar', 'Skema BC 3.0 mensyaratkan kodePembayar saat kodeCaraBayar bernilai 9.');
            }
            foreach (['tanggalPeriksa', 'tanggalTtd'] as $dKey) {
                if (!empty($serialized[$dKey]) && !preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $serialized[$dKey])) {
                    $addErr($dKey, "Format tanggal {$dKey} harus YYYY-MM-DD.");
                }
            }
        } else {
            if (!in_array((string) ($serialized['kodeTutupPu'] ?? ''), ['11', '12', '14'], true)) {
                $addErr('kodeTutupPu', 'Field kodeTutupPu harus bernilai 11 (BC 1.1), 12 (BC 1.2), atau 14 (BC 1.4).');
            }
            foreach (['tanggalTiba', 'tanggalTtd'] as $dKey) {
                if (!empty($serialized[$dKey]) && !preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $serialized[$dKey])) {
                    $addErr($dKey, "Format tanggal {$dKey} harus YYYY-MM-DD.");
                }
            }
        }

        // Validasi array kemasan
        if (empty($serialized['kemasan']) || !is_array($serialized['kemasan'])) {
            $addErr('kemasan', 'Array kemasan[] wajib minimal 1 baris.');
        }

        // Validasi entitas lokal (kodeJenisIdentitas '6' wajib 22 digit NITKU, '5' wajib 15 digit NPWP) & nama/alamat wajib
        $domesticMandatory = $isExport ? ['2', '7', '4'] : ['1', '7', '11', '4'];
        $foreignMandatory = $isExport ? '8' : '9';
        foreach (($serialized['entitas'] ?? []) as $entIdx => $entRow) {
            $kEnt = (string) ($entRow['kodeEntitas'] ?? '');
            if (in_array($kEnt, $domesticMandatory, true)) {
                if (trim((string) ($entRow['namaEntitas'] ?? '')) === '') {
                    $addErr("entitas.{$entIdx}.namaEntitas", "Entitas kode {$kEnt}: namaEntitas wajib diisi.");
                }
                if (trim((string) ($entRow['alamatEntitas'] ?? '')) === '') {
                    $addErr("entitas.{$entIdx}.alamatEntitas", "Entitas kode {$kEnt}: alamatEntitas wajib diisi.");
                }
            } elseif ($kEnt === $foreignMandatory && trim((string) ($entRow['namaEntitas'] ?? '')) === '') {
                $addErr("entitas.{$entIdx}.namaEntitas", "Entitas mitra LN kode {$kEnt}: namaEntitas wajib diisi.");
            }
            if (!in_array($kEnt, ['1', '2', '4', '7', '11'], true)) {
                continue;
            }
            $kJenis = (string) ($entRow['kodeJenisIdentitas'] ?? '');
            $noDigits = preg_replace('/[^0-9]/', '', (string) ($entRow['nomorIdentitas'] ?? ''));
            if ($kJenis === '6' && strlen($noDigits) !== 22) {
                $addErr("entitas.{$entIdx}.nomorIdentitas", "Entitas kode {$kEnt} dengan jenis identitas NITKU (6) wajib tepat 22 digit (terisi " . strlen($noDigits) . ' digit).');
            } elseif ($kJenis === '5' && strlen($noDigits) !== 15) {
                $addErr("entitas.{$entIdx}.nomorIdentitas", "Entitas kode {$kEnt} dengan jenis identitas NPWP 15 digit (5) wajib tepat 15 digit (terisi " . strlen($noDigits) . ' digit).');
            }
        }

        // Validasi array pengangkut
        if (empty($serialized['pengangkut']) || !is_array($serialized['pengangkut'])) {
            $addErr('pengangkut', 'Array pengangkut[] wajib minimal 1 baris.');
        } else {
            $pk = $serialized['pengangkut'][0] ?? [];
            foreach (['namaPengangkut', 'nomorPengangkut', 'kodeCaraAngkut', 'seriPengangkut'] as $pkField) {
                if (trim((string) ($pk[$pkField] ?? '')) === '') {
                    $addErr("pengangkut.{$pkField}", "Field pengangkut[0].{$pkField} wajib diisi.");
                }
            }
        }

        // Validasi barang per-item sesuai schema
        if (empty($serialized['barang']) || !is_array($serialized['barang'])) {
            $addErr('barang', 'Array barang[] wajib minimal 1 item.');
        } else {
            $requiredItemKeys = $isExport
                ? ['fob', 'hargaPatokan', 'hargaSatuan', 'jumlahKemasan', 'kodeJenisKemasan', 'merk', 'posTarif', 'spesifikasiLain', 'tipe', 'uraian', 'kodeJenisEkspor']
                : ['asuransi', 'cif', 'fob', 'freight', 'hargaSatuan', 'jumlahKemasan', 'jumlahSatuan', 'kodeJenisKemasan', 'kodeSatuanBarang', 'merk', 'posTarif', 'saldoAkhir', 'saldoAwal', 'seriBarang', 'tipe', 'uraian', 'metodePenentuanNilai', 'statementPerbedaanHarga', 'barangTarif', 'barangVd'];

            foreach ($serialized['barang'] as $idx => $item) {
                $seri = $item['seriBarang'] ?? ($idx + 1);
                foreach ($requiredItemKeys as $ikey) {
                    if (!array_key_exists($ikey, $item) || $item[$ikey] === '' || $item[$ikey] === null) {
                        $addErr("barang[{$idx}].{$ikey}", "Item #{$seri}: field wajib `{$ikey}` belum terisi.");
                    }
                }
                if (!preg_match('/^\d{8}$/', (string) ($item['posTarif'] ?? ''))) {
                    $addErr("barang[{$idx}].posTarif", "Item #{$seri}: posTarif (HS Code) wajib 8 digit angka.");
                }
                if ($isExport && (float) ($item['fob'] ?? 0) <= 0) {
                    $addErr("barang[{$idx}].fob", "Item #{$seri}: nilai FOB barang wajib lebih besar dari 0.");
                }
                if (!$isExport && (float) ($item['cif'] ?? 0) <= 0) {
                    $addErr("barang[{$idx}].cif", "Item #{$seri}: nilai CIF barang wajib lebih besar dari 0.");
                }
                if (strlen((string) ($item['merk'] ?? '')) < 2 || strlen((string) ($item['tipe'] ?? '')) < 2) {
                    $addErr("barang[{$idx}].merk", "Item #{$seri}: merk & tipe minimal 2 karakter sesuai JSON Schema DJBC.");
                }
            }
        }

        if ($isExport) {
            if (empty($serialized['kesiapanBarang'][0])) {
                $addErr('kesiapanBarang', 'Skema BC 3.0 mewajibkan minimal 1 entry kesiapanBarang[].');
            } else {
                $kb = $serialized['kesiapanBarang'][0];
                foreach (['kodeJenisGudang', 'namaPic', 'alamat', 'nomorTelpPic', 'lokasiSiapPeriksa', 'tanggalPkb', 'waktuSiapPeriksa'] as $kbField) {
                    if (empty($kb[$kbField])) {
                        $addErr("kesiapanBarang.{$kbField}", "Field kesiapanBarang[0].{$kbField} wajib diisi.");
                    }
                }
            }
        }

        return [
            'valid' => count($errors) === 0,
            'schema_version' => $version,
            'errors' => $errors,
        ];
    }

    protected static function normalizeEntitasBc20(array $rawEntitas): array
    {
        $byCode = collect($rawEntitas)->keyBy(fn ($e) => (string) ($e['kodeEntitas'] ?? ''));

        $e1 = $byCode->get('1', []);
        $e7 = $byCode->get('7', []);
        $e9 = $byCode->get('9', []);
        $e10 = $byCode->get('10', []);
        $e11 = $byCode->get('11', []);
        $e4 = $byCode->get('4', []);

        $rawNpwp1 = trim((string) ($e1['nomorIdentitas'] ?? '')) !== '' ? $e1['nomorIdentitas'] : config('ceisa.company.npwp', '');
        $id1 = self::normalizeIdentity($rawNpwp1, $e1['kodeJenisIdentitas'] ?? null);
        $rawNpwp7 = trim((string) ($e7['nomorIdentitas'] ?? '')) !== '' ? $e7['nomorIdentitas'] : $rawNpwp1;
        $id7 = self::normalizeIdentity($rawNpwp7, $e7['kodeJenisIdentitas'] ?? null);
        $rawNpwp11 = trim((string) ($e11['nomorIdentitas'] ?? '')) !== '' ? $e11['nomorIdentitas'] : $rawNpwp1;
        $id11 = self::normalizeIdentity($rawNpwp11, $e11['kodeJenisIdentitas'] ?? null);

        $nama1 = self::firstNonEmpty($e1['namaEntitas'] ?? null, config('ceisa.company.name', ''));
        $alamat1 = self::firstNonEmpty($e1['alamatEntitas'] ?? null, config('ceisa.company.address', ''));

        $supNama = self::firstNonEmpty($e9['namaEntitas'] ?? null, $e10['namaEntitas'] ?? null);
        $supAlamat = self::firstNonEmpty($e9['alamatEntitas'] ?? null, $e10['alamatEntitas'] ?? null);
        $supNegara = strtoupper(self::firstNonEmpty($e9['kodeNegara'] ?? null, $e10['kodeNegara'] ?? null));

        $out = [
            [
                'seriEntitas' => 1,
                'kodeEntitas' => '1',
                'kodeJenisIdentitas' => $id1['type'],
                'nomorIdentitas' => $id1['number'],
                'nibEntitas' => preg_replace('/[^0-9]/', '', self::firstNonEmpty($e1['nibEntitas'] ?? null, config('ceisa.company.nib', ''))),
                'namaEntitas' => $nama1,
                'alamatEntitas' => $alamat1,
                'kodeJenisApi' => in_array((string) ($e1['kodeJenisApi'] ?? '01'), ['00', '01', '02'], true) ? (string) ($e1['kodeJenisApi'] ?? '01') : '01',
                'kodeStatus' => self::firstNonEmpty($e1['kodeStatus'] ?? null, 'LAINNYA'),
            ],
            [
                'seriEntitas' => 2,
                'kodeEntitas' => '7',
                'kodeJenisIdentitas' => $id7['type'],
                'nomorIdentitas' => $id7['number'],
                'namaEntitas' => self::firstNonEmpty($e7['namaEntitas'] ?? null, $nama1),
                'alamatEntitas' => self::firstNonEmpty($e7['alamatEntitas'] ?? null, $alamat1),
                'kodeAfiliasi' => in_array((string) ($e7['kodeAfiliasi'] ?? 'TAH'), ['AFL', 'CTR', 'FAM', 'TAH'], true) ? (string) ($e7['kodeAfiliasi'] ?? 'TAH') : 'TAH',
            ],
            [
                'seriEntitas' => 3,
                'kodeEntitas' => '9',
                'kodeNegara' => $supNegara,
                'namaEntitas' => $supNama,
                'alamatEntitas' => $supAlamat,
            ],
            [
                'seriEntitas' => 4,
                'kodeEntitas' => '10',
                'kodeNegara' => strtoupper(self::firstNonEmpty($e10['kodeNegara'] ?? null, $supNegara)),
                'namaEntitas' => self::firstNonEmpty($e10['namaEntitas'] ?? null, $supNama),
                'alamatEntitas' => self::firstNonEmpty($e10['alamatEntitas'] ?? null, $supAlamat),
            ],
            [
                'seriEntitas' => 5,
                'kodeEntitas' => '11',
                'kodeJenisIdentitas' => $id11['type'],
                'nomorIdentitas' => $id11['number'],
                'namaEntitas' => self::firstNonEmpty($e11['namaEntitas'] ?? null, $nama1),
                'alamatEntitas' => self::firstNonEmpty($e11['alamatEntitas'] ?? null, $alamat1),
            ],
        ];

        $ppjkNama = self::firstNonEmpty($e4['namaEntitas'] ?? null);
        $ppjkRaw = self::firstNonEmpty($e4['nomorIdentitas'] ?? null);
        $idPpjk = self::normalizeIdentity($ppjkRaw, $e4['kodeJenisIdentitas'] ?? null);
        if ($ppjkNama !== '' || $idPpjk['number'] !== '') {
            $out[] = [
                'seriEntitas' => 6,
                'kodeEntitas' => '4',
                'kodeJenisIdentitas' => $idPpjk['type'],
                'nomorIdentitas' => $idPpjk['number'],
                'namaEntitas' => self::firstNonEmpty($ppjkNama, config('ceisa.company.name', $nama1)),
                'alamatEntitas' => self::firstNonEmpty($e4['alamatEntitas'] ?? null, config('ceisa.company.address', ''), $alamat1),
            ];
        }

        return $out;
    }

    protected static function normalizeEntitasBc30(array $rawEntitas): array
    {
        $byCode = collect($rawEntitas)->keyBy(fn ($e) => (string) ($e['kodeEntitas'] ?? ''));

        $e2 = $byCode->get('2', []);
        $e7 = $byCode->get('7', []);
        $e8 = $byCode->get('8', []);
        $e6 = $byCode->get('6', []);
        $e4 = $byCode->get('4', []);

        $rawNpwp2 = trim((string) ($e2['nomorIdentitas'] ?? '')) !== '' ? $e2['nomorIdentitas'] : config('ceisa.company.npwp', '');
        $id2 = self::normalizeIdentity($rawNpwp2, $e2['kodeJenisIdentitas'] ?? null);
        $rawNpwp7 = trim((string) ($e7['nomorIdentitas'] ?? '')) !== '' ? $e7['nomorIdentitas'] : $rawNpwp2;
        $id7 = self::normalizeIdentity($rawNpwp7, $e7['kodeJenisIdentitas'] ?? null);

        $nama2 = self::firstNonEmpty($e2['namaEntitas'] ?? null, config('ceisa.company.name', ''));
        $alamat2 = self::firstNonEmpty($e2['alamatEntitas'] ?? null, config('ceisa.company.address', ''));

        $penerimaNama = self::firstNonEmpty($e8['namaEntitas'] ?? null, $e6['namaEntitas'] ?? null);
        $penerimaAlamat = self::firstNonEmpty($e8['alamatEntitas'] ?? null, $e6['alamatEntitas'] ?? null);
        $penerimaNegara = strtoupper(self::firstNonEmpty($e8['kodeNegara'] ?? null, $e6['kodeNegara'] ?? null));

        $out = [
            [
                'seriEntitas' => 1,
                'kodeEntitas' => '2',
                'kodeJenisIdentitas' => $id2['type'],
                'nomorIdentitas' => $id2['number'],
                'nibEntitas' => preg_replace('/[^0-9]/', '', self::firstNonEmpty($e2['nibEntitas'] ?? null, config('ceisa.company.nib', ''))),
                'namaEntitas' => $nama2,
                'alamatEntitas' => $alamat2,
            ],
            [
                'seriEntitas' => 2,
                'kodeEntitas' => '7',
                'kodeJenisIdentitas' => $id7['type'],
                'nomorIdentitas' => $id7['number'],
                'namaEntitas' => self::firstNonEmpty($e7['namaEntitas'] ?? null, $nama2),
                'alamatEntitas' => self::firstNonEmpty($e7['alamatEntitas'] ?? null, $alamat2),
            ],
            [
                'seriEntitas' => 3,
                'kodeEntitas' => '8',
                'kodeNegara' => $penerimaNegara,
                'namaEntitas' => $penerimaNama,
                'alamatEntitas' => $penerimaAlamat,
            ],
            [
                'seriEntitas' => 4,
                'kodeEntitas' => '6',
                'kodeNegara' => strtoupper(self::firstNonEmpty($e6['kodeNegara'] ?? null, $penerimaNegara)),
                'namaEntitas' => self::firstNonEmpty($e6['namaEntitas'] ?? null, $penerimaNama),
                'alamatEntitas' => self::firstNonEmpty($e6['alamatEntitas'] ?? null, $penerimaAlamat),
            ],
        ];

        $ppjkNama = self::firstNonEmpty($e4['namaEntitas'] ?? null);
        $idPpjk = self::normalizeIdentity((string) ($e4['nomorIdentitas'] ?? ''), $e4['kodeJenisIdentitas'] ?? null);
        if ($ppjkNama !== '' || $idPpjk['number'] !== '') {
            $out[] = [
                'seriEntitas' => 5,
                'kodeEntitas' => '4',
                'kodeJenisIdentitas' => $idPpjk['type'],
                'nomorIdentitas' => $idPpjk['number'],
                'namaEntitas' => self::firstNonEmpty($ppjkNama, config('ceisa.company.name', $nama2)),
                'alamatEntitas' => self::firstNonEmpty($e4['alamatEntitas'] ?? null, config('ceisa.company.address', ''), $alamat2),
            ];
        }

        return $out;
    }

    protected static function normalizeKemasan(array $rows): array
    {
        $out = [];
        foreach (array_values($rows) as $idx => $k) {
            $out[] = [
                'seriKemasan' => (int) ($k['seriKemasan'] ?? ($idx + 1)),
                'kodeJenisKemasan' => strtoupper(trim((string) ($k['kodeJenisKemasan'] ?? 'PK'))) ?: 'PK',
                'jumlahKemasan' => max(1, (int) ($k['jumlahKemasan'] ?? 1)),
                'merkKemasan' => trim((string) ($k['merkKemasan'] ?? 'TANPA MEREK')) ?: 'TANPA MEREK',
            ];
        }

        return $out;
    }

    protected static function normalizeKontainer(array $rows): array
    {
        $out = [];
        foreach (array_values($rows) as $idx => $c) {
            $no = strtoupper(trim((string) ($c['nomorKontainer'] ?? '')));
            if ($no === '') {
                continue;
            }
            $ukuran = (string) ($c['kodeUkuranKontainer'] ?? '40');
            $out[] = [
                'seriKontainer' => $idx + 1,
                'nomorKontainer' => $no,
                'kodeUkuranKontainer' => in_array($ukuran, ['20', '40', '45', '60'], true) ? $ukuran : '40',
                'kodeJenisKontainer' => in_array((string) ($c['kodeJenisKontainer'] ?? '8'), ['4', '7', '8'], true) ? (string) ($c['kodeJenisKontainer'] ?? '8') : '8',
                'kodeTipeKontainer' => (string) ($c['kodeTipeKontainer'] ?? '1'),
            ];
        }

        return $out;
    }

    protected static function normalizePengangkut(array $rows): array
    {
        $out = [];
        foreach (array_values($rows) as $idx => $pk) {
            $out[] = [
                'seriPengangkut' => (int) ($pk['seriPengangkut'] ?? ($idx + 1)),
                'kodeCaraAngkut' => self::firstNonEmpty($pk['kodeCaraAngkut'] ?? null, '1'),
                'namaPengangkut' => self::firstNonEmpty($pk['namaPengangkut'] ?? null, $pk['nama_sarana_pengangkut'] ?? null),
                'nomorPengangkut' => self::firstNonEmpty($pk['nomorPengangkut'] ?? null, $pk['nomor_voyage'] ?? null, '-'),
                'kodeBendera' => strtoupper(self::firstNonEmpty($pk['kodeBendera'] ?? null, 'ID')),
            ];
        }

        return $out;
    }

    protected static function normalizeDokumenBc20(array $rows, array &$seriMap = []): array
    {
        $invoice = [];
        $transport = [];
        $others = [];
        $seriMap = [];

        foreach (array_values($rows) as $originalIdx => $d) {
            $kode = (string) ($d['kodeDokumen'] ?? '999');
            $origSeri = (int) ($d['seriDokumen'] ?? ($originalIdx + 1));
            $clean = [
                '_origSeri' => $origSeri,
                'kodeDokumen' => $kode,
                'nomorDokumen' => (string) ($d['nomorDokumen'] ?? ''),
                'tanggalDokumen' => self::normalizeDate($d['tanggalDokumen'] ?? null),
            ];
            if (!empty($d['idDokumen'])) {
                $clean['idDokumen'] = (string) $d['idDokumen'];
            }
            if (!empty($d['kodeFasilitas'])) {
                $clean['kodeFasilitas'] = (string) $d['kodeFasilitas'];
            }
            if (!empty($d['kodeIjin'])) {
                $clean['kodeIjin'] = (string) $d['kodeIjin'];
            }

            if ($kode === '380' && empty($invoice)) {
                $invoice[] = $clean;
            } elseif (in_array($kode, ['705', '740'], true) && empty($transport)) {
                $transport[] = $clean;
            } else {
                $others[] = $clean;
            }
        }

        $ordered = array_merge($invoice, $transport, $others);
        foreach ($ordered as $i => &$doc) {
            $newSeri = $i + 1;
            $origSeri = (int) ($doc['_origSeri'] ?? $newSeri);
            unset($doc['_origSeri']);
            $seriMap[$origSeri] = $newSeri;
            $doc['seriDokumen'] = $newSeri;
        }
        unset($doc);

        return $ordered;
    }

    protected static function normalizeDokumenBc30(array $rows, array &$seriMap = []): array
    {
        $invoice = [];
        $packingList = [];
        $others = [];
        $seriMap = [];

        foreach (array_values($rows) as $originalIdx => $d) {
            $kode = (string) ($d['kodeDokumen'] ?? '999');
            $origSeri = (int) ($d['seriDokumen'] ?? ($originalIdx + 1));
            $clean = [
                '_origSeri' => $origSeri,
                'kodeDokumen' => $kode,
                'nomorDokumen' => (string) ($d['nomorDokumen'] ?? ''),
                'tanggalDokumen' => self::normalizeDate($d['tanggalDokumen'] ?? null),
            ];
            if (!empty($d['idDokumen'])) {
                $clean['idDokumen'] = (string) $d['idDokumen'];
            }
            if (!empty($d['kodeFasilitas'])) {
                $clean['kodeFasilitas'] = (string) $d['kodeFasilitas'];
            }
            if (!empty($d['kodeIjin'])) {
                $clean['kodeIjin'] = (string) $d['kodeIjin'];
            }

            if ($kode === '380' && empty($invoice)) {
                $invoice[] = $clean;
            } elseif ($kode === '217' && empty($packingList)) {
                $packingList[] = $clean;
            } else {
                $others[] = $clean;
            }
        }

        $ordered = array_merge($invoice, $packingList, $others);
        foreach ($ordered as $i => &$doc) {
            $newSeri = $i + 1;
            $origSeri = (int) ($doc['_origSeri'] ?? $newSeri);
            unset($doc['_origSeri']);
            $seriMap[$origSeri] = $newSeri;
            $doc['seriDokumen'] = $newSeri;
        }
        unset($doc);

        return $ordered;
    }

    protected static function normalizeBarangBc20(array $rows, float $kurs, array $dokumenSeriMap = []): array
    {
        $out = [];
        foreach (array_values($rows) as $idx => $b) {
            $seri = (int) ($b['seriBarang'] ?? ($idx + 1));
            $merk = self::firstNonEmpty($b['merk'] ?? null, 'TANPA MEREK');
            if (strlen($merk) < 2) {
                $merk = 'TANPA MEREK';
            }
            $tipe = self::firstNonEmpty($b['tipe'] ?? null, 'TANPA TIPE');
            if (strlen($tipe) < 2) {
                $tipe = 'TANPA TIPE';
            }

            $qty = max(0.0001, self::firstPositiveFloat($b['jumlahSatuan'] ?? null, $b['jumlah_satuan'] ?? null, 1));
            $fobItem = round(self::firstPositiveFloat($b['fob'] ?? null, $b['nilai_fob'] ?? null, $b['nilaiFob'] ?? null, $b['nilaiBarang'] ?? null, $b['nilai_barang'] ?? null, $b['cif'] ?? null), 2);
            $cif = round(self::firstPositiveFloat($b['cif'] ?? null, $fobItem), 2);
            if ($fobItem <= 0 && $cif > 0) {
                $fobItem = $cif;
            }
            $nettoItem = round(self::firstPositiveFloat($b['netto'] ?? null, $b['bruto'] ?? null), 4);
            $posTarif = preg_replace('/[^0-9]/', '', self::firstNonEmpty($b['posTarif'] ?? null, $b['hs_code'] ?? null, $b['kode_hs'] ?? null, $b['kodeHs'] ?? null, $b['hs'] ?? null));
            $uraian = self::firstNonEmpty($b['uraian'] ?? null, $b['uraian_barang'] ?? null, $b['nama_barang'] ?? null);

            $tarifs = $b['barangTarif'] ?? [];
            usort($tarifs, function ($a, $bRow) {
                $aIsBm = in_array(strtoupper((string) ($a['kodeJenisPungutan'] ?? '')), ['BM', 'BMKITE'], true) ? 0 : 1;
                $bIsBm = in_array(strtoupper((string) ($bRow['kodeJenisPungutan'] ?? '')), ['BM', 'BMKITE'], true) ? 0 : 1;
                return $aIsBm <=> $bIsBm;
            });

            $cleanTarifs = array_values(array_map(fn ($t) => [
                'kodeJenisPungutan' => (string) ($t['kodeJenisPungutan'] ?? 'BM'),
                'kodeJenisTarif' => (string) ($t['kodeJenisTarif'] ?? '1'),
                'kodeFasilitasTarif' => (string) ($t['kodeFasilitasTarif'] ?? '1'),
                'tarifFasilitas' => round((float) ($t['tarifFasilitas'] ?? 0), 2),
                'tarif' => round((float) ($t['tarif'] ?? 0), 2),
                'nilaiBayar' => round((float) ($t['nilaiBayar'] ?? 0), 2),
                'nilaiFasilitas' => round((float) ($t['nilaiFasilitas'] ?? 0), 2),
                'jumlahSatuan' => round((float) ($t['jumlahSatuan'] ?? $qty), 4),
                'seriBarang' => $seri,
            ], $tarifs));

            $cleanDocs = [];
            $seenDocSeri = [];
            foreach (($b['barangDokumen'] ?? []) as $bd) {
                $rawSeri = is_array($bd) ? (int) ($bd['seriDokumen'] ?? 1) : (int) $bd;
                $mappedSeri = $dokumenSeriMap[$rawSeri] ?? $rawSeri;
                if ($mappedSeri > 0 && !isset($seenDocSeri[$mappedSeri])) {
                    $seenDocSeri[$mappedSeri] = true;
                    $cleanDocs[] = ['seriDokumen' => (string) $mappedSeri];
                }
            }

            $barangVd = !empty($b['barangVd']) && is_array($b['barangVd'])
                ? array_values($b['barangVd'])
                : [['kodeJenisVd' => 'NTR', 'nilaiBarangVd' => 0.0]];

            $out[] = [
                'seriBarang' => $seri,
                'kodeBarang' => self::firstNonEmpty($b['kodeBarang'] ?? null, 'BRG-' . str_pad((string) $seri, 3, '0', STR_PAD_LEFT)),
                'posTarif' => $posTarif,
                'uraian' => $uraian,
                'merk' => $merk,
                'tipe' => $tipe,
                'spesifikasiLain' => self::firstNonEmpty($b['spesifikasiLain'] ?? null, '-'),
                'kodeKondisiBarang' => self::firstNonEmpty($b['kodeKondisiBarang'] ?? null, '1'),
                'kodeNegaraAsal' => strtoupper(self::firstNonEmpty($b['kodeNegaraAsal'] ?? null, $b['kode_negara_asal'] ?? null, $b['negaraAsal'] ?? null, 'CN')),
                'kodeSatuanBarang' => strtoupper(self::firstNonEmpty($b['kodeSatuanBarang'] ?? null, $b['kode_satuan'] ?? null, $b['kodeSatuan'] ?? null, 'C62')),
                'jumlahSatuan' => round($qty, 4),
                'jumlahKemasan' => round(self::firstPositiveFloat($b['jumlahKemasan'] ?? null, $b['jumlah_kemasan'] ?? null, 1), 2),
                'kodeJenisKemasan' => strtoupper(self::firstNonEmpty($b['kodeJenisKemasan'] ?? null, $b['kode_jenis_kemasan'] ?? null, 'PK')),
                'netto' => $nettoItem,
                'bruto' => round(self::firstPositiveFloat($b['bruto'] ?? null, $nettoItem), 4),
                'volume' => round((float) ($b['volume'] ?? 0), 4),
                'cif' => $cif,
                'cifRupiah' => round(self::firstPositiveFloat($b['cifRupiah'] ?? null, $cif * $kurs), 2),
                'fob' => $fobItem,
                'freight' => round((float) ($b['freight'] ?? 0), 2),
                'asuransi' => round((float) ($b['asuransi'] ?? 0), 2),
                'hargaSatuan' => round(self::firstPositiveFloat($b['hargaSatuan'] ?? null, $b['harga_satuan'] ?? null, $cif / max(1, $qty)), 4),
                'hargaPenyerahan' => round(self::firstPositiveFloat($b['hargaPenyerahan'] ?? null, $cif * $kurs), 2),
                'hargaPerolehan' => round(self::firstPositiveFloat($b['hargaPerolehan'] ?? null, $cif * $kurs), 2),
                'hargaPatokan' => round((float) ($b['hargaPatokan'] ?? 0), 2),
                'hargaEkspor' => round((float) ($b['hargaEkspor'] ?? 0), 2),
                'diskon' => round((float) ($b['diskon'] ?? 0), 2),
                'ndpbm' => $kurs,
                'nilaiBarang' => $cif,
                'nilaiDevisa' => $cif,
                'nilaiDanaSawit' => round((float) ($b['nilaiDanaSawit'] ?? 0), 2),
                'nilaiTambah' => round((float) ($b['nilaiTambah'] ?? 0), 2),
                'saldoAwal' => round(self::firstPositiveFloat($b['saldoAwal'] ?? null, $qty), 4),
                'saldoAkhir' => round(self::firstPositiveFloat($b['saldoAkhir'] ?? null, $qty), 4),
                'pernyataanLartas' => ($b['pernyataanLartas'] ?? 'T') === 'Y' ? 'Y' : 'T',
                'persentaseImpor' => (int) ($b['persentaseImpor'] ?? 100),
                'metodePenentuanNilai' => self::firstNonEmpty($b['metodePenentuanNilai'] ?? null, 'Metode 1'),
                'alasanMetodePenentuanNilai' => $b['alasanMetodePenentuanNilai'] ?? null,
                'statementPerbedaanHarga' => ($b['statementPerbedaanHarga'] ?? 'T') === 'Y' ? 'Y' : 'T',
                'barangVd' => $barangVd,
                'barangSpekKhusus' => array_values($b['barangSpekKhusus'] ?? []),
                'barangDokumen' => $cleanDocs,
                'barangTarif' => $cleanTarifs,
            ];
        }

        return $out;
    }

    protected static function normalizeBarangBc30(array $rows, float $kurs, string $kodeJenisEkspor, array $dokumenSeriMap = []): array
    {
        $out = [];
        foreach (array_values($rows) as $idx => $b) {
            $seri = (int) ($b['seriBarang'] ?? ($idx + 1));
            $merk = self::firstNonEmpty($b['merk'] ?? null, 'TANPA MEREK');
            if (strlen($merk) < 2) {
                $merk = 'TANPA MEREK';
            }
            $tipe = self::firstNonEmpty($b['tipe'] ?? null, 'TANPA TIPE');
            if (strlen($tipe) < 2) {
                $tipe = 'TANPA TIPE';
            }

            $qty = max(0.0001, self::firstPositiveFloat($b['jumlahSatuan'] ?? null, $b['jumlah_satuan'] ?? null, 1));
            $fob = round(self::firstPositiveFloat($b['fob'] ?? null, $b['nilai_fob'] ?? null, $b['nilaiFob'] ?? null, $b['nilaiBarang'] ?? null, $b['nilai_barang'] ?? null, $b['cif'] ?? null), 2);
            $posTarif = preg_replace('/[^0-9]/', '', self::firstNonEmpty($b['posTarif'] ?? null, $b['hs_code'] ?? null, $b['kode_hs'] ?? null, $b['kodeHs'] ?? null, $b['hs'] ?? null));
            $uraian = self::firstNonEmpty($b['uraian'] ?? null, $b['uraian_barang'] ?? null, $b['nama_barang'] ?? null);

            $cleanTarifs = array_values(array_map(fn ($t) => [
                'kodeJenisPungutan' => (string) ($t['kodeJenisPungutan'] ?? 'BK'),
                'kodeJenisTarif' => (string) ($t['kodeJenisTarif'] ?? '1'),
                'kodeFasilitasTarif' => (string) ($t['kodeFasilitasTarif'] ?? '1'),
                'kodeSatuanBarang' => strtoupper(self::firstNonEmpty($t['kodeSatuanBarang'] ?? null, $b['kodeSatuanBarang'] ?? null, $b['kode_satuan'] ?? null, 'KGM')),
                'tarifFasilitas' => round((float) ($t['tarifFasilitas'] ?? 0), 2),
                'tarif' => round((float) ($t['tarif'] ?? 0), 4),
                'nilaiBayar' => round((float) ($t['nilaiBayar'] ?? 0), 2),
                'jumlahSatuan' => round((float) ($t['jumlahSatuan'] ?? $qty), 4),
                'seriBarang' => $seri,
            ], $b['barangTarif'] ?? []));

            $cleanDocs = [];
            $seenDocSeri = [];
            foreach (($b['barangDokumen'] ?? []) as $bd) {
                $rawSeri = is_array($bd) ? (int) ($bd['seriDokumen'] ?? 1) : (int) $bd;
                $mappedSeri = $dokumenSeriMap[$rawSeri] ?? $rawSeri;
                $seriIjin = is_array($bd) ? (int) ($bd['seriIjin'] ?? 0) : 0;
                if ($mappedSeri > 0 && !isset($seenDocSeri[$mappedSeri])) {
                    $seenDocSeri[$mappedSeri] = true;
                    $cleanDocs[] = [
                        'seriDokumen' => $mappedSeri,
                        'seriIjin' => $seriIjin,
                    ];
                }
            }

            $out[] = [
                'seriBarang' => $seri,
                'kodeDokumen' => '30',
                'kodeJenisEkspor' => self::firstNonEmpty($b['kodeJenisEkspor'] ?? null, $kodeJenisEkspor),
                'kodeBarang' => self::firstNonEmpty($b['kodeBarang'] ?? null, 'EXP-' . str_pad((string) $seri, 3, '0', STR_PAD_LEFT)),
                'posTarif' => $posTarif,
                'uraian' => $uraian,
                'merk' => $merk,
                'tipe' => $tipe,
                'ukuran' => self::firstNonEmpty($b['ukuran'] ?? null, '-'),
                'spesifikasiLain' => self::firstNonEmpty($b['spesifikasiLain'] ?? null, '-'),
                'kodeNegaraAsal' => strtoupper(self::firstNonEmpty($b['kodeNegaraAsal'] ?? null, $b['kode_negara_asal'] ?? null, $b['negaraAsal'] ?? null, 'ID')),
                'kodeDaerahAsal' => substr(self::firstNonEmpty($b['kodeDaerahAsal'] ?? null, '3171'), 0, 4),
                'kodeSatuanBarang' => strtoupper(self::firstNonEmpty($b['kodeSatuanBarang'] ?? null, $b['kode_satuan'] ?? null, $b['kodeSatuan'] ?? null, 'KGM')),
                'jumlahSatuan' => round($qty, 4),
                'jumlahKemasan' => round(self::firstPositiveFloat($b['jumlahKemasan'] ?? null, $b['jumlah_kemasan'] ?? null, 1), 2),
                'kodeJenisKemasan' => strtoupper(self::firstNonEmpty($b['kodeJenisKemasan'] ?? null, $b['kode_jenis_kemasan'] ?? null, 'PK')),
                'netto' => round((float) ($b['netto'] ?? 0), 4),
                'fob' => $fob,
                'hargaEkspor' => round(self::firstPositiveFloat($b['hargaEkspor'] ?? null, $fob), 4),
                'hargaPatokan' => round(self::firstPositiveFloat($b['hargaPatokan'] ?? null, $fob), 4),
                'hargaPerolehan' => round(self::firstPositiveFloat($b['hargaPerolehan'] ?? null, $fob * $kurs), 2),
                'hargaSatuan' => round(self::firstPositiveFloat($b['hargaSatuan'] ?? null, $b['harga_satuan'] ?? null, $fob / max(1, $qty)), 2),
                'ndpbm' => $kurs,
                'nilaiBarang' => $fob,
                'nilaiDanaSawit' => round((float) ($b['nilaiDanaSawit'] ?? 0), 2),
                'barangTarif' => $cleanTarifs,
                'barangDokumen' => $cleanDocs,
                'barangSpekKhusus' => array_values($b['barangSpekKhusus'] ?? []),
                'barangPemilik' => !empty($b['barangPemilik']) ? array_values($b['barangPemilik']) : [['seriEntitas' => 2]],
            ];
        }

        return $out;
    }

    protected static function normalizeBankDevisa(array $rows): array
    {
        $out = [];
        foreach (array_values($rows) as $idx => $b) {
            if (empty($b['kodeBank']) && empty($b['namaBank'])) {
                continue;
            }
            $out[] = [
                'seriBank' => (int) ($b['seriBank'] ?? ($idx + 1)),
                'kodeBank' => strtoupper(trim((string) ($b['kodeBank'] ?? ''))),
                'namaBank' => (string) ($b['namaBank'] ?? ''),
            ];
        }

        return $out;
    }

    protected static function normalizeKesiapanBarang(array $rows, array $entitas, array $kontainer, array $raw): array
    {
        $kb = $rows[0] ?? [];
        $e2 = collect($entitas)->firstWhere('kodeEntitas', '2') ?? [];
        $cnt20 = 0;
        $cnt40 = 0;
        foreach ($kontainer as $c) {
            if (($c['kodeUkuranKontainer'] ?? '') === '20') {
                $cnt20++;
            } else {
                $cnt40++;
            }
        }

        $tglPkb = self::normalizeDate($kb['tanggalPkb'] ?? ($raw['tanggalPeriksa'] ?? null));
        $waktu = (string) ($kb['waktuSiapPeriksa'] ?? '');
        if ($waktu === '' || !str_contains($waktu, 'T')) {
            $waktu = $tglPkb . 'T09:00:00.000Z';
        }

        return [
            [
                'kodeJenisBarang' => in_array((string) ($kb['kodeJenisBarang'] ?? '1'), ['1', '2'], true) ? (string) ($kb['kodeJenisBarang'] ?? '1') : '1',
                'kodeJenisGudang' => in_array((string) ($kb['kodeJenisGudang'] ?? '2'), ['1', '2', '3', '4'], true) ? (string) ($kb['kodeJenisGudang'] ?? '2') : '2',
                'namaPic' => (string) ($kb['namaPic'] ?? ($raw['namaTtd'] ?? '')),
                'alamat' => (string) ($kb['alamat'] ?? ($e2['alamatEntitas'] ?? '')),
                'nomorTelpPic' => (string) ($kb['nomorTelpPic'] ?? ''),
                'jumlahContainer20' => (int) ($kb['jumlahContainer20'] ?? $cnt20),
                'jumlahContainer40' => (int) ($kb['jumlahContainer40'] ?? $cnt40),
                'lokasiSiapPeriksa' => (string) ($kb['lokasiSiapPeriksa'] ?? ($kb['alamat'] ?? '')),
                'kodeCaraStuffing' => in_array((string) ($kb['kodeCaraStuffing'] ?? '4'), ['4', '7', '8'], true) ? (string) ($kb['kodeCaraStuffing'] ?? '4') : '4',
                'kodeJenisPartOf' => (string) ($kb['kodeJenisPartOf'] ?? '1'),
                'tanggalPkb' => $tglPkb,
                'waktuSiapPeriksa' => $waktu,
            ],
        ];
    }

    protected static function normalizeDate(?string $date): string
    {
        if (empty($date)) {
            return date('Y-m-d');
        }
        $ts = strtotime((string) $date);
        return $ts !== false ? date('Y-m-d', $ts) : date('Y-m-d');
    }
}

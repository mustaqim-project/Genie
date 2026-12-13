<?php

namespace App\Services\Ceisa;

use App\Models\HsCode;
use App\Models\HsRegulation;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class CeisaBtkiTariffSyncService
{
    protected CeisaClientService $client;

    /**
     * In-process cache for parsed official BTKI 2022 CSV rows keyed by realpath:mtime.
     *
     * @var array<string, array{total_parsed: int, rows: array<int, array{code: string, clean_code: string, description: string, btki: string}>}>
     */
    protected static array $parsedCsvCache = [];

    public function __construct(CeisaClientService $client)
    {
        $this->client = $client;
    }

    /**
     * Master Data Resmi BTKI 2022 (Buku Tarif Kepabeanan Indonesia - PMK No. 26/PMK.010/2022)
     * Mengkover pos-pos tarif impor/ekspor utama Indonesia beserta Bea Masuk, PPN 11%, PPh 2.5%,
     * Bea Keluar (BK), Satuan, Status Lartas, dan Dokumen Persyaratan Pabean.
     */
    public static function getBtkiMasterTariffRegistry(): array
    {
        return \App\Services\Ceisa\Data\BtkiMasterTariffRegistry::all();
    }

    /**
     * Jalankan sinkronisasi database HS Codes dari registry resmi BTKI 2022
     */
    public function syncFromBtkiRegistry(bool $force = false): array
    {
        $csvResult = $this->importOfficialBtkiCsv();
        $registry = self::getBtkiMasterTariffRegistry();
        $inserted = 0;
        $updated = 0;
        $regulationsCount = 0;

        $lookupCodes = [];
        $cleanCodes = [];
        foreach ($registry as $item) {
            $clean = str_replace(['.', ' ', '-'], '', $item['code']);
            $lookupCodes[] = $item['code'];
            $lookupCodes[] = $clean;
            $cleanCodes[] = $clean;
        }

        $existingHsByCode = [];
        foreach (HsCode::whereIn('code', array_values(array_unique($lookupCodes)))->get() as $existingHs) {
            $existingHsByCode[$existingHs->code] = $existingHs;
            $existingHsByCode[str_replace(['.', ' ', '-'], '', $existingHs->code)] = $existingHs;
        }

        $existingRegsByKey = [];
        foreach (HsRegulation::whereIn('hs_from', array_values(array_unique($cleanCodes)))->get() as $existingReg) {
            $regKey = $existingReg->hs_from . '|' . $existingReg->hs_to . '|' . $existingReg->required_doc;
            $existingRegsByKey[$regKey] = $existingReg;
        }

        DB::beginTransaction();
        try {
            foreach ($registry as $item) {
                $cleanCode = str_replace(['.', ' ', '-'], '', $item['code']);

                // Cari berdasarkan format titik maupun unpunctuated dari preload map
                $hsRecord = $existingHsByCode[$item['code']] ?? $existingHsByCode[$cleanCode] ?? null;

                $attributes = [
                    'description' => $item['description'],
                    'duty_bm' => $item['duty_bm'],
                    'duty_ppn' => $item['duty_ppn'] ?? 11.0,
                    'duty_pph' => $item['duty_pph'] ?? 2.5,
                    'duty_bk' => $item['duty_bk'] ?? 0.0,
                    'satuan' => $item['satuan'] ?? 'PCE',
                    'has_lartas' => (bool) $item['has_lartas'],
                    'lartas_desc' => $item['lartas_desc'] ?? null,
                    'btki' => $item['btki'] ?? ("BTKI 2022 Pos {$cleanCode}"),
                    'source' => $item['source'] ?? 'DJBC_BTKI_2022',
                    'valid_from' => $item['valid_from'] ?? '2022-04-01', // Efektif berlakunya BTKI 2022 PMK 26/2022 atau tanggal verifikasi INSW
                    'valid_to' => null,
                ];

                if (!$hsRecord) {
                    $attributes['code'] = $item['code'];
                    $hsRecord = HsCode::create($attributes);
                    $existingHsByCode[$item['code']] = $hsRecord;
                    $existingHsByCode[$cleanCode] = $hsRecord;
                    $inserted++;
                } else {
                    if ($force || empty($hsRecord->duty_bm) || $hsRecord->duty_bm == 0) {
                        $hsRecord->update($attributes);
                        $updated++;
                    }
                }

                // Sinkronisasi Tabel Regulasi Lartas (hs_regulations)
                $regValidFrom = $item['valid_from'] ?? '2022-04-01';
                if (!empty($item['regulations'])) {
                    foreach ($item['regulations'] as $reg) {
                        $regKey = $cleanCode . '|' . $cleanCode . '|' . $reg['required_doc'];
                        $regRecord = $existingRegsByKey[$regKey] ?? null;
                        if ($regRecord) {
                            $regRecord->update([
                                'doc_condition' => $reg['doc_condition'],
                                'source_regulation' => $reg['source_regulation'],
                                'verified' => $reg['verified'] ?? true,
                                'valid_from' => $regValidFrom,
                            ]);
                        } else {
                            $existingRegsByKey[$regKey] = HsRegulation::create([
                                'hs_from' => $cleanCode,
                                'hs_to' => $cleanCode,
                                'required_doc' => $reg['required_doc'],
                                'doc_condition' => $reg['doc_condition'],
                                'source_regulation' => $reg['source_regulation'],
                                'verified' => $reg['verified'] ?? true,
                                'valid_from' => $regValidFrom,
                            ]);
                        }
                        $regulationsCount++;
                    }
                }
            }

            DB::commit();

            return [
                'success' => true,
                'total_registry' => count($registry),
                'official_csv_parsed' => $csvResult['total_parsed'] ?? 0,
                'official_csv_inserted' => $csvResult['inserted'] ?? 0,
                'inserted' => $inserted + ($csvResult['inserted'] ?? 0),
                'updated' => $updated,
                'regulations_synced' => $regulationsCount,
                'total_in_db' => HsCode::count(),
            ];
        } catch (\Throwable $e) {
            DB::rollBack();
            Log::error("Gagal sinkronisasi BTKI 2022: {$e->getMessage()}");
            return [
                'success' => false,
                'error' => $e->getMessage(),
            ];
        }
    }

    /**
     * Impor dataset resmi seluruh Pos Tarif 8-digit BTKI 2022 Bea Cukai dari CSV.
     * Hanya menyisipkan kode HS yang belum ada agar tarif BM & Lartas terkurasi tidak tertimpa.
     */
    public function importOfficialBtkiCsv(?string $csvPath = null): array
    {
        $path = $csvPath ?: database_path('data/btki_2022_official.csv');
        if (!is_file($path) || !is_readable($path)) {
            return [
                'success' => false,
                'total_parsed' => 0,
                'inserted' => 0,
                'skipped' => 0,
                'error' => "File CSV BTKI 2022 resmi tidak ditemukan di {$path}",
            ];
        }

        $parsedCsv = self::loadParsedOfficialCsv($path);
        if ($parsedCsv === null) {
            return [
                'success' => false,
                'total_parsed' => 0,
                'inserted' => 0,
                'skipped' => 0,
                'error' => "Gagal membuka file CSV BTKI 2022 resmi.",
            ];
        }

        // Preload kode eksisting hanya jika tabel sudah berisi baris
        $existingMap = [];
        if (HsCode::count() > 0) {
            foreach (HsCode::pluck('code') as $existingCode) {
                $existingMap[$existingCode] = true;
                $existingMap[str_replace(['.', ' ', '-'], '', $existingCode)] = true;
            }
        }

        $nowStr = Carbon::now()->format('Y-m-d H:i:s');
        $totalParsed = $parsedCsv['total_parsed'];
        $inserted = 0;
        $skipped = 0;
        $rowsToInsert = [];

        foreach ($parsedCsv['rows'] as $row) {
            $code = $row['code'];
            $cleanCode = $row['clean_code'];

            if (isset($existingMap[$code]) || isset($existingMap[$cleanCode])) {
                $skipped++;
                continue;
            }

            $existingMap[$code] = true;
            $existingMap[$cleanCode] = true;

            $rowsToInsert[] = [
                'id' => (string) Str::uuid(),
                'code' => $code,
                'description' => $row['description'],
                'duty_bm' => null,
                'duty_ppn' => 11.00,
                'duty_pph' => 2.50,
                'duty_bk' => 0.00,
                'satuan' => 'PCE',
                'has_lartas' => false,
                'lartas_desc' => null,
                'source' => 'DJBC_BTKI_2022_OFFICIAL',
                'btki' => $row['btki'],
                'valid_from' => '2022-04-01',
                'valid_to' => null,
                'created_at' => $nowStr,
                'updated_at' => $nowStr,
            ];
        }

        if (!empty($rowsToInsert)) {
            $connection = DB::connection();
            if ($connection->getDriverName() === 'sqlite') {
                $pdo = $connection->getPdo();
                $startedTx = $connection->transactionLevel() === 0;
                if ($startedTx) {
                    $pdo->beginTransaction();
                }
                try {
                    $stmt = $pdo->prepare(
                        'INSERT OR IGNORE INTO hs_codes (id, code, description, duty_bm, duty_ppn, duty_pph, duty_bk, satuan, has_lartas, lartas_desc, source, btki, valid_from, valid_to, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
                    );
                    foreach ($rowsToInsert as $item) {
                        $stmt->execute([
                            $item['id'],
                            $item['code'],
                            $item['description'],
                            null,
                            $item['duty_ppn'],
                            $item['duty_pph'],
                            $item['duty_bk'],
                            $item['satuan'],
                            0,
                            null,
                            $item['source'],
                            $item['btki'],
                            $item['valid_from'],
                            null,
                            $item['created_at'],
                            $item['updated_at'],
                        ]);
                        $inserted += $stmt->rowCount();
                    }
                    if ($startedTx && $pdo->inTransaction()) {
                        $pdo->commit();
                    }
                } catch (\Throwable $e) {
                    if ($startedTx && $pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    throw $e;
                }
            } else {
                foreach (array_chunk($rowsToInsert, 500) as $batch) {
                    $inserted += DB::table('hs_codes')->insertOrIgnore($batch);
                }
            }
        }

        return [
            'success' => true,
            'total_parsed' => $totalParsed,
            'inserted' => $inserted,
            'skipped' => $skipped,
        ];
    }

    /**
     * Parse official BTKI 2022 CSV once per process and cache rows in static memory.
     *
     * @return array{total_parsed: int, rows: array<int, array{code: string, clean_code: string, description: string, btki: string}>}|null
     */
    protected static function loadParsedOfficialCsv(string $path): ?array
    {
        $realPath = realpath($path) ?: $path;
        $mtime = @filemtime($path) ?: 0;
        $cacheKey = $realPath . ':' . $mtime;

        if (isset(self::$parsedCsvCache[$cacheKey])) {
            return self::$parsedCsvCache[$cacheKey];
        }

        $handle = fopen($path, 'r');
        if ($handle === false) {
            return null;
        }

        $currentHeading = '';
        $totalParsed = 0;
        $rows = [];

        while (($row = fgetcsv($handle)) !== false) {
            $no = trim((string) ($row[1] ?? ''));
            $code = trim((string) ($row[2] ?? ''));
            $uraianIdRaw = trim((string) ($row[3] ?? ''));
            $uraianEnRaw = trim((string) ($row[5] ?? ''));

            // Catat konteks Pos 4-digit dwibahasa ID + EN (misal: 01.01 - Kuda... (Live horses...))
            if ($no === '' && preg_match('/^\d{2}\.\d{2}$/', $code) && ($uraianIdRaw !== '' || $uraianEnRaw !== '')) {
                $cleanHeadingId = trim((preg_replace('/\s+/', ' ', $uraianIdRaw) ?? $uraianIdRaw));
                $cleanHeadingEn = trim((preg_replace('/\s+/', ' ', $uraianEnRaw) ?? $uraianEnRaw));
                $headingLabel = $cleanHeadingId !== '' ? $cleanHeadingId : $cleanHeadingEn;
                if ($cleanHeadingId !== '' && $cleanHeadingEn !== '' && strcasecmp($cleanHeadingId, $cleanHeadingEn) !== 0) {
                    $headingLabel .= " ({$cleanHeadingEn})";
                }
                $currentHeading = "{$code} - {$headingLabel}";
                continue;
            }

            if (!is_numeric($no) || !preg_match('/^\d{4}\.\d{2}\.\d{2}$/', $code)) {
                continue;
            }

            $totalParsed++;
            $cleanCode = str_replace('.', '', $code);

            $uraianId = trim(preg_replace('/\s+/', ' ', ltrim($uraianIdRaw, "- \t\n\r\0\x0B")) ?? '');
            if ($uraianId === '') {
                $uraianId = trim(preg_replace('/\s+/', ' ', $uraianIdRaw) ?? $uraianIdRaw);
            }
            $uraianEn = trim(preg_replace('/\s+/', ' ', ltrim($uraianEnRaw, "- \t\n\r\0\x0B")) ?? '');

            $description = $uraianId !== '' ? $uraianId : ($uraianEn !== '' ? $uraianEn : "Pos Tarif {$code}");
            if ($uraianId !== '' && $uraianEn !== '' && strcasecmp($uraianId, $uraianEn) !== 0) {
                $description .= " ({$uraianEn})";
            }

            $btkiContext = "BTKI 2022 Pos {$cleanCode}";
            if ($currentHeading !== '') {
                $btkiContext .= " | {$currentHeading}";
            }

            $rows[] = [
                'code' => $code,
                'clean_code' => $cleanCode,
                'description' => $description,
                'btki' => $btkiContext,
            ];
        }

        fclose($handle);

        return self::$parsedCsvCache[$cacheKey] = [
            'total_parsed' => $totalParsed,
            'rows' => $rows,
        ];
    }

    /**
     * Format 8-digit clean HS code menjadi XXXX.XX.XX (BTKI standard).
     */
    public static function formatHsCode(string $rawCode): string
    {
        $clean = preg_replace('/[^0-9]/', '', trim($rawCode));
        if (strlen($clean) === 8) {
            return substr($clean, 0, 4) . '.' . substr($clean, 4, 2) . '.' . substr($clean, 6, 2);
        }

        return trim($rawCode) !== '' ? trim($rawCode) : $clean;
    }

    /**
     * Normalisasi struktur JSON respons CEISA 4.0 Open API (/tarif-hs)
     * mendukung format resmi `posTarif` array (kodeJenisPungutan/tarif), flat (bm, ppn, pph),
     * maupun nested (bm.persen, pajak.ppn.persen, pajak.pphImpor.denganApi).
     *
     * @param  array<string, mixed>  $raw
     * @return array<string, mixed>|null
     */
    public static function normalizeCeisaTarifPayload(array $raw, string $requestedCode): ?array
    {
        $cleanReq = preg_replace('/[^0-9]/', '', trim($requestedCode));
        if ($cleanReq === '') {
            return null;
        }

        $d = $raw;
        for ($depth = 0; $depth < 3; $depth++) {
            if (isset($d['posTarif']) && is_array($d['posTarif']) && array_is_list($d['posTarif'])) {
                break;
            }
            if (isset($d['data']) && is_array($d['data'])) {
                $d = $d['data'];
            } elseif (isset($d['item']) && is_array($d['item'])) {
                $d = $d['item'];
            } else {
                break;
            }
        }

        // Format Resmi CEISA 4.0 Open API v2 (/tarif-hs?kodeHs=...&tanggal=YYYY-MM-DD):
        // { "status": "OK", "message": "...", "posTarif": [ { kodeHs, kodeFasilitas, kodeSatuan, kodeJenisTarif, kodeJenisPungutan, tarif }, ... ], "hargaEkspor": ... }
        $posTarifRows = null;
        if (isset($d['posTarif']) && is_array($d['posTarif']) && array_is_list($d['posTarif'])) {
            $posTarifRows = $d['posTarif'];
        } elseif (array_is_list($d) && !empty($d) && is_array($d[0] ?? null) && isset($d[0]['kodeJenisPungutan'])) {
            $posTarifRows = $d;
        }

        if ($posTarifRows !== null) {
            if (empty($posTarifRows)) {
                return null;
            }

            $hasExplicitRowHs = false;
            $matchedRows = array_values(array_filter($posTarifRows, static function ($row) use ($cleanReq, &$hasExplicitRowHs) {
                if (!is_array($row)) {
                    return false;
                }
                $rowHs = preg_replace('/[^0-9]/', '', (string) ($row['kodeHs'] ?? $row['posTarif'] ?? ''));
                if ($rowHs !== '') {
                    $hasExplicitRowHs = true;
                }
                return $rowHs === '' || $rowHs === $cleanReq || str_starts_with($rowHs, $cleanReq);
            }));
            if ($hasExplicitRowHs && empty($matchedRows)) {
                return null;
            }
            $rows = !empty($matchedRows) ? $matchedRows : array_values(array_filter($posTarifRows, 'is_array'));

            $bmVal = null;
            $bmMfnVal = null;
            $ppnVal = null;
            $pphCandidates = [];
            $bkVal = null;
            $satuan = '';
            $respCode = $cleanReq;

            foreach ($rows as $row) {
                $pungutan = strtoupper(trim((string) ($row['kodeJenisPungutan'] ?? '')));
                $fasilitas = strtoupper(trim((string) ($row['kodeFasilitas'] ?? '')));
                $tarif = $row['tarif'] ?? null;
                if ($satuan === '' && !empty($row['kodeSatuan'])) {
                    $satuan = strtoupper(trim((string) $row['kodeSatuan']));
                }
                $rowHs = preg_replace('/[^0-9]/', '', (string) ($row['kodeHs'] ?? ''));
                if ($rowHs !== '') {
                    $respCode = substr($rowHs, 0, 8);
                }

                if (!is_numeric($tarif)) {
                    continue;
                }
                $tarifFloat = (float) $tarif;

                if ($pungutan === 'BM') {
                    if ($bmVal === null) {
                        $bmVal = $tarifFloat;
                    }
                    if ($fasilitas === '' || $fasilitas === '00' || $fasilitas === 'MFN') {
                        $bmMfnVal = $tarifFloat;
                    }
                } elseif ($pungutan === 'PPN') {
                    if ($ppnVal === null) {
                        $ppnVal = $tarifFloat;
                    }
                } elseif (in_array($pungutan, ['PPH', 'PPH22', 'PPH_IMPOR'], true)) {
                    $pphCandidates[] = ['fasilitas' => $fasilitas, 'tarif' => $tarifFloat];
                } elseif ($pungutan === 'BK') {
                    if ($bkVal === null) {
                        $bkVal = $tarifFloat;
                    }
                }
            }

            $finalBm = $bmMfnVal ?? $bmVal;
            $finalPph = null;
            if (!empty($pphCandidates)) {
                foreach ($pphCandidates as $cand) {
                    if ($cand['fasilitas'] === '' || $cand['fasilitas'] === 'API' || $cand['fasilitas'] === '00') {
                        $finalPph = $cand['tarif'];
                        break;
                    }
                }
                if ($finalPph === null) {
                    $nonZero = array_values(array_filter($pphCandidates, static fn ($c) => $c['tarif'] > 0));
                    $finalPph = !empty($nonZero)
                        ? min(array_column($nonZero, 'tarif'))
                        : $pphCandidates[0]['tarif'];
                }
            }

            if ($finalBm === null && $ppnVal === null && $finalPph === null) {
                return null;
            }

            return [
                'code' => self::formatHsCode($respCode),
                'clean_code' => $respCode,
                'description' => null,
                'duty_bm' => $finalBm,
                'duty_ppn' => $ppnVal ?? 11.0,
                'duty_pph' => $finalPph ?? 2.5,
                'duty_bk' => $bkVal ?? 0.0,
                'satuan' => $satuan !== '' ? $satuan : 'PCE',
                'has_lartas' => null,
                'lartas_desc' => null,
            ];
        }

        if (array_is_list($d)) {
            $matched = null;
            foreach ($d as $item) {
                if (!is_array($item)) {
                    continue;
                }
                $itemCode = preg_replace('/[^0-9]/', '', (string) ($item['posTarif'] ?? $item['hsCode'] ?? $item['kodeHs'] ?? $item['kode_hs'] ?? ''));
                if ($itemCode === $cleanReq) {
                    $matched = $item;
                    break;
                }
            }
            $d = $matched ?? (isset($d[0]) && is_array($d[0]) ? $d[0] : []);
        }

        if (empty($d) || !is_array($d)) {
            return null;
        }

        $respCodeRaw = (string) ($d['posTarif'] ?? $d['hsCode'] ?? $d['kodeHs'] ?? $d['kode_hs'] ?? '');
        $respClean = preg_replace('/[^0-9]/', '', $respCodeRaw);
        if ($respClean !== '' && !str_starts_with($respClean, $cleanReq) && !str_starts_with($cleanReq, $respClean)) {
            return null;
        }

        $bmRaw = is_array($d['bm'] ?? null)
            ? ($d['bm']['persen'] ?? $d['bm']['tarif'] ?? $d['bm']['nilai'] ?? null)
            : ($d['bm'] ?? $d['tarifBm'] ?? $d['tarif_bm'] ?? $d['duty_bm'] ?? null);

        $pajak = is_array($d['pajak'] ?? null) ? $d['pajak'] : [];
        $ppnRaw = is_array($pajak['ppn'] ?? null)
            ? ($pajak['ppn']['persen'] ?? $pajak['ppn']['tarif'] ?? null)
            : ($pajak['ppn'] ?? (is_array($d['ppn'] ?? null) ? ($d['ppn']['persen'] ?? null) : ($d['ppn'] ?? $d['tarifPpn'] ?? $d['tarif_ppn'] ?? $d['duty_ppn'] ?? null)));

        $pphNode = $pajak['pphImpor'] ?? $pajak['pph'] ?? ($d['pph'] ?? null);
        if (is_array($pphNode)) {
            $pphRaw = $pphNode['denganApi'] ?? $pphNode['api'] ?? $pphNode['persen'] ?? $pphNode['tarif'] ?? null;
        } else {
            $pphRaw = $pphNode ?? $d['pphApi'] ?? $d['pph_api'] ?? $d['tarifPph'] ?? $d['tarif_pph'] ?? $d['duty_pph'] ?? null;
        }

        $bkRaw = is_array($d['bk'] ?? null)
            ? ($d['bk']['persen'] ?? $d['bk']['tarif'] ?? 0.0)
            : ($d['bk'] ?? $d['tarifBk'] ?? $d['tarif_bk'] ?? $d['duty_bk'] ?? 0.0);

        if (!is_numeric($bmRaw) && !is_numeric($ppnRaw) && !is_numeric($pphRaw)) {
            return null;
        }

        $lartasRaw = $d['lartas'] ?? null;
        $hasLartas = null;
        $lartasDesc = null;
        if (is_array($lartasRaw) && !empty($lartasRaw)) {
            $flagRaw = $lartasRaw['flagLartas'] ?? $lartasRaw['hasLartas'] ?? null;
            if ($flagRaw !== null) {
                $hasLartas = is_bool($flagRaw)
                    ? $flagRaw
                    : !preg_match('/^(?:TIDAK|NON|BEBAS(?:\s+LARTAS)?|NON[- ]?LARTAS|NO|FALSE|0|T|N|-)$/i', trim((string) $flagRaw));
            } elseif (!empty($lartasRaw['keterangan']) || !empty($lartasRaw['deskripsi'])) {
                $ket = trim((string) ($lartasRaw['keterangan'] ?? $lartasRaw['deskripsi'] ?? ''));
                $hasLartas = !preg_match('/^(?:TIDAK|NON|BEBAS(?:\s+LARTAS)?|NON[- ]?LARTAS|NO|FALSE|0|T|N|-)$/i', $ket);
            }
            if ($hasLartas !== null) {
                $lartasDesc = (string) ($lartasRaw['keterangan'] ?? $lartasRaw['deskripsi'] ?? ($hasLartas ? 'Wajib Lartas CEISA 4.0' : 'Bebas Lartas (Non-Lartas)'));
            }
        } elseif (!is_array($lartasRaw) && $lartasRaw !== null && trim((string) $lartasRaw) !== '') {
            $lartasStr = trim((string) $lartasRaw);
            $hasLartas = !preg_match('/^(?:TIDAK|NON|BEBAS(?:\s+LARTAS)?|NON[- ]?LARTAS|NO|FALSE|0|T|N|-)$/i', $lartasStr);
            $lartasDesc = $hasLartas ? $lartasStr : 'Bebas Lartas (Non-Lartas)';
        }

        $uraian = trim((string) ($d['uraian'] ?? $d['uraianBarang'] ?? $d['uraian_barang'] ?? $d['uraian Barang'] ?? $d['description'] ?? ''));
        $satuan = strtoupper(trim((string) ($d['satuan'] ?? $d['kodeSatuan'] ?? 'PCE'))) ?: 'PCE';

        return [
            'code' => self::formatHsCode($respClean !== '' ? $respClean : $cleanReq),
            'clean_code' => $respClean !== '' ? substr($respClean, 0, 8) : $cleanReq,
            'description' => $uraian !== '' ? $uraian : null,
            'duty_bm' => is_numeric($bmRaw) ? (float) $bmRaw : null,
            'duty_ppn' => is_numeric($ppnRaw) ? (float) $ppnRaw : 11.0,
            'duty_pph' => is_numeric($pphRaw) ? (float) $pphRaw : 2.5,
            'duty_bk' => is_numeric($bkRaw) ? (float) $bkRaw : 0.0,
            'satuan' => $satuan,
            'has_lartas' => $hasLartas,
            'lartas_desc' => $lartasDesc,
        ];
    }

    /**
     * Sinkronisasi Pos Tarif Spesifik langsung dari Live Gateway CEISA 4.0 Open API
     */
    public function syncFromCeisaApi(string $posTarif, ?string $tanggal = null): ?HsCode
    {
        return $this->syncFromCeisaApiDetailed($posTarif, $tanggal)['record'];
    }

    /**
     * Sinkronisasi Pos Tarif Spesifik dengan detail status/error untuk diagnostik massal.
     * Menggunakan spesifikasi resmi CEISA 4.0 Open API: GET /tarif-hs?kodeHs={8-digit}&tanggal={YYYY-MM-DD}.
     *
     * @return array{record: ?HsCode, status_code: ?int, error: ?string, config_error: bool}
     */
    protected function syncFromCeisaApiDetailed(string $posTarif, ?string $tanggal = null): array
    {
        $cleanCode = preg_replace('/[^0-9]/', '', trim($posTarif));
        if ($cleanCode === '' || $this->client->isMockMode()) {
            return ['record' => null, 'status_code' => null, 'error' => 'Mode Mock/Sandbox aktif atau kode HS tidak valid.', 'config_error' => true];
        }

        try {
            $date = $tanggal ?: now()->format('Y-m-d');
            $apiRes = $this->client->send('GET', "/tarif-hs?kodeHs={$cleanCode}&tanggal={$date}");

            $payloadCandidate = $apiRes['data'] ?? $apiRes;
            if (!empty($apiRes['success']) && is_array($payloadCandidate)) {
                $normalized = self::normalizeCeisaTarifPayload($apiRes, $cleanCode);
                if (!$normalized) {
                    return ['record' => null, 'status_code' => $apiRes['status_code'] ?? 200, 'error' => 'Format respons CEISA tidak memuat tarif BM/PPN/PPh yang valid.', 'config_error' => false];
                }

                $formattedCode = self::formatHsCode($cleanCode);
                $existing = HsCode::where('code', $posTarif)
                    ->orWhere('code', $formattedCode)
                    ->orWhere('code', $cleanCode)
                    ->orWhereRaw("REPLACE(REPLACE(REPLACE(code, '.', ''), ' ', ''), '-', '') = ?", [$cleanCode])
                    ->first();

                $attrs = [
                    'description' => $normalized['description'] ?? ($existing?->description ?: "Barang Impor/Ekspor Pos Tarif {$cleanCode}"),
                    'duty_bm' => $normalized['duty_bm'] ?? ($existing?->duty_bm ?? 0.0),
                    'duty_ppn' => $normalized['duty_ppn'],
                    'duty_pph' => $normalized['duty_pph'],
                    'duty_bk' => $normalized['duty_bk'],
                    'satuan' => $normalized['satuan'] ?? ($existing?->satuan ?: 'PCE'),
                    'has_lartas' => $normalized['has_lartas'] !== null ? $normalized['has_lartas'] : ($existing?->has_lartas ?? false),
                    'lartas_desc' => $normalized['has_lartas'] !== null ? $normalized['lartas_desc'] : $existing?->lartas_desc,
                    'btki' => $existing?->btki ?: "CEISA 4.0 Open API Live Pos {$cleanCode}",
                    'source' => 'CEISA_OPENAPI',
                    'valid_from' => now()->toDateString(),
                ];

                if ($existing) {
                    $existing->update($attrs);
                    return ['record' => $existing->fresh(), 'status_code' => $apiRes['status_code'] ?? 200, 'error' => null, 'config_error' => false];
                }

                return ['record' => HsCode::create(array_merge($attrs, ['code' => $formattedCode])), 'status_code' => $apiRes['status_code'] ?? 200, 'error' => null, 'config_error' => false];
            }

            return [
                'record' => null,
                'status_code' => $apiRes['status_code'] ?? null,
                'error' => $apiRes['message'] ?? ($apiRes['data']['error'] ?? 'Respons CEISA gagal atau kosong.'),
                'config_error' => !empty($apiRes['config_error']),
            ];
        } catch (\Throwable $e) {
            Log::warning("Gagal fetch tarif HS dari CEISA Open API ({$posTarif}): {$e->getMessage()}");
            return ['record' => null, 'status_code' => null, 'error' => $e->getMessage(), 'config_error' => false];
        }
    }

    /**
     * Tarik massal tarif BM, PPN, dan PPh live dari CEISA 4.0 Open API untuk HS code aktif/belum bertarif,
     * atau verifikasi ulang semua HS code termasuk yang berasal dari kurasi BTKI 2022 lama.
     *
     * @param  array<int, string>  $hsCodesFilter
     * @return array<string, mixed>
     */
    public function syncPendingFromCeisaApi(int $limit = 100, array $hsCodesFilter = [], bool $reverifyAll = false, ?callable $onProgress = null): array
    {
        if ($this->client->isMockMode()) {
            return [
                'success' => false,
                'synced' => 0,
                'failed' => 0,
                'total_targets' => 0,
                'message' => 'Gateway CEISA 4.0 masih dalam Mode Sandbox/Mock. Aktifkan mode Production dengan kredensial DJBC resmi di Pengaturan untuk menarik tarif BM, PPN, dan PPh live.',
            ];
        }

        $targets = collect($hsCodesFilter)
            ->map(fn ($c) => preg_replace('/[^0-9]/', '', (string) $c))
            ->filter(fn ($c) => strlen($c) >= 8)
            ->unique()
            ->values();

        if ($targets->isEmpty()) {
            $usedInShipments = \App\Models\ShipmentItem::query()
                ->whereNotNull('kode_hs')
                ->pluck('kode_hs')
                ->merge(\App\Models\ImportItem::query()->whereNotNull('hs_code')->pluck('hs_code'))
                ->merge(HsCode::query()->whereIn('id', \App\Models\ClientHsCode::query()->whereNotNull('hs_code_id')->pluck('hs_code_id'))->pluck('code'))
                ->map(fn ($c) => preg_replace('/[^0-9]/', '', (string) $c))
                ->filter(fn ($c) => strlen($c) >= 8)
                ->unique();

            if (!$reverifyAll && $usedInShipments->isNotEmpty()) {
                $alreadySyncedSet = HsCode::query()
                    ->whereIn('source', ['CEISA_OPENAPI', 'INSW_INTR_VERIFIED'])
                    ->whereNotNull('duty_bm')
                    ->pluck('code')
                    ->map(fn ($c) => preg_replace('/[^0-9]/', '', (string) $c))
                    ->flip();
                $usedInShipments = $usedInShipments->reject(fn ($c) => $alreadySyncedSet->has($c));
            }

            $query = HsCode::query();
            if ($reverifyAll) {
                $query->whereIn('source', ['DJBC_BTKI_2022', 'DJBC_BTKI_2022_OFFICIAL', 'CEISA_OPENAPI'])
                    ->orderBy('updated_at');
            } else {
                $query->where(function ($q) {
                    $q->whereIn('source', ['DJBC_BTKI_2022', 'DJBC_BTKI_2022_OFFICIAL'])
                        ->orWhereNull('duty_bm');
                })->orderBy('code');
            }

            $missingTariffCodes = $query
                ->limit(max(1, $limit))
                ->pluck('code')
                ->map(fn ($c) => preg_replace('/[^0-9]/', '', (string) $c))
                ->filter(fn ($c) => strlen($c) >= 8);

            $targets = $usedInShipments->merge($missingTariffCodes)->unique()->take(max(1, $limit))->values();
        }

        $synced = 0;
        $failed = 0;
        $lastError = null;
        $lastStatus = null;
        $abortedEarly = false;
        $totalTargets = $targets->count();

        foreach ($targets as $idx => $cleanHs) {
            $res = $this->syncFromCeisaApiDetailed($cleanHs);
            if ($res['record']) {
                $synced++;
            } else {
                $failed++;
                $lastError = $res['error'];
                $lastStatus = $res['status_code'];
                if ($res['config_error'] || in_array($lastStatus, [401, 403, 503], true)) {
                    $abortedEarly = true;
                    if ($onProgress !== null) {
                        $onProgress($idx + 1, $totalTargets, $cleanHs, $synced, $failed, $res);
                    }
                    break;
                }
            }

            if ($onProgress !== null) {
                $onProgress($idx + 1, $totalTargets, $cleanHs, $synced, $failed, $res);
            }
        }

        $msg = "Sinkronisasi CEISA Open API selesai: {$synced} HS Code berhasil diperbarui tarif BM/PPN/PPh, {$failed} gagal.";
        if ($synced === 0 && $lastError) {
            $statusLabel = $lastStatus ? "HTTP {$lastStatus}" : 'Gateway Error';
            $msg = ($abortedEarly ? 'Sinkronisasi dihentikan lebih awal' : $msg) . " ({$statusLabel}: {$lastError})";
        }

        return [
            'success' => $synced > 0,
            'synced' => $synced,
            'failed' => $failed,
            'total_targets' => $targets->count(),
            'last_status_code' => $lastStatus,
            'last_error' => $lastError,
            'message' => $msg,
        ];
    }

    /**
     * Impor / pembaruan massal tarif HS Code (BM, PPN, PPh, BK, Satuan, Lartas) dari file Excel/CSV
     * (misalnya rekap BTKI atau hasil pengecekan INSW INTR / CEISA).
     *
     * @return array<string, mixed>
     */
    public function importTariffSpreadsheet(string $filePath): array
    {
        if (!is_file($filePath) || !is_readable($filePath)) {
            return [
                'success' => false,
                'error' => 'File Excel/CSV tidak ditemukan atau tidak dapat dibaca.',
            ];
        }

        $reader = \PhpOffice\PhpSpreadsheet\IOFactory::createReaderForFile($filePath);
        $reader->setReadDataOnly(true);
        $spreadsheet = $reader->load($filePath);
        $sheet = $spreadsheet->getActiveSheet();
        $rows = $sheet->toArray(null, true, false, false);

        if (empty($rows)) {
            return [
                'success' => false,
                'error' => 'File spreadsheet kosong.',
            ];
        }

        // Cari baris header dalam 15 baris pertama
        $headerIdx = null;
        $colMap = [];
        foreach (array_slice($rows, 0, 15, true) as $idx => $row) {
            $normalized = [];
            foreach ($row as $colIdx => $val) {
                $h = strtolower(trim(preg_replace('/\s+/', ' ', (string) $val) ?? ''));
                $normalized[$colIdx] = $h;
            }

            $foundCodeCol = null;
            foreach ($normalized as $colIdx => $h) {
                if ($h !== '' && (str_contains($h, 'pos tarif') || str_contains($h, 'hs code') || str_contains($h, 'kode hs') || $h === 'hs' || $h === 'hscode')) {
                    $foundCodeCol = $colIdx;
                    break;
                }
            }

            if ($foundCodeCol !== null) {
                $headerIdx = $idx;
                $colMap['code'] = $foundCodeCol;
                foreach ($normalized as $colIdx => $h) {
                    if ($colIdx === $foundCodeCol || $h === '') {
                        continue;
                    }
                    if (!isset($colMap['desc_id']) && (str_contains($h, 'uraian') || str_contains($h, 'deskripsi'))) {
                        $colMap['desc_id'] = $colIdx;
                    } elseif (!isset($colMap['desc_en']) && str_contains($h, 'description')) {
                        $colMap['desc_en'] = $colIdx;
                    } elseif (!isset($colMap['bm']) && (preg_match('/^(?:bm|bea\s*masuk|tarif\s*bm|mfn)\b/', $h) || str_contains($h, 'bea masuk'))) {
                        $colMap['bm'] = $colIdx;
                    } elseif (!isset($colMap['ppn']) && preg_match('/\bppn\b/', $h)) {
                        $colMap['ppn'] = $colIdx;
                    } elseif (!isset($colMap['pph']) && preg_match('/\bpph\b/', $h)) {
                        $colMap['pph'] = $colIdx;
                    } elseif (!isset($colMap['bk']) && (preg_match('/^(?:bk|bea\s*keluar)\b/', $h) || str_contains($h, 'bea keluar'))) {
                        $colMap['bk'] = $colIdx;
                    } elseif (!isset($colMap['satuan']) && (str_contains($h, 'satuan') || $h === 'unit')) {
                        $colMap['satuan'] = $colIdx;
                    } elseif (!isset($colMap['lartas']) && str_contains($h, 'lartas')) {
                        $colMap['lartas'] = $colIdx;
                    }
                }
                break;
            }
        }

        if ($headerIdx === null || !isset($colMap['code'])) {
            return [
                'success' => false,
                'error' => 'Header kolom Pos Tarif / HS Code tidak ditemukan pada file Excel/CSV.',
            ];
        }

        $hasTariffColumns = isset($colMap['bm']) || isset($colMap['ppn']) || isset($colMap['pph']);
        $parsePercent = static function (mixed $raw): ?float {
            if ($raw === null || $raw === '') {
                return null;
            }
            if (is_numeric($raw)) {
                return round((float) $raw, 2);
            }
            $s = str_replace(['%', ' '], '', trim((string) $raw));
            $s = str_replace(',', '.', $s);
            return is_numeric($s) ? round((float) $s, 2) : null;
        };

        $existingByClean = [];
        foreach (HsCode::all() as $rec) {
            $clean = preg_replace('/[^0-9]/', '', (string) $rec->code);
            if ($clean !== '') {
                $existingByClean[$clean] = $rec;
            }
        }

        $inserted = 0;
        $updated = 0;
        $tariffsUpdated = 0;
        $currentHeading = '';

        DB::beginTransaction();
        try {
            $dataRows = array_slice($rows, $headerIdx + 1);
            foreach ($dataRows as $row) {
                $rawCode = trim((string) ($row[$colMap['code']] ?? ''));
                $descId = trim(preg_replace('/\s+/', ' ', ltrim((string) ($row[$colMap['desc_id'] ?? -1] ?? ''), "- \t\n\r\0\x0B")) ?? '');
                $descEn = trim(preg_replace('/\s+/', ' ', ltrim((string) ($row[$colMap['desc_en'] ?? -1] ?? ''), "- \t\n\r\0\x0B")) ?? '');

                if (preg_match('/^\d{2}\.\d{2}$/', $rawCode) && $descId !== '') {
                    $currentHeading = "{$rawCode} - {$descId}";
                    continue;
                }

                $cleanCode = preg_replace('/[^0-9]/', '', $rawCode);
                if (strlen($cleanCode) < 8) {
                    continue;
                }

                $formattedCode = self::formatHsCode($cleanCode);
                $description = $descId !== '' ? $descId : ($descEn !== '' ? $descEn : "Pos Tarif {$formattedCode}");
                if ($descId !== '' && $descEn !== '' && strcasecmp($descId, $descEn) !== 0) {
                    $description .= " ({$descEn})";
                }

                $bm = isset($colMap['bm']) ? $parsePercent($row[$colMap['bm']] ?? null) : null;
                $ppn = isset($colMap['ppn']) ? $parsePercent($row[$colMap['ppn']] ?? null) : null;
                $pph = isset($colMap['pph']) ? $parsePercent($row[$colMap['pph']] ?? null) : null;
                $bk = isset($colMap['bk']) ? $parsePercent($row[$colMap['bk']] ?? null) : null;
                $satuan = isset($colMap['satuan']) ? strtoupper(trim((string) ($row[$colMap['satuan']] ?? ''))) : '';
                $lartasVal = isset($colMap['lartas']) ? trim((string) ($row[$colMap['lartas']] ?? '')) : '';

                $rowHasTariff = ($bm !== null || $ppn !== null || $pph !== null);
                $existing = $existingByClean[$cleanCode] ?? null;

                if ($existing) {
                    $updates = [];
                    if ($description !== '' && ($existing->description === '' || str_starts_with((string) $existing->description, 'Pos Tarif '))) {
                        $updates['description'] = $description;
                    }
                    if ($bm !== null) {
                        $updates['duty_bm'] = $bm;
                    }
                    if ($ppn !== null) {
                        $updates['duty_ppn'] = $ppn;
                    }
                    if ($pph !== null) {
                        $updates['duty_pph'] = $pph;
                    }
                    if ($bk !== null) {
                        $updates['duty_bk'] = $bk;
                    }
                    if ($satuan !== '') {
                        $updates['satuan'] = $satuan;
                    }
                    if ($lartasVal !== '') {
                        $isLartas = !preg_match('/^(?:TIDAK|NON|BEBAS(?:\s+LARTAS)?|NON[- ]?LARTAS|NO|FALSE|0|T|N|-)$/i', $lartasVal);
                        $updates['has_lartas'] = $isLartas;
                        $updates['lartas_desc'] = $isLartas ? $lartasVal : 'Bebas Lartas (Non-Lartas)';
                    }
                    if ($rowHasTariff) {
                        $updates['source'] = 'INSW_CEISA_IMPORT';
                        $tariffsUpdated++;
                    }
                    if (!empty($updates)) {
                        $existing->update($updates);
                        $updated++;
                    }
                } else {
                    $hasLartasCol = $lartasVal !== '';
                    $isLartas = $hasLartasCol && !preg_match('/^(?:TIDAK|NON|BEBAS(?:\s+LARTAS)?|NON[- ]?LARTAS|NO|FALSE|0|T|N|-)$/i', $lartasVal);
                    $btkiCtx = "BTKI 2022 Pos {$cleanCode}" . ($currentHeading !== '' ? " | {$currentHeading}" : '');
                    $created = HsCode::create([
                        'code' => $formattedCode,
                        'description' => $description,
                        'duty_bm' => $bm,
                        'duty_ppn' => $ppn ?? 11.0,
                        'duty_pph' => $pph ?? 2.5,
                        'duty_bk' => $bk ?? 0.0,
                        'satuan' => $satuan !== '' ? $satuan : 'PCE',
                        'has_lartas' => $isLartas,
                        'lartas_desc' => $hasLartasCol ? ($isLartas ? $lartasVal : 'Bebas Lartas (Non-Lartas)') : null,
                        'btki' => $btkiCtx,
                        'source' => $rowHasTariff ? 'INSW_CEISA_IMPORT' : 'DJBC_BTKI_2022_OFFICIAL',
                        'valid_from' => '2022-04-01',
                    ]);
                    $existingByClean[$cleanCode] = $created;
                    $inserted++;
                    if ($rowHasTariff) {
                        $tariffsUpdated++;
                    }
                }
            }

            DB::commit();

            return [
                'success' => true,
                'has_tariff_columns' => $hasTariffColumns,
                'inserted' => $inserted,
                'updated' => $updated,
                'tariffs_updated' => $tariffsUpdated,
                'total_in_db' => HsCode::count(),
            ];
        } catch (\Throwable $e) {
            DB::rollBack();
            Log::error("Gagal impor spreadsheet HS Code: {$e->getMessage()}");
            return [
                'success' => false,
                'error' => $e->getMessage(),
            ];
        }
    }

    /**
     * Parse respons JSON resmi INSW INTR (`https://api.insw.go.id/api/cms/detail-komoditas?hsCode=...`)
     * menjadi atribut `hs_codes` dan daftar `hs_regulations` terstruktur.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>|null
     */
    public static function parseInswDetailKomoditasPayload(array $payload, ?string $fallbackHsCode = null): ?array
    {
        $d = (isset($payload['data']) && is_array($payload['data'])) ? $payload['data'] : $payload;
        if (empty($d) || (!isset($d['uraianBarang']) && !isset($d['informasiTarif']))) {
            return null;
        }

        $uraianIdList = is_array($d['uraianBarang']['id'] ?? null) ? $d['uraianBarang']['id'] : [];
        $uraianEnList = is_array($d['uraianBarang']['en'] ?? null) ? $d['uraianBarang']['en'] : [];

        $cleanCode = '';
        $descId = '';
        $descEn = '';
        $babLabel = '';
        $posLabel = '';

        foreach ($uraianIdList as $entry) {
            if (!is_array($entry)) {
                continue;
            }
            $lbl = trim((string) ($entry['label'] ?? ''));
            $val = trim((string) ($entry['value'] ?? ''));
            $digits = preg_replace('/[^0-9]/', '', $lbl);
            if (preg_match('/^BAB\s+\d+/i', $lbl) && $val !== '') {
                $babLabel = "{$lbl}: {$val}";
            } elseif (strlen($digits) === 4 && $val !== '') {
                $posLabel = substr($digits, 0, 2) . '.' . substr($digits, 2, 2) . " - {$val}";
            } elseif (strlen($digits) === 8) {
                $cleanCode = $digits;
                $descId = trim(preg_replace('/\s+/', ' ', ltrim($val, "- \t\n\r\0\x0B")) ?? $val);
            }
        }

        foreach ($uraianEnList as $entry) {
            if (!is_array($entry)) {
                continue;
            }
            $digits = preg_replace('/[^0-9]/', '', trim((string) ($entry['label'] ?? '')));
            if (strlen($digits) === 8) {
                if ($cleanCode === '') {
                    $cleanCode = $digits;
                }
                $val = trim((string) ($entry['value'] ?? ''));
                $descEn = trim(preg_replace('/\s+/', ' ', ltrim($val, "- \t\n\r\0\x0B")) ?? $val);
            }
        }

        if ($cleanCode === '' && $fallbackHsCode !== null) {
            $cleanCode = preg_replace('/[^0-9]/', '', $fallbackHsCode);
        }
        if (strlen($cleanCode) < 8) {
            return null;
        }
        $cleanCode = substr($cleanCode, 0, 8);
        $formattedCode = self::formatHsCode($cleanCode);

        $description = $descId !== '' ? $descId : ($descEn !== '' ? $descEn : "Pos Tarif {$formattedCode}");
        if ($descId !== '' && $descEn !== '' && strcasecmp($descId, $descEn) !== 0) {
            $description .= " ({$descEn})";
        }

        $parseTarifNum = static function (mixed $raw): ?float {
            if ($raw === null) {
                return null;
            }
            $s = trim((string) $raw);
            if ($s === '' || strtoupper($s) === 'N/A' || $s === '-') {
                return null;
            }
            if (preg_match('/([0-9]+(?:[.,][0-9]+)?)\s*%?/', $s, $m)) {
                return round((float) str_replace(',', '.', $m[1]), 2);
            }
            return null;
        };

        $bm = null;
        $ppn = null;
        $pphApi = null;
        $pphAny = null;
        $bk = null;

        foreach (($d['informasiTarif'] ?? []) as $row) {
            if (!is_array($row)) {
                continue;
            }
            $label = strtoupper(trim((string) ($row['label'] ?? '')));
            $valStr = trim((string) ($row['value'] ?? ''));
            $num = $parseTarifNum($valStr);

            if (str_contains($label, 'BM MFN') || $label === 'BM') {
                if ($bm === null && $num !== null) {
                    $bm = $num;
                }
            } elseif ($label === 'PPN') {
                if ($ppn === null && $num !== null) {
                    $ppn = $num;
                }
            } elseif (str_starts_with($label, 'PPH')) {
                if ($num !== null) {
                    if ($pphAny === null) {
                        $pphAny = $num;
                    }
                    if ($pphApi === null && (str_contains(strtoupper($valStr), '(API)') || !str_contains(strtoupper($valStr), 'NON-API'))) {
                        $pphApi = $num;
                    }
                }
            } elseif ($label === 'BK') {
                if ($bk === null && $num !== null) {
                    $bk = $num;
                }
            }
        }

        // Ekstrak satuan barang bila tersedia di satuanBarang
        $satuan = 'PCE';
        $extractSatuan = static function (mixed $node) use (&$extractSatuan): ?string {
            if (!is_array($node)) {
                return null;
            }
            foreach (['kd_satuan', 'kode_satuan', 'kodeSatuan', 'satuan', 'unit'] as $k) {
                if (!empty($node[$k]) && is_string($node[$k])) {
                    $cand = strtoupper(trim($node[$k]));
                    if (preg_match('/^[A-Z0-9]{2,5}$/', $cand)) {
                        return $cand;
                    }
                }
            }
            foreach ($node as $v) {
                if (is_array($v)) {
                    $found = $extractSatuan($v);
                    if ($found !== null) {
                        return $found;
                    }
                }
            }
            return null;
        };
        if (!empty($d['satuanBarang']) && is_array($d['satuanBarang'])) {
            $satuan = $extractSatuan($d['satuanBarang']) ?? 'PCE';
        }

        // Kumpulkan regulasi Lartas dari 3 node resmi INSW INTR
        $regulations = [];
        $scopeLabels = [];
        $collectRegs = static function (mixed $node, string $scope) use (&$collectRegs, &$regulations, &$scopeLabels): void {
            if (!is_array($node) || empty($node)) {
                return;
            }
            $isRegLeaf = isset($node['kd_ijin']) || isset($node['kode_ijin']) || isset($node['nm_ijin']) || isset($node['uraian_ijin']) || isset($node['no_peraturan']) || isset($node['uraian_peraturan']) || isset($node['peraturan']);
            if ($isRegLeaf) {
                $kodeIjin = trim((string) ($node['kd_ijin'] ?? $node['kode_ijin'] ?? $node['kd_dokumen'] ?? '860'));
                $namaIjin = trim((string) ($node['nm_ijin'] ?? $node['uraian_ijin'] ?? $node['nama_ijin'] ?? $node['perizinan'] ?? 'Dokumen Perizinan Lartas'));
                $regulasi = trim((string) ($node['no_peraturan'] ?? $node['uraian_peraturan'] ?? $node['peraturan'] ?? $node['sumber_regulasi'] ?? 'Regulasi INSW INTR'));
                $komoditi = trim((string) ($node['komoditi'] ?? $node['uraian_komoditi'] ?? ''));
                $regulations[] = [
                    'required_doc' => $namaIjin,
                    'doc_condition' => [
                        'code' => $kodeIjin !== '' ? $kodeIjin : '860',
                        'title' => $namaIjin,
                        'scope' => $scope,
                        'commodity' => $komoditi !== '' ? $komoditi : null,
                    ],
                    'source_regulation' => $regulasi,
                    'verified' => true,
                ];
                $scopeLabels[$scope] = true;
                return;
            }
            foreach ($node as $child) {
                if (is_array($child)) {
                    $collectRegs($child, $scope);
                }
            }
        };

        $collectRegs($d['regulasiImporBorder'] ?? [], 'Lartas Impor Border');
        $collectRegs($d['regulasiImporPostborder'] ?? [], 'Lartas Impor Post-Border');
        $collectRegs($d['regulasiEkspor'] ?? [], 'Lartas Ekspor');

        $hasLartas = count($regulations) > 0;
        if ($hasLartas) {
            $summaryParts = [];
            foreach (array_slice($regulations, 0, 3) as $regItem) {
                $summaryParts[] = "[{$regItem['doc_condition']['code']}] {$regItem['required_doc']} ({$regItem['source_regulation']})";
            }
            $lartasDesc = implode(' / ', array_keys($scopeLabels)) . ': ' . implode('; ', $summaryParts);
        } else {
            $lartasDesc = 'Bebas Lartas (Non-Lartas) — Terverifikasi INSW INTR';
        }

        $btkiCtx = "BTKI 2022 Pos {$cleanCode}";
        if ($posLabel !== '') {
            $btkiCtx .= " | {$posLabel}";
        } elseif ($babLabel !== '') {
            $btkiCtx .= " | {$babLabel}";
        }

        return [
            'code' => $formattedCode,
            'clean_code' => $cleanCode,
            'description' => $description,
            'duty_bm' => $bm ?? 0.0,
            'duty_ppn' => $ppn ?? 11.0,
            'duty_pph' => $pphApi ?? ($pphAny ?? 2.5),
            'duty_bk' => $bk ?? 0.0,
            'satuan' => $satuan,
            'has_lartas' => $hasLartas,
            'lartas_desc' => $lartasDesc,
            'btki' => $btkiCtx,
            'regulations' => $regulations,
        ];
    }

    /**
     * Impor satu atau banyak payload JSON `detail-komoditas` dari INSW INTR ke `hs_codes` dan `hs_regulations`.
     *
     * @return array<string, mixed>
     */
    public function importInswJson(string $jsonContent): array
    {
        $decoded = json_decode(trim($jsonContent), true);
        if (!is_array($decoded)) {
            return [
                'success' => false,
                'error' => 'Konten JSON INSW INTR tidak valid: ' . json_last_error_msg(),
            ];
        }

        $items = array_is_list($decoded) ? $decoded : [$decoded];
        $inserted = 0;
        $updated = 0;
        $lartasFound = 0;
        $regulationsSynced = 0;
        $processedCodes = [];

        DB::beginTransaction();
        try {
            foreach ($items as $item) {
                if (!is_array($item)) {
                    continue;
                }
                $parsed = self::parseInswDetailKomoditasPayload($item);
                if (!$parsed) {
                    continue;
                }

                $cleanCode = $parsed['clean_code'];
                $formattedCode = $parsed['code'];

                $existing = HsCode::where('code', $formattedCode)
                    ->orWhere('code', $cleanCode)
                    ->orWhereRaw("REPLACE(REPLACE(REPLACE(code, '.', ''), ' ', ''), '-', '') = ?", [$cleanCode])
                    ->first();

                $attrs = [
                    'description' => $parsed['description'],
                    'duty_bm' => $parsed['duty_bm'],
                    'duty_ppn' => $parsed['duty_ppn'],
                    'duty_pph' => $parsed['duty_pph'],
                    'duty_bk' => $parsed['duty_bk'],
                    'satuan' => $parsed['satuan'],
                    'has_lartas' => $parsed['has_lartas'],
                    'lartas_desc' => $parsed['lartas_desc'],
                    'btki' => $parsed['btki'],
                    'source' => 'INSW_INTR_VERIFIED',
                    'valid_from' => now()->toDateString(),
                    'valid_to' => null,
                ];

                if ($existing) {
                    $existing->update($attrs);
                    $updated++;
                } else {
                    HsCode::create(array_merge($attrs, ['code' => $formattedCode]));
                    $inserted++;
                }

                if ($parsed['has_lartas']) {
                    $lartasFound++;
                }

                HsRegulation::where('hs_from', $cleanCode)->where('hs_to', $cleanCode)->delete();
                foreach ($parsed['regulations'] as $reg) {
                    HsRegulation::create([
                        'hs_from' => $cleanCode,
                        'hs_to' => $cleanCode,
                        'required_doc' => $reg['required_doc'],
                        'doc_condition' => $reg['doc_condition'],
                        'source_regulation' => $reg['source_regulation'],
                        'verified' => true,
                        'valid_from' => now()->toDateString(),
                    ]);
                    $regulationsSynced++;
                }

                $processedCodes[] = $formattedCode;
            }

            DB::commit();

            if (empty($processedCodes)) {
                return [
                    'success' => false,
                    'error' => 'Tidak ada objek detail-komoditas INSW INTR yang valid ditemukan di dalam JSON.',
                ];
            }

            return [
                'success' => true,
                'inserted' => $inserted,
                'updated' => $updated,
                'lartas_found' => $lartasFound,
                'regulations_synced' => $regulationsSynced,
                'codes' => $processedCodes,
                'total_in_db' => HsCode::count(),
            ];
        } catch (\Throwable $e) {
            DB::rollBack();
            Log::error("Gagal impor JSON INSW INTR: {$e->getMessage()}");
            return [
                'success' => false,
                'error' => $e->getMessage(),
            ];
        }
    }

    /**
     * Dapatkan Statistik Status Database HS Code Bea Cukai
     */
    public function getStats(): array
    {
        return [
            'total_hs_codes' => HsCode::count(),
            'total_lartas_codes' => HsCode::where('has_lartas', true)->count(),
            'total_verified_non_lartas_codes' => HsCode::where('has_lartas', false)->whereNotNull('lartas_desc')->count(),
            'total_unverified_codes' => HsCode::where('has_lartas', false)->whereNull('lartas_desc')->count(),
            'total_ceisa_tariff_synced' => HsCode::whereIn('source', ['CEISA_OPENAPI', 'INSW_INTR_VERIFIED', 'INSW_CEISA_IMPORT'])->whereNotNull('duty_bm')->count(),
            'total_verified_insw_codes' => HsCode::whereIn('source', ['INSW_INTR_VERIFIED', 'INSW_CEISA_IMPORT'])->count(),
            'total_legacy_btki_codes' => HsCode::where('source', 'DJBC_BTKI_2022')->count(),
            'total_needs_reverify_codes' => HsCode::whereIn('source', ['DJBC_BTKI_2022', 'DJBC_BTKI_2022_OFFICIAL'])->count(),
            'total_regulations' => HsRegulation::count(),
            'latest_synced' => HsCode::latest('updated_at')->value('updated_at'),
            'sources' => HsCode::select('source', DB::raw('count(*) as total'))
                ->groupBy('source')
                ->pluck('total', 'source')
                ->toArray(),
        ];
    }
}

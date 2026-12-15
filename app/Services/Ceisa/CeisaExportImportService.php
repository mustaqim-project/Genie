<?php

namespace App\Services\Ceisa;

use App\Models\CeisaDocument;
use App\Models\CeisaExchangeRate;
use App\Models\Client;
use App\Models\Shipment;
use App\Models\ShipmentItem;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Smalot\PdfParser\Parser as PdfParser;

class CeisaExportImportService
{
    public function __construct(
        protected CeisaDocumentSyncService $syncService
    ) {}

    /**
     * Impor dokumen ekspor Portal CEISA 4.0 (.xlsx, .xls, .json, .pdf) ke CeisaDocument, Shipment, dan ShipmentItem,
     * lalu gabungkan dengan status & respon real-time dari API CEISA (/status/{nomorAju}).
     */
    public function importFromUploadedFile(
        UploadedFile $file,
        ?string $fallbackNomorAju = null,
        bool $syncStatusAfter = true,
        ?string $expectedJenisDokumen = null,
        ?string $clientId = null,
        ?string $actorId = null,
        ?CeisaDocument $targetDocument = null
    ): array {
        $ext = strtolower($file->getClientOriginalExtension());
        $path = $file->getRealPath();

        if (!$path || !is_file($path)) {
            return ['success' => false, 'message' => 'File unggahan tidak dapat dibaca.'];
        }

        try {
            $parsed = match ($ext) {
                'json', 'txt' => $this->parseJsonFile($path),
                'xlsx', 'xls' => $this->parseExcelFile($path),
                'pdf' => $this->parsePdfFile($path),
                default => throw new \InvalidArgumentException("Format file .{$ext} tidak didukung. Gunakan .xlsx, .json, atau .pdf dari Portal CEISA 4.0."),
            };
        } catch (\Throwable $e) {
            return [
                'success' => false,
                'message' => 'Gagal membaca file CEISA: ' . $e->getMessage(),
            ];
        }

        $nomorAju = trim((string) ($parsed['nomor_aju'] ?? $fallbackNomorAju ?? ''));
        $cleanAju = preg_replace('/[^A-Za-z0-9]/', '', $nomorAju);
        if ($cleanAju === '') {
            return [
                'success' => false,
                'message' => 'Nomor Aju (26 digit) tidak ditemukan di dalam file. Silakan isi kolom Nomor Aju secara manual.',
            ];
        }
        $nomorAju = $cleanAju;

        $jenisDokumen = (string) ($parsed['jenis_dokumen'] ?? ($expectedJenisDokumen ?? '20'));
        if (strlen($nomorAju) >= 6 && in_array(substr($nomorAju, 4, 2), ['20', '30', '23', '25', '27', '40'], true)) {
            $jenisDokumen = substr($nomorAju, 4, 2);
        }

        if ($expectedJenisDokumen !== null && in_array($jenisDokumen, ['20', '30'], true) && $jenisDokumen !== $expectedJenisDokumen) {
            $docLabel = $jenisDokumen === '30' ? 'PEB (BC 3.0)' : 'PIB (BC 2.0)';
            $expectedLabel = $expectedJenisDokumen === '30' ? 'BC 3.0' : 'BC 2.0';
            return [
                'success' => false,
                'message' => "Dokumen {$nomorAju} di file teridentifikasi sebagai {$docLabel}, bukan {$expectedLabel}.",
            ];
        }

        if ($targetDocument) {
            $conflict = CeisaDocument::where('id', '!=', $targetDocument->id)
                ->where(function ($q) use ($nomorAju) {
                    $q->where('nomor_aju', $nomorAju)
                        ->orWhereRaw("REPLACE(nomor_aju, '-', '') = ?", [$nomorAju]);
                })
                ->first();

            if ($conflict) {
                return [
                    'success' => false,
                    'message' => "Nomor Aju {$nomorAju} di dalam file sudah terdaftar pada dokumen lain ({$conflict->id}).",
                ];
            }
        }

        $result = DB::transaction(function () use ($nomorAju, $jenisDokumen, $parsed, $clientId, $targetDocument, $actorId) {
            $doc = $targetDocument ?? CeisaDocument::where('nomor_aju', $nomorAju)
                ->orWhereRaw("REPLACE(nomor_aju, '-', '') = ?", [$nomorAju])
                ->first();

            $valuta = strtoupper(trim((string) ($parsed['kode_valuta'] ?? 'USD'))) ?: 'USD';
            $kurs = (float) ($parsed['ndbm_kurs'] ?? 0);
            if ($kurs <= 0) {
                $kurs = (float) (CeisaExchangeRate::where('kode_valuta', $valuta)->latest('tanggal_mulai')->value('nilai_kurs') ?? 16000);
            }
            $totalNilai = (float) ($parsed['total_nilai'] ?? 0);
            $totalNilaiIdr = (float) ($parsed['total_nilai_idr'] ?? 0);
            if ($totalNilaiIdr <= 0 && $totalNilai > 0 && $kurs > 0) {
                $totalNilaiIdr = round($totalNilai * $kurs, 2);
            }

            $items = $parsed['items'] ?? [];
            usort($items, fn (array $a, array $b) => ((int) ($a['nomor_urut'] ?? 0)) <=> ((int) ($b['nomor_urut'] ?? 0)));

            $kodeKantor = \App\Models\CeisaReference::normalizeKodeKantor($parsed['kode_kantor'] ?? null);
            if ($kodeKantor === null && preg_match('/^(?!0000)\d{4}/', $nomorAju)) {
                $kodeKantor = \App\Models\CeisaReference::normalizeKodeKantor(substr($nomorAju, 0, 4) . '00');
            }
            $kodeKantor = $kodeKantor
                ?? \App\Models\CeisaReference::normalizeKodeKantor($doc?->kode_kantor)
                ?? \App\Models\CeisaReference::normalizeKodeKantor(config('ceisa.company.default_kode_kantor', '040300'))
                ?? '040300';
            $namaKantor = \App\Models\CeisaReference::resolveKantorName($kodeKantor);
            \App\Models\CeisaReference::ensureExists('kantor_pabean', $kodeKantor, $namaKantor);

            $rawPayload = $parsed['raw_payload'] ?? $parsed;
            if (is_array($rawPayload)) {
                $rawPayload['_source'] = 'CEISA_PULL';
                $rawPayload['nomorAju'] = $nomorAju;
                $rawPayload['kodeDokumen'] = $jenisDokumen;
                $rawPayload['kodeKantor'] = $kodeKantor;
                if (!isset($rawPayload['header']) || !is_array($rawPayload['header'])) {
                    $rawPayload['header'] = [];
                }
                $rawPayload['header']['nomorAju'] = $nomorAju;
                $rawPayload['header']['kodeDokumen'] = $jenisDokumen;
                $rawPayload['header']['kodeKantor'] = $kodeKantor;
            }

            $docAttributes = [
                'nomor_aju' => $nomorAju,
                'jenis_dokumen' => $jenisDokumen,
                'nomor_daftar' => $parsed['nomor_daftar'] ?? $doc?->nomor_daftar,
                'tanggal_daftar' => $parsed['tanggal_daftar'] ?? $doc?->tanggal_daftar,
                'kode_kantor' => $kodeKantor,
                'nama_kantor' => $namaKantor,
                'kode_valuta' => $valuta,
                'ndbm_kurs' => $kurs,
                'total_nilai' => $totalNilai,
                'total_nilai_idr' => $totalNilaiIdr,
                'total_bruto' => (float) ($parsed['total_bruto'] ?? 0),
                'total_netto' => (float) ($parsed['total_netto'] ?? 0),
                'total_kemasan' => (int) ($parsed['total_kemasan'] ?? 0),
                'total_kontainer' => (int) ($parsed['total_kontainer'] ?? 0),
                'total_barang' => count($items) > 0 ? count($items) : (int) ($parsed['total_barang'] ?? 0),
                'nama_perusahaan_lokal' => $parsed['nama_perusahaan_lokal'] ?? ($doc?->nama_perusahaan_lokal ?: config('ceisa.company.name')),
                'npwp_perusahaan_lokal' => $parsed['npwp_perusahaan_lokal'] ?? ($doc?->npwp_perusahaan_lokal ?: config('ceisa.company.npwp')),
                'nama_mitra_luar_negeri' => $parsed['nama_mitra_luar_negeri'] ?? $doc?->nama_mitra_luar_negeri,
                'negara_mitra_luar_negeri' => $parsed['negara_mitra_luar_negeri'] ?? $doc?->negara_mitra_luar_negeri,
                'nomor_bc11' => $parsed['nomor_bc11'] ?? $doc?->nomor_bc11,
                'tanggal_bc11' => $parsed['tanggal_bc11'] ?? $doc?->tanggal_bc11,
                'pos_bc11' => $parsed['pos_bc11'] ?? $doc?->pos_bc11,
                'subpos_bc11' => $parsed['subpos_bc11'] ?? $doc?->subpos_bc11,
                'kode_tutup_pu' => $parsed['kode_tutup_pu'] ?? ($doc?->kode_tutup_pu ?: '11'),
                'kode_tps' => $parsed['kode_tps'] ?? $doc?->kode_tps,
                'tanggal_tiba' => $parsed['tanggal_tiba'] ?? $doc?->tanggal_tiba,
                'kode_billing' => !empty($parsed['kode_billing']) ? $parsed['kode_billing'] : $doc?->kode_billing,
                'total_billing' => !empty($parsed['total_billing']) && (float) $parsed['total_billing'] > 0
                    ? (float) $parsed['total_billing']
                    : $doc?->total_billing,
                'tgl_jatuh_tempo_billing' => $parsed['tgl_jatuh_tempo_billing'] ?? $doc?->tgl_jatuh_tempo_billing,
                'nomor_sppb_npe' => $parsed['nomor_sppb_npe'] ?? $doc?->nomor_sppb_npe,
                'tanggal_sppb_npe' => $parsed['tanggal_sppb_npe'] ?? $doc?->tanggal_sppb_npe,
                'jalur' => !empty($parsed['jalur']) ? strtoupper((string) $parsed['jalur']) : $doc?->jalur,
                'raw_payload' => $rawPayload,
            ];

            if (!empty($parsed['last_response']) && is_array($parsed['last_response']) && empty($doc?->last_response)) {
                $docAttributes['last_response'] = $parsed['last_response'];
            }

            if ($doc) {
                if (!empty($parsed['status']) && strtoupper((string) $doc->status) === 'DRAFT') {
                    $docAttributes['status'] = $parsed['status'];
                }
                if (!empty($parsed['status_billing']) && strtoupper((string) ($doc->status_billing ?? 'UNPAID')) !== 'PAID') {
                    $docAttributes['status_billing'] = $parsed['status_billing'];
                }
                $doc->update($docAttributes);
            } else {
                $docAttributes['status'] = !empty($parsed['status']) ? $parsed['status'] : 'SUBMITTED';
                $docAttributes['status_billing'] = !empty($parsed['status_billing']) ? $parsed['status_billing'] : 'UNPAID';
                $docAttributes['status_description'] = !empty($parsed['status_description'])
                    ? $parsed['status_description']
                    : 'Diimpor dari file ekspor Portal CEISA 4.0';
                $docAttributes['created_by_user_id'] = $actorId;
                $doc = CeisaDocument::create($docAttributes);
            }

            // Hubungkan / buat Client berdasarkan pilihan user atau Importir/Eksportir asli di dokumen
            $client = $clientId ? Client::find($clientId) : null;
            if (!$client) {
                $clientName = trim((string) ($parsed['nama_perusahaan_lokal'] ?? ''));
                if ($clientName === '') {
                    $clientName = config('ceisa.company.name', 'Klien CEISA');
                }
                $clientNpwp = preg_replace('/[^0-9]/', '', (string) ($parsed['npwp_perusahaan_lokal'] ?? ''));
                if ($clientNpwp !== '') {
                    $client = Client::where('npwp', $clientNpwp)->first();
                    if (!$client && strlen($clientNpwp) === 22) {
                        $npwp16 = substr($clientNpwp, 0, 16);
                        $client = Client::where('npwp', $npwp16)
                            ->orWhere('npwp', 'like', $npwp16 . '%')
                            ->first();
                    }
                }
                if (!$client) {
                    $client = Client::firstOrCreate(
                        ['name' => $clientName],
                        [
                            'code' => 'CLI-' . strtoupper(substr(md5($clientName), 0, 8)),
                            'npwp' => $clientNpwp !== '' ? $clientNpwp : '0000000000000000',
                            'nib' => $parsed['nib_perusahaan_lokal'] ?? null,
                            'email' => 'client_' . strtolower(substr(md5($clientName), 0, 6)) . '@genie.test',
                            'address' => $parsed['alamat_perusahaan_lokal'] ?? 'Indonesia',
                            'is_active' => true,
                        ]
                    );
                } elseif (!empty($parsed['nib_perusahaan_lokal']) && empty($client->nib)) {
                    $client->update(['nib' => $parsed['nib_perusahaan_lokal']]);
                }
            }

            $shipment = $doc->shipment ?? Shipment::where('ceisa_document_id', $doc->id)->first();
            $kontainerStr = !empty($parsed['nomor_kontainer'])
                ? (is_array($parsed['nomor_kontainer']) ? implode(', ', $parsed['nomor_kontainer']) : (string) $parsed['nomor_kontainer'])
                : null;

            $shipmentData = [
                'client_id' => $client->id,
                'jenis_layanan' => ($jenisDokumen === '30') ? 'EKSPORT_BC30' : 'IMPORT_BC20',
                'nomor_bl_awb' => $parsed['nomor_bl_awb'] ?? ($shipment?->nomor_bl_awb ?? ('BL-' . strtoupper(substr(md5($nomorAju), 0, 8)))),
                'tgl_bl_awb' => $parsed['tgl_bl_awb'] ?? ($shipment?->tgl_bl_awb ?? now()->toDateString()),
                'nama_kapal' => $parsed['nama_kapal'] ?? $shipment?->nama_kapal,
                'voyage_no' => $parsed['voyage_no'] ?? $shipment?->voyage_no,
                'pelabuhan_muat' => $parsed['pelabuhan_muat'] ?? ($shipment?->pelabuhan_muat ?? 'PORT_ORIGIN'),
                'pelabuhan_bongkar' => $parsed['pelabuhan_bongkar'] ?? ($shipment?->pelabuhan_bongkar ?? 'IDTPP'),
                'eta_date' => $parsed['tanggal_tiba'] ?? ($shipment?->eta_date ?? now()->addDays(2)),
                'total_kontainer' => max(0, (int) ($parsed['total_kontainer'] ?? ($shipment?->total_kontainer ?? 0))),
                'nomor_kontainer' => $kontainerStr ?? $shipment?->nomor_kontainer,
                'total_kemasan' => max(0, (int) ($parsed['total_kemasan'] ?? ($shipment?->total_kemasan ?? 0))),
                'jenis_kemasan' => $parsed['jenis_kemasan'] ?? ($shipment?->jenis_kemasan ?? 'PK'),
                'total_bruto' => (float) ($parsed['total_bruto'] ?? ($shipment?->total_bruto ?? 0)),
                'total_netto' => (float) ($parsed['total_netto'] ?? ($shipment?->total_netto ?? 0)),
                'kode_valuta' => $valuta,
                'total_nilai_valuta' => $totalNilai,
                'ndbm_kurs' => $kurs,
                'total_nilai_idr' => $totalNilaiIdr,
                'ceisa_document_id' => $doc->id,
            ];

            if ($shipment) {
                $shipment->update($shipmentData);
            } else {
                $shipmentData['project_no'] = Shipment::generateProjectNo();
                $shipmentData['status_tahap'] = 'CEISA_SUBMITTED';
                $shipmentData['catatan'] = "Impor file CEISA 4.0 (Aju: {$nomorAju})";
                $shipmentData['created_by_user_id'] = $actorId ?? auth()->id();
                $shipment = Shipment::create($shipmentData);
            }

            // Simpan/perbarui seluruh item barang terurut sesuai seriBarang
            $itemsImported = 0;
            if (!empty($items)) {
                ShipmentItem::where('shipment_id', $shipment->id)->delete();
                foreach ($items as $idx => $item) {
                    ShipmentItem::create([
                        'shipment_id' => $shipment->id,
                        'nomor_urut' => (int) ($item['nomor_urut'] ?? ($idx + 1)),
                        'uraian_barang' => mb_substr((string) ($item['uraian_barang'] ?? 'Barang Pabean'), 0, 1000),
                        'kode_hs' => $this->formatHsCode((string) ($item['kode_hs'] ?? '')),
                        'negara_asal' => $item['negara_asal'] ?? ($jenisDokumen === '30' ? 'ID' : ($parsed['negara_mitra_luar_negeri'] ?? 'ID')),
                        'jumlah_kemasan' => (int) ($item['jumlah_kemasan'] ?? 0),
                        'jenis_kemasan' => $item['jenis_kemasan'] ?? ($parsed['jenis_kemasan'] ?? 'PK'),
                        'berat_netto' => (float) ($item['berat_netto'] ?? 0),
                        'berat_bruto' => (float) ($item['berat_bruto'] ?? 0),
                        'nilai_fob' => (float) ($item['nilai_fob'] ?? 0),
                        'tarif_bm_persen' => (float) ($item['tarif_bm_persen'] ?? 0),
                        'tarif_ppn_persen' => (float) ($item['tarif_ppn_persen'] ?? 11),
                        'tarif_pph_persen' => (float) ($item['tarif_pph_persen'] ?? 2.5),
                    ]);
                    $itemsImported++;
                }
            }

            $shipment = app(\App\Services\Shipment\ShipmentWorkflowService::class)
                ->syncShipmentFromCeisaDocument($doc->fresh(), $shipment->fresh(), false);

            return [
                'document' => $doc->fresh(),
                'shipment' => $shipment,
                'items_imported' => $itemsImported,
            ];
        });

        // Gabungkan status & respon real-time dari API CEISA (/status/{nomorAju}) tanpa menimpa detail Excel
        $statusMerged = false;
        if ($syncStatusAfter) {
            try {
                $syncRes = $this->syncService->pullIntoDocument(
                    $result['document']->fresh(),
                    $nomorAju,
                    $actorId ?? (auth()->id() ? (string) auth()->id() : null)
                );
                $statusMerged = (bool) ($syncRes['success'] ?? false);
            } catch (\Throwable $e) {
                Log::warning("Import CEISA berhasil, namun sinkronisasi status API gagal untuk {$nomorAju}: {$e->getMessage()}");
            }
        }

        return [
            'success' => true,
            'nomor_aju' => $nomorAju,
            'document' => $result['document']->fresh(),
            'shipment' => $result['shipment']->fresh(),
            'items_imported' => $result['items_imported'],
            'status_merged' => $statusMerged,
            'message' => "Dokumen CEISA {$nomorAju} berhasil diimpor ({$result['items_imported']} item barang" . ($statusMerged ? ', status real-time tersinkron' : '') . ').',
        ];
    }

    /**
     * Parse format JSON resmi CEISA 4.0 OpenAPI / Portal JSON Export
     */
    protected function parseJsonFile(string $path): array
    {
        $raw = json_decode((string) file_get_contents($path), true);
        if (!is_array($raw)) {
            throw new \RuntimeException('Struktur JSON tidak valid.');
        }

        // Beberapa export membungkus payload di key "data" atau "header"
        $data = (isset($raw['data']) && is_array($raw['data'])) ? $raw['data'] : $raw;

        $namaPerusahaan = null;
        $npwpPerusahaan = null;
        $alamatPerusahaan = null;
        $namaMitra = null;
        $negaraMitra = null;

        foreach (($data['entitas'] ?? []) as $ent) {
            $kodeEntitas = (string) ($ent['kodeEntitas'] ?? '');
            // 1=Importir, 2=Eksportir, 7=Pemilik Barang
            if (in_array($kodeEntitas, ['1', '2', '7'], true) && !$namaPerusahaan) {
                $namaPerusahaan = $ent['namaEntitas'] ?? null;
                $npwpPerusahaan = $ent['nomorIdentitas'] ?? null;
                $alamatPerusahaan = $ent['alamatEntitas'] ?? null;
            }
            // 5=Pemasok, 9=Pengirim, 6=Pembeli
            if (in_array($kodeEntitas, ['5', '9', '6', '10'], true) && !$namaMitra) {
                $namaMitra = $ent['namaEntitas'] ?? null;
                $negaraMitra = $ent['kodeNegara'] ?? null;
            }
        }

        $nomorBl = null;
        $tglBl = null;
        foreach (($data['dokumen'] ?? []) as $dok) {
            $kd = (string) ($dok['kodeDokumen'] ?? '');
            // 705 = B/L, 740/741 = AWB
            if (in_array($kd, ['705', '740', '741'], true)) {
                $nomorBl = $dok['nomorDokumen'] ?? null;
                $tglBl = $this->normalizeDate($dok['tanggalDokumen'] ?? null);
                break;
            }
        }

        $totalKemasan = 0;
        $jenisKemasan = null;
        foreach (($data['kemasan'] ?? []) as $kem) {
            $totalKemasan += (int) ($kem['jumlahKemasan'] ?? 0);
            $jenisKemasan = $jenisKemasan ?? ($kem['kodeJenisKemasan'] ?? null);
        }

        $kontainerList = [];
        foreach (($data['kontainer'] ?? []) as $kon) {
            if (!empty($kon['nomorKontainer'])) {
                $kontainerList[] = trim((string) $kon['nomorKontainer']);
            }
        }

        $namaKapal = null;
        $voyageNo = null;
        if (!empty($data['pengangkut'][0])) {
            $namaKapal = $data['pengangkut'][0]['namaPengangkut'] ?? null;
            $voyageNo = $data['pengangkut'][0]['nomorPengangkut'] ?? null;
        }

        $items = [];
        foreach (($data['barang'] ?? []) as $idx => $brg) {
            $tarifBm = 0.0;
            $tarifPpn = 11.0;
            $tarifPph = 2.5;
            foreach (($brg['barangTarif'] ?? []) as $bt) {
                $jenisTarif = strtoupper((string) ($bt['kodeJenisTarif'] ?? $bt['kodeJenisPungutan'] ?? ''));
                if ($jenisTarif === 'BM' || $jenisTarif === '1') {
                    $tarifBm = (float) ($bt['tarif'] ?? 0);
                } elseif ($jenisTarif === 'PPN' || $jenisTarif === '2') {
                    $tarifPpn = (float) ($bt['tarif'] ?? 11);
                } elseif ($jenisTarif === 'PPH' || $jenisTarif === '3') {
                    $tarifPph = (float) ($bt['tarif'] ?? 2.5);
                }
            }

            $items[] = [
                'nomor_urut' => (int) ($brg['seriBarang'] ?? ($idx + 1)),
                'uraian_barang' => $brg['uraian'] ?? ($brg['merk'] ?? 'Barang'),
                'kode_hs' => $brg['posTarif'] ?? '',
                'negara_asal' => $brg['kodeNegaraAsal'] ?? $negaraMitra,
                'jumlah_kemasan' => (int) ($brg['jumlahKemasan'] ?? $brg['jumlahSatuan'] ?? 0),
                'jenis_kemasan' => $brg['kodeJenisKemasan'] ?? ($brg['kodeSatuanBarang'] ?? 'PKG'),
                'berat_netto' => (float) ($brg['netto'] ?? 0),
                'berat_bruto' => (float) ($brg['bruto'] ?? 0),
                'nilai_fob' => (float) ($brg['cif'] ?? $brg['fob'] ?? $brg['nilaiBarang'] ?? 0),
                'tarif_bm_persen' => $tarifBm,
                'tarif_ppn_persen' => $tarifPpn,
                'tarif_pph_persen' => $tarifPph,
            ];
        }

        $jsonMeta = CeisaDocumentSyncService::parseCeisaStatusResponse($data, (string) ($data['kodeDokumen'] ?? '20'));
        $jsonPungutanTotal = 0.0;
        foreach (($data['pungutan'] ?? []) as $pung) {
            $nilai = (float) ($pung['nilaiPungutan'] ?? 0);
            if ($nilai > 0 && in_array((string) ($pung['kodeFasilitasTarif'] ?? '1'), ['', '1'], true)) {
                $jsonPungutanTotal += $nilai;
            }
        }

        return [
            'nomor_aju' => $data['nomorAju'] ?? null,
            'jenis_dokumen' => $data['kodeDokumen'] ?? null,
            'nomor_daftar' => $data['nomorDaftar'] ?? null,
            'tanggal_daftar' => $this->normalizeDate($data['tanggalDaftar'] ?? null),
            'kode_kantor' => \App\Models\CeisaReference::normalizeKodeKantor($data['kodeKantor'] ?? ($data['header']['kodeKantor'] ?? null)),
            'kode_valuta' => $data['kodeValuta'] ?? 'USD',
            'ndbm_kurs' => $data['ndpbm'] ?? ($data['ndbm'] ?? null),
            'total_nilai' => $data['cif'] ?? ($data['fob'] ?? ($data['nilaiBarang'] ?? 0)),
            'total_nilai_idr' => $data['cifRupiah'] ?? null,
            'total_bruto' => $data['bruto'] ?? 0,
            'total_netto' => $data['netto'] ?? 0,
            'total_kemasan' => $totalKemasan,
            'jenis_kemasan' => $jenisKemasan,
            'total_kontainer' => count($kontainerList),
            'nomor_kontainer' => $kontainerList,
            'nama_perusahaan_lokal' => $namaPerusahaan,
            'npwp_perusahaan_lokal' => $npwpPerusahaan,
            'alamat_perusahaan_lokal' => $alamatPerusahaan,
            'nama_mitra_luar_negeri' => $namaMitra,
            'negara_mitra_luar_negeri' => $negaraMitra,
            'nomor_bl_awb' => $nomorBl,
            'tgl_bl_awb' => $tglBl,
            'nama_kapal' => $namaKapal,
            'voyage_no' => $voyageNo,
            'pelabuhan_muat' => $data['kodePelMuat'] ?? ($data['pelabuhanMuat'] ?? null),
            'pelabuhan_bongkar' => $data['kodePelTujuan'] ?? ($data['kodePelBongkar'] ?? null),
            'nomor_bc11' => $data['nomorBc11'] ?? null,
            'tanggal_bc11' => $this->normalizeDate($data['tanggalBc11'] ?? null),
            'pos_bc11' => $data['posBc11'] ?? null,
            'subpos_bc11' => $data['subposBc11'] ?? null,
            'kode_tutup_pu' => $data['kodeTutupPu'] ?? '11',
            'kode_tps' => $data['kodeTps'] ?? null,
            'kode_billing' => $jsonMeta['kode_billing'] ?? null,
            'total_billing' => ($jsonMeta['total_billing'] ?? 0) > 0 ? (float) $jsonMeta['total_billing'] : ($jsonPungutanTotal > 0 ? round($jsonPungutanTotal, 2) : null),
            'tgl_jatuh_tempo_billing' => $jsonMeta['tgl_jatuh_tempo_billing'] ?? null,
            'nomor_sppb_npe' => $jsonMeta['nomor_sppb_npe'] ?? null,
            'tanggal_sppb_npe' => $jsonMeta['tanggal_sppb_npe'] ?? null,
            'jalur' => $jsonMeta['jalur'] ?? null,
            'status_billing' => $jsonMeta['status_billing'] ?? null,
            'items' => $items,
            'raw_payload' => $data,
        ];
    }

    /**
     * Parse format Excel Export Portal CEISA 4.0 (multi-sheet: HEADER, ENTITAS, DOKUMEN, KEMASAN, KONTAINER, BARANG, BARANGTARIF)
     */
    protected function parseExcelFile(string $path): array
    {
        $reader = IOFactory::createReaderForFile($path);
        $reader->setReadDataOnly(true);
        $spreadsheet = $reader->load($path);

        $sheets = [];
        foreach ($spreadsheet->getSheetNames() as $name) {
            $key = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $name));
            $sheets[$key] = $this->sheetToAssoc($spreadsheet->getSheetByName($name)->toArray(null, false, false, false));
        }

        $header = $sheets['HEADER'][0] ?? [];
        $nomorAju = preg_replace('/[^A-Za-z0-9]/', '', (string) ($this->pick($header, ['nomor_aju', 'nomoraju', 'no_aju']) ?? ''));
        $kodeDokumen = (string) ($this->pick($header, ['kode_dokumen', 'kodedokumen', 'jenis_dokumen']) ?? '20');
        if (strlen($nomorAju) >= 6 && in_array(substr($nomorAju, 4, 2), ['20', '30', '23', '25', '27', '40'], true)) {
            $kodeDokumen = substr($nomorAju, 4, 2);
        }

        $kantorKeys = $kodeDokumen === '30'
            ? ['kode_kantor', 'kodekantor', 'kode_kantor_muat', 'kode_kantor_ekspor', 'kode_kantor_periksa']
            : ['kode_kantor', 'kodekantor', 'kode_kantor_bongkar', 'kode_kantor_tujuan', 'kode_kantor_periksa'];
        $kodeKantor = \App\Models\CeisaReference::normalizeKodeKantor($this->pick($header, $kantorKeys)) ?? '';
        $valuta = strtoupper((string) ($this->pick($header, ['kode_valuta', 'kodevaluta', 'valuta']) ?? 'USD'));
        $ndpbm = $this->toFloat($this->pick($header, ['ndpbm', 'ndbm', 'kurs']));
        $cif = $this->toFloat($this->pick($header, ['cif', 'nilai_barang', 'fob', 'total_nilai']));
        $fob = $this->toFloat($this->pick($header, ['fob', 'cif', 'nilai_barang']));
        $freight = $this->toFloat($this->pick($header, ['freight']));
        $asuransi = $this->toFloat($this->pick($header, ['asuransi']));
        $bruto = $this->toFloat($this->pick($header, ['bruto', 'berat_kotor', 'total_bruto']));
        $netto = $this->toFloat($this->pick($header, ['netto', 'berat_bersih', 'total_netto']));
        $volume = $this->toFloat($this->pick($header, ['volume']));
        $cifRupiahHeader = $this->toFloat($this->pick($header, ['cif_rupiah', 'cifrupiah', 'nilai_idr']));

        $pelMuat = strtoupper((string) ($this->pick($header, ['kode_pelabuhan_muat', 'kode_pel_muat', 'kodepelmuat', 'pelabuhan_muat']) ?? ''));
        $pelBongkar = strtoupper((string) ($this->pick($header, ['kode_pelabuhan_bongkar', 'kode_pel_bongkar', 'kodepelbongkar', 'pelabuhan_bongkar']) ?? ''));
        $pelTujuan = strtoupper((string) ($this->pick($header, ['kode_pelabuhan_tujuan', 'kode_pel_tujuan', 'kodepeltujuan', 'pelabuhan_tujuan']) ?? ''));
        if ($pelBongkar === '' && $pelTujuan !== '') {
            $pelBongkar = $pelTujuan;
        }
        if ($pelTujuan === '' && $pelBongkar !== '') {
            $pelTujuan = $pelBongkar;
        }
        $pelTransit = strtoupper((string) ($this->pick($header, ['kode_pelabuhan_transit', 'kode_pel_transit', 'kodepeltransit']) ?? ''));
        $pelEkspor = strtoupper((string) ($this->pick($header, ['kode_pelabuhan_ekspor', 'kode_pel_ekspor', 'kodepelekspor']) ?? ''));

        $nomorBc11 = (string) ($this->pick($header, ['nomor_bc11', 'nomorbc11']) ?? '');
        $tanggalBc11 = $this->normalizeDate($this->pick($header, ['tanggal_bc11', 'tanggalbc11']));
        $posBc11 = (string) ($this->pick($header, ['nomor_pos', 'pos_bc11', 'posbc11']) ?? '');
        $subposBc11 = (string) ($this->pick($header, ['nomor_sub_pos', 'subpos_bc11', 'subposbc11']) ?? '');
        $kodeTps = strtoupper((string) ($this->pick($header, ['kode_tps', 'kodetps']) ?? ''));
        $tanggalTiba = $this->normalizeDate($this->pick($header, ['tanggal_tiba', 'tanggaltiba']));
        $kodeTutupPu = (string) ($this->pick($header, ['kode_tutup_pu', 'kodetutuppu']) ?? '11');

        $result = [
            'nomor_aju' => $nomorAju !== '' ? $nomorAju : null,
            'jenis_dokumen' => $kodeDokumen,
            'nomor_daftar' => $this->pick($header, ['nomor_daftar', 'nomordaftar', 'nopen']),
            'tanggal_daftar' => $this->normalizeDate($this->pick($header, ['tanggal_daftar', 'tanggaldaftar'])),
            'kode_kantor' => $kodeKantor !== '' ? $kodeKantor : null,
            'kode_valuta' => $valuta,
            'ndbm_kurs' => $ndpbm,
            'total_nilai' => $kodeDokumen === '30' ? ($fob > 0 ? $fob : $cif) : $cif,
            'total_nilai_idr' => $cifRupiahHeader,
            'total_bruto' => $bruto,
            'total_netto' => $netto,
            'pelabuhan_muat' => $pelMuat !== '' ? $pelMuat : null,
            'pelabuhan_bongkar' => $pelBongkar !== '' ? $pelBongkar : null,
            'nomor_bc11' => $nomorBc11 !== '' ? $nomorBc11 : null,
            'tanggal_bc11' => $tanggalBc11,
            'pos_bc11' => $posBc11 !== '' ? $posBc11 : null,
            'subpos_bc11' => $subposBc11 !== '' ? $subposBc11 : null,
            'kode_tps' => $kodeTps !== '' ? $kodeTps : null,
            'tanggal_tiba' => $tanggalTiba,
            'kode_tutup_pu' => $kodeTutupPu,
            'items' => [],
        ];

        // ENTITAS
        $entitasPayload = [];
        foreach (($sheets['ENTITAS'] ?? []) as $entIdx => $ent) {
            $kode = (string) ($this->pick($ent, ['kode_entitas', 'kodeentitas']) ?? '');
            $nama = (string) ($this->pick($ent, ['nama_entitas', 'namaentitas']) ?? '');
            $noId = preg_replace('/\s+/', '', (string) ($this->pick($ent, ['nomor_identitas', 'nomoridentitas', 'npwp']) ?? ''));
            $alamat = (string) ($this->pick($ent, ['alamat_entitas', 'alamatentitas']) ?? '');
            $nib = (string) ($this->pick($ent, ['nib_entitas', 'nibentitas', 'nib']) ?? '');
            $kodeNegara = strtoupper((string) ($this->pick($ent, ['kode_negara', 'kodenegara']) ?? ''));
            $kodeJenisId = (string) ($this->pick($ent, ['kode_jenis_identitas', 'kodejenisidentitas']) ?? '');
            if ($noId !== '' && ($kodeJenisId === '' || in_array($kodeJenisId, ['5', '6'], true))) {
                $normId = CeisaPayloadSerializer::normalizeIdentity($noId, $kodeJenisId !== '' ? $kodeJenisId : null);
                $kodeJenisId = $normId['type'];
                $noId = $normId['number'];
            } elseif ($kodeJenisId === '') {
                $kodeJenisId = '5';
            }

            if ($kode !== '' || $nama !== '') {
                $entitasPayload[] = [
                    'seriEntitas' => (int) $this->toFloat($this->pick($ent, ['seri', 'seri_entitas']) ?? ($entIdx + 1)),
                    'kodeEntitas' => $kode,
                    'kodeJenisIdentitas' => $kodeJenisId,
                    'nomorIdentitas' => $noId,
                    'namaEntitas' => $nama,
                    'alamatEntitas' => $alamat,
                    'nibEntitas' => $nib !== '' ? $nib : null,
                    'kodeJenisApi' => $this->pick($ent, ['kode_jenis_api', 'kodejenisapi']),
                    'kodeStatus' => $this->pick($ent, ['kode_status', 'kodestatus']),
                    'nomorIjinEntitas' => $this->pick($ent, ['nomor_ijin_entitas', 'nomorijinentitas']),
                    'tanggalIjinEntitas' => $this->normalizeDate($this->pick($ent, ['tanggal_ijin_entitas', 'tanggalijinentitas'])),
                    'kodeNegara' => $kodeNegara !== '' ? $kodeNegara : null,
                    'kodeAfiliasi' => $this->pick($ent, ['kode_afiliasi', 'kodeafiliasi']),
                ];
            }

            $localCodes = $kodeDokumen === '30' ? ['2', '7'] : ['1', '7'];
            if (in_array($kode, $localCodes, true) && empty($result['nama_perusahaan_lokal']) && $nama !== '') {
                $result['nama_perusahaan_lokal'] = $nama;
                $result['npwp_perusahaan_lokal'] = $noId !== '' ? $noId : null;
                $result['alamat_perusahaan_lokal'] = $alamat !== '' ? $alamat : null;
                $result['nib_perusahaan_lokal'] = $nib !== '' ? $nib : null;
            }
            if (in_array($kode, ['5', '6', '8', '9', '10'], true) && empty($result['nama_mitra_luar_negeri']) && $nama !== '') {
                $result['nama_mitra_luar_negeri'] = $nama;
                $result['negara_mitra_luar_negeri'] = $kodeNegara !== '' ? $kodeNegara : null;
            }
        }

        // DOKUMEN (BL/AWB + semua dokumen pelengkap 380/217/705/860/dll)
        $dokumenPayload = [];
        foreach (($sheets['DOKUMEN'] ?? []) as $dokIdx => $dok) {
            $kode = (string) ($this->pick($dok, ['kode_dokumen', 'kodedokumen']) ?? '');
            $nomor = (string) ($this->pick($dok, ['nomor_dokumen', 'nomordokumen']) ?? '');
            $tgl = $this->normalizeDate($this->pick($dok, ['tanggal_dokumen', 'tanggaldokumen']));
            if ($kode !== '' || $nomor !== '') {
                $dokumenPayload[] = [
                    'seriDokumen' => (int) $this->toFloat($this->pick($dok, ['seri', 'seri_dokumen']) ?? ($dokIdx + 1)),
                    'kodeDokumen' => $kode,
                    'nomorDokumen' => $nomor,
                    'tanggalDokumen' => $tgl ?? '',
                    'kodeFasilitas' => $this->pick($dok, ['kode_fasilitas', 'kodefasilitas']),
                    'kodeIjin' => $this->pick($dok, ['kode_ijin', 'kodeijin']),
                ];
            }
            if (in_array($kode, ['705', '740', '741'], true) && empty($result['nomor_bl_awb'])) {
                $result['nomor_bl_awb'] = $nomor !== '' ? $nomor : null;
                $result['tgl_bl_awb'] = $tgl;
            }
        }

        // PENGANGKUT
        $pengangkutPayload = [];
        foreach (($sheets['PENGANGKUT'] ?? []) as $angIdx => $ang) {
            $namaAngkut = (string) ($this->pick($ang, ['nama_pengangkut', 'namapengangkut']) ?? '');
            $noAngkut = (string) ($this->pick($ang, ['nomor_pengangkut', 'nomorpengangkut']) ?? '');
            if ($namaAngkut !== '' || $noAngkut !== '') {
                $pengangkutPayload[] = [
                    'seriPengangkut' => (int) $this->toFloat($this->pick($ang, ['seri', 'seri_pengangkut']) ?? ($angIdx + 1)),
                    'kodeCaraAngkut' => (string) ($this->pick($ang, ['kode_cara_angkut', 'kodecaraangkut']) ?? '1'),
                    'namaPengangkut' => $namaAngkut,
                    'nomorPengangkut' => $noAngkut,
                    'kodeBendera' => strtoupper((string) ($this->pick($ang, ['kode_bendera', 'kodebendera']) ?? '')),
                    'callSign' => $this->pick($ang, ['call_sign', 'callsign']),
                ];
            }
        }
        if (!empty($pengangkutPayload[0])) {
            $result['nama_kapal'] = $pengangkutPayload[0]['namaPengangkut'] ?: null;
            $result['voyage_no'] = $pengangkutPayload[0]['nomorPengangkut'] ?: null;
        }

        // KEMASAN
        $totalKemasan = 0;
        $jenisKemasan = null;
        $kemasanPayload = [];
        foreach (($sheets['KEMASAN'] ?? []) as $kemIdx => $kem) {
            $jml = (int) $this->toFloat($this->pick($kem, ['jumlah_kemasan', 'jumlahkemasan']));
            $kdKem = (string) ($this->pick($kem, ['kode_kemasan', 'kode_jenis_kemasan', 'kodejeniskemasan']) ?? '');
            $totalKemasan += $jml;
            $jenisKemasan = $jenisKemasan ?? ($kdKem !== '' ? $kdKem : null);
            if ($jml > 0 || $kdKem !== '') {
                $kemasanPayload[] = [
                    'seriKemasan' => (int) $this->toFloat($this->pick($kem, ['seri', 'seri_kemasan']) ?? ($kemIdx + 1)),
                    'kodeJenisKemasan' => $kdKem,
                    'kodeKemasan' => $kdKem,
                    'jumlahKemasan' => $jml,
                    'merkKemasan' => $this->pick($kem, ['merek', 'merk_kemasan']),
                    'nomorSegel' => $this->pick($kem, ['nomor_segel', 'nomorsegel']),
                ];
            }
        }
        $result['total_kemasan'] = $totalKemasan;
        $result['jenis_kemasan'] = $jenisKemasan;

        // KONTAINER (dukung ejaan DJBC 'NOMOR KONTINER' maupun 'NOMOR KONTAINER')
        $kontainer = [];
        $kontainerPayload = [];
        foreach (($sheets['KONTAINER'] ?? []) as $konIdx => $kon) {
            $noKon = strtoupper(trim((string) ($this->pick($kon, ['nomor_kontainer', 'nomor_kontiner', 'nomorkontainer', 'no_kontainer']) ?? '')));
            if ($noKon !== '') {
                $kontainer[] = $noKon;
                $kontainerPayload[] = [
                    'seriKontainer' => (int) $this->toFloat($this->pick($kon, ['seri', 'seri_kontainer']) ?? ($konIdx + 1)),
                    'nomorKontainer' => $noKon,
                    'kodeUkuranKontainer' => (string) ($this->pick($kon, ['kode_ukuran_kontainer', 'kodeukurankontainer']) ?? '20'),
                    'kodeJenisKontainer' => (string) ($this->pick($kon, ['kode_jenis_kontainer', 'kodejeniskontainer']) ?? '8'),
                    'kodeTipeKontainer' => (string) ($this->pick($kon, ['kode_tipe_kontainer', 'kodetipekontainer']) ?? '1'),
                    'nomorSegel' => $this->pick($kon, ['nomor_segel', 'nomorsegel']),
                ];
            }
        }
        $result['nomor_kontainer'] = $kontainer;
        $result['total_kontainer'] = count($kontainer);

        // BARANGTARIF indexed by seri_barang
        $tarifBySeri = [];
        $barangTarifBySeri = [];
        foreach (($sheets['BARANGTARIF'] ?? []) as $bt) {
            $seri = (string) ($this->pick($bt, ['seri_barang', 'seribarang']) ?? '');
            $jenis = strtoupper((string) ($this->pick($bt, ['kode_pungutan', 'kode_jenis_tarif', 'kodejenistarif', 'jenis_tarif']) ?? ''));
            $tarif = $this->toFloat($this->pick($bt, ['tarif']));
            $tarifFasilitas = $this->toFloat($this->pick($bt, ['tarif_fasilitas']));
            if ($seri !== '' && $jenis !== '') {
                $tarifBySeri[$seri][$jenis] = $tarif;
                $barangTarifBySeri[$seri][] = [
                    'kodeJenisTarif' => (string) ($this->pick($bt, ['kode_tarif', 'kode_jenis_tarif', 'kodejenistarif']) ?? '1'),
                    'kodeJenisPungutan' => $jenis,
                    'tarif' => $tarif,
                    'kodeFasilitasTarif' => (string) ($this->pick($bt, ['kode_fasilitas', 'kode_fasilitas_tarif']) ?? '1'),
                    'tarifFasilitas' => $tarifFasilitas,
                    'nilaiBayar' => $this->toFloat($this->pick($bt, ['nilai_bayar'])),
                    'nilaiFasilitas' => $this->toFloat($this->pick($bt, ['nilai_fasilitas'])),
                    'nilaiSudahDilunasi' => $this->toFloat($this->pick($bt, ['nilai_sudah_dilunasi'])),
                ];
            }
        }

        // BARANGDOKUMEN indexed by seri_barang
        $barangDokumenBySeri = [];
        foreach (($sheets['BARANGDOKUMEN'] ?? []) as $bd) {
            $seri = (string) ($this->pick($bd, ['seri_barang', 'seribarang']) ?? '');
            $seriDok = (int) $this->toFloat($this->pick($bd, ['seri_dokumen', 'seridokumen']));
            if ($seri !== '' && $seriDok > 0) {
                $barangDokumenBySeri[$seri][] = [
                    'seriDokumen' => $seriDok,
                    'seriIzin' => (int) $this->toFloat($this->pick($bd, ['seri_izin', 'seriizin'])),
                ];
            }
        }

        // BARANG (mendukung kolom 'HS' v1.3 maupun 'POS TARIF', diurutkan ascending theo seriBarang)
        $barangRows = [];
        $sumBarangCifRupiah = 0.0;
        foreach (($sheets['BARANG'] ?? []) as $idx => $brg) {
            $seriInt = (int) $this->toFloat($this->pick($brg, ['seri_barang', 'seribarang']) ?? ($idx + 1));
            if ($seriInt <= 0) {
                $seriInt = $idx + 1;
            }
            $seriKey = (string) $seriInt;
            $rawHs = (string) ($this->pick($brg, ['hs', 'pos_tarif', 'postarif', 'hs_code', 'kode_hs']) ?? '');
            $cleanHs = preg_replace('/[^0-9]/', '', $rawHs);
            $uraian = (string) ($this->pick($brg, ['uraian', 'uraian_barang']) ?? '');
            if ($cleanHs === '' && $uraian === '') {
                continue;
            }

            $itemCif = $this->toFloat($this->pick($brg, ['cif', 'nilai_barang']));
            $itemFob = $this->toFloat($this->pick($brg, ['fob', 'cif', 'nilai_barang']));
            $itemCifIdr = $this->toFloat($this->pick($brg, ['cif_rupiah', 'cifrupiah']));
            $sumBarangCifRupiah += $itemCifIdr;

            $itemQty = $this->toFloat($this->pick($brg, ['jumlah_satuan', 'jumlahsatuan']));
            $itemSatuan = (string) ($this->pick($brg, ['kode_satuan', 'kode_satuan_barang']) ?? 'PCE');
            $itemJmlKem = (int) $this->toFloat($this->pick($brg, ['jumlah_kemasan', 'jumlahkemasan']));
            $itemKdKem = (string) ($this->pick($brg, ['kode_kemasan', 'kode_jenis_kemasan', 'kodejeniskemasan']) ?? ($jenisKemasan ?? 'PK'));
            $itemNetto = $this->toFloat($this->pick($brg, ['netto', 'berat_netto']));
            $itemBruto = $this->toFloat($this->pick($brg, ['bruto', 'berat_bruto']));
            $itemNegaraAsal = strtoupper((string) ($this->pick($brg, ['kode_negara_asal', 'kodenegaraasal', 'negara_asal']) ?? ($result['negara_mitra_luar_negeri'] ?? 'ID')));

            $barangRows[] = [
                'seri' => $seriInt,
                'item' => [
                    'nomor_urut' => $seriInt,
                    'uraian_barang' => $uraian !== '' ? $uraian : "Barang Seri {$seriInt}",
                    'kode_hs' => $cleanHs !== '' ? $cleanHs : $rawHs,
                    'negara_asal' => $itemNegaraAsal,
                    'jumlah_kemasan' => $itemJmlKem > 0 ? $itemJmlKem : (int) $itemQty,
                    'jenis_kemasan' => $itemKdKem,
                    'berat_netto' => $itemNetto,
                    'berat_bruto' => $itemBruto > 0 ? $itemBruto : $itemNetto,
                    'nilai_fob' => $kodeDokumen === '30' ? $itemFob : ($itemCif > 0 ? $itemCif : $itemFob),
                    'tarif_bm_persen' => $tarifBySeri[$seriKey]['BM'] ?? 0.0,
                    'tarif_ppn_persen' => $tarifBySeri[$seriKey]['PPN'] ?? 11.0,
                    'tarif_pph_persen' => $tarifBySeri[$seriKey]['PPH'] ?? 2.5,
                ],
                'payload' => [
                    'seriBarang' => $seriInt,
                    'posTarif' => $cleanHs !== '' ? $cleanHs : $rawHs,
                    'kodeBarang' => $this->pick($brg, ['kode_barang']),
                    'uraian' => $uraian !== '' ? $uraian : "Barang Seri {$seriInt}",
                    'merk' => $this->pick($brg, ['merek', 'merk']),
                    'tipe' => $this->pick($brg, ['tipe']),
                    'ukuran' => $this->pick($brg, ['ukuran']),
                    'spesifikasiLain' => $this->pick($brg, ['spesifikasi_lain']),
                    'kodeSatuanBarang' => $itemSatuan,
                    'jumlahSatuan' => $itemQty,
                    'kodeJenisKemasan' => $itemKdKem,
                    'jumlahKemasan' => $itemJmlKem,
                    'netto' => $itemNetto,
                    'bruto' => $itemBruto > 0 ? $itemBruto : $itemNetto,
                    'volume' => $this->toFloat($this->pick($brg, ['volume'])),
                    'cif' => $itemCif,
                    'cifRupiah' => $itemCifIdr,
                    'ndpbm' => $this->toFloat($this->pick($brg, ['ndpbm'])) ?: $ndpbm,
                    'fob' => $itemFob,
                    'asuransi' => $this->toFloat($this->pick($brg, ['asuransi'])),
                    'freight' => $this->toFloat($this->pick($brg, ['freight'])),
                    'hargaSatuan' => $this->toFloat($this->pick($brg, ['harga_satuan'])),
                    'nilaiBarang' => $this->toFloat($this->pick($brg, ['nilai_barang'])) ?: $itemCif,
                    'kodeKondisiBarang' => (string) ($this->pick($brg, ['kode_kondisi_barang']) ?? '1'),
                    'kodeNegaraAsal' => $itemNegaraAsal,
                    'pernyataanLartas' => (string) ($this->pick($brg, ['pernyataan_lartas']) ?? 'T'),
                    'seriIzin' => (int) $this->toFloat($this->pick($brg, ['seri_izin'])),
                    'metodePenentuanNilai' => $this->pick($brg, ['metode_penentuan_nilai']),
                    'barangTarif' => $barangTarifBySeri[$seriKey] ?? [],
                    'barangDokumen' => $barangDokumenBySeri[$seriKey] ?? [],
                ],
            ];
        }
        usort($barangRows, fn (array $a, array $b) => $a['seri'] <=> $b['seri']);
        $result['items'] = array_column($barangRows, 'item');
        $barangPayload = array_column($barangRows, 'payload');

        if ($result['total_nilai_idr'] <= 0 && $sumBarangCifRupiah > 0) {
            $result['total_nilai_idr'] = round($sumBarangCifRupiah, 2);
        } elseif ($result['total_nilai_idr'] <= 0 && $result['total_nilai'] > 0 && $ndpbm > 0) {
            $result['total_nilai_idr'] = round($result['total_nilai'] * $ndpbm, 2);
        }

        // PUNGUTAN & RESPON & BANKDEVISA & KOMPONENBIAYA
        $pungutanPayload = [];
        $totalPungutanDibayar = 0.0;
        foreach (($sheets['PUNGUTAN'] ?? []) as $pung) {
            $kdPungutan = strtoupper((string) ($this->pick($pung, ['kode_jenis_pungutan', 'kodejenispungutan']) ?? ''));
            if ($kdPungutan !== '') {
                $fasilitas = (string) ($this->pick($pung, ['kode_fasilitas_tarif', 'kodefasilitastarif']) ?? '1');
                $nilaiPungutan = $this->toFloat($this->pick($pung, ['nilai_pungutan', 'nilaipungutan']));
                $pungutanPayload[] = [
                    'kodeFasilitasTarif' => $fasilitas,
                    'kodeJenisPungutan' => $kdPungutan,
                    'nilaiPungutan' => $nilaiPungutan,
                    'npwpBilling' => $this->pick($pung, ['npwp_billing']),
                ];
                if ($nilaiPungutan > 0 && in_array(trim($fasilitas), ['', '1'], true)) {
                    $totalPungutanDibayar += $nilaiPungutan;
                }
            }
        }

        if ($totalPungutanDibayar <= 0) {
            foreach ($barangPayload as $bp) {
                foreach (($bp['barangTarif'] ?? []) as $bt) {
                    $nb = (float) ($bt['nilaiBayar'] ?? 0);
                    if ($nb > 0 && in_array((string) ($bt['kodeFasilitas'] ?? '1'), ['', '1'], true)) {
                        $totalPungutanDibayar += $nb;
                    }
                }
            }
        }

        $excelResponRows = [];
        foreach (($sheets['RESPON'] ?? []) as $rRow) {
            $kdResp = trim((string) ($this->pick($rRow, ['kode_respon', 'koderespon']) ?? ''));
            $noResp = trim((string) ($this->pick($rRow, ['nomor_respon', 'nomorrespon']) ?? ''));
            $tglResp = $this->normalizeDate($this->pick($rRow, ['tanggal_respon', 'tanggalrespon', 'waktu_respon', 'wakturespon']));
            $ketResp = trim((string) ($this->pick($rRow, ['keterangan', 'uraian_respon']) ?? ''));
            $pesanResp = trim((string) ($this->pick($rRow, ['pesan', 'catatan']) ?? ''));
            $kdBillRow = trim((string) ($this->pick($rRow, ['kode_billing', 'kodebilling', 'nomor_billing', 'nomorbilling']) ?? ''));
            $totBillRow = $this->toFloat($this->pick($rRow, ['total_billing', 'totalbilling', 'nilai_tagihan', 'nominal']));

            if ($kdResp === '' && $noResp === '' && $kdBillRow === '' && $pesanResp === '') {
                continue;
            }

            $item = array_filter([
                'kodeRespon' => $kdResp !== '' ? $kdResp : null,
                'nomorRespon' => $noResp !== '' ? $noResp : null,
                'tanggalRespon' => $tglResp,
                'waktuRespon' => trim((string) ($this->pick($rRow, ['waktu_respon', 'wakturespon']) ?? $tglResp ?? '')) ?: null,
                'keterangan' => $ketResp !== '' ? $ketResp : null,
                'pesan' => $pesanResp !== '' ? $pesanResp : null,
                'kodeBilling' => $kdBillRow !== '' ? $kdBillRow : null,
                'totalBilling' => $totBillRow > 0 ? $totBillRow : null,
            ], fn ($v) => $v !== null);

            $excelResponRows[] = $item;
        }

        $headerKodeBilling = $this->pick($header, ['kode_billing', 'kodebilling', 'nomor_billing', 'nomorbilling']);
        $headerBuktiBayar = $this->pick($header, ['nomor_bukti_bayar', 'nomorbuktibayar']);
        $headerTglBuktiBayar = $this->normalizeDate($this->pick($header, ['tanggal_bukti_bayar', 'tanggalbuktibayar']));

        if (!empty($excelResponRows) || $headerKodeBilling || $headerBuktiBayar) {
            $syntheticCeisa = array_filter([
                'nomorDaftar' => $result['nomor_daftar'],
                'tanggalDaftar' => $result['tanggal_daftar'],
                'kodeBilling' => $headerKodeBilling,
                'totalBilling' => $totalPungutanDibayar > 0 ? $totalPungutanDibayar : null,
                'dataRespon' => $excelResponRows,
            ], fn ($v) => $v !== null && $v !== []);

            $parsedResponMeta = CeisaDocumentSyncService::parseCeisaStatusResponse($syntheticCeisa, $kodeDokumen);
            $result['kode_billing'] = $parsedResponMeta['kode_billing'] ?: $headerKodeBilling;
            $result['total_billing'] = ($parsedResponMeta['total_billing'] ?? 0) > 0
                ? (float) $parsedResponMeta['total_billing']
                : ($totalPungutanDibayar > 0 ? round($totalPungutanDibayar, 2) : null);
            $result['tgl_jatuh_tempo_billing'] = $parsedResponMeta['tgl_jatuh_tempo_billing'] ?? null;
            $result['nomor_sppb_npe'] = $parsedResponMeta['nomor_sppb_npe'] ?? null;
            $result['tanggal_sppb_npe'] = $parsedResponMeta['tanggal_sppb_npe'] ?? null;
            $result['jalur'] = $parsedResponMeta['jalur'] ?? null;
            $result['status'] = !empty($headerBuktiBayar) && ($parsedResponMeta['status'] ?? 'SUBMITTED') === 'SUBMITTED'
                ? 'PAID'
                : ($parsedResponMeta['status'] ?? 'SUBMITTED');
            $result['status_billing'] = (!empty($headerBuktiBayar) || !empty($headerTglBuktiBayar))
                ? 'PAID'
                : ($parsedResponMeta['status_billing'] ?? 'UNPAID');
            $result['status_description'] = $parsedResponMeta['status_description'] ?? null;
            if (!empty($excelResponRows)) {
                $result['last_response'] = [
                    'dataRespon' => $excelResponRows,
                    'status' => 'Success',
                    'message' => 'Diimpor dari sheet RESPON Excel CEISA',
                ];
            }
        } elseif ($totalPungutanDibayar > 0) {
            $result['total_billing'] = round($totalPungutanDibayar, 2);
        }

        $bankDevisaPayload = [];
        foreach (($sheets['BANKDEVISA'] ?? []) as $bkIdx => $bk) {
            $kdBank = (string) ($this->pick($bk, ['kode', 'kode_bank']) ?? '');
            if ($kdBank !== '') {
                $bankDevisaPayload[] = [
                    'seriBank' => (int) $this->toFloat($this->pick($bk, ['seri']) ?? ($bkIdx + 1)),
                    'kodeBank' => $kdBank,
                    'namaBank' => $this->pick($bk, ['nama', 'nama_bank']),
                ];
            }
        }

        $kotaTtd = trim((string) ($this->pick($header, ['kota_pernyataan', 'kota_ttd']) ?? 'JAKARTA')) ?: 'JAKARTA';
        $tanggalTtd = $this->normalizeDate($this->pick($header, ['tanggal_pernyataan', 'tanggal_ttd'])) ?? now()->toDateString();
        $namaTtd = trim((string) ($this->pick($header, ['nama_pernyataan', 'nama_ttd']) ?? ''));
        $jabatanTtd = trim((string) ($this->pick($header, ['jabatan_pernyataan', 'jabatan_ttd']) ?? 'KUASA PENGUSAHA / PPJK')) ?: 'KUASA PENGUSAHA / PPJK';

        $headerPayload = array_filter([
            'nomorAju' => $result['nomor_aju'],
            'kodeDokumen' => $kodeDokumen,
            'kodeKantor' => $kodeKantor ?: config('ceisa.company.default_kode_kantor', '040300'),
            'nomorDaftar' => $result['nomor_daftar'],
            'tanggalDaftar' => $result['tanggal_daftar'],
            'kodeJenisImpor' => (string) ($this->pick($header, ['kode_jenis_impor']) ?? '1'),
            'kodeJenisEkspor' => $this->pick($header, ['kode_jenis_ekspor']),
            'kodeJenisProsedur' => (string) ($this->pick($header, ['kode_jenis_prosedur']) ?? '1'),
            'kodeCaraDagang' => $this->pick($header, ['kode_cara_dagang']),
            'kodeCaraBayar' => (string) ($this->pick($header, ['kode_cara_bayar']) ?? '1'),
            'kodeTutupPu' => $kodeTutupPu,
            'kodeNegaraTujuan' => $this->pick($header, ['kode_negara_tujuan']) ?? ($result['negara_mitra_luar_negeri'] ?? null),
            'kodeValuta' => $valuta,
            'ndpbm' => $ndpbm,
            'ndbm' => $ndpbm,
            'cif' => $cif,
            'cifRupiah' => $result['total_nilai_idr'],
            'fob' => $fob,
            'freight' => $freight,
            'asuransi' => $asuransi,
            'bruto' => $bruto,
            'netto' => $netto,
            'volume' => $volume,
            'kodePelMuat' => $pelMuat,
            'kodePelTujuan' => $pelTujuan,
            'kodePelBongkar' => $pelBongkar,
            'kodePelTransit' => $pelTransit,
            'kodePelEkspor' => $pelEkspor,
            'nomorBc11' => $nomorBc11,
            'tanggalBc11' => $tanggalBc11,
            'posBc11' => $posBc11,
            'subposBc11' => $subposBc11,
            'kodeTps' => $kodeTps,
            'tanggalTiba' => $tanggalTiba,
        ], fn ($v) => $v !== null && $v !== '');

        $result['raw_payload'] = [
            '_source' => 'CEISA_PULL',
            'asalData' => 'S',
            'disclaimer' => '1',
            'nomorAju' => $result['nomor_aju'],
            'kodeDokumen' => $kodeDokumen,
            'header' => $headerPayload,
            'kodeKantor' => $kodeKantor ?: config('ceisa.company.default_kode_kantor', '040300'),
            'nomorDaftar' => $result['nomor_daftar'],
            'tanggalDaftar' => $result['tanggal_daftar'],
            'kodeJenisImpor' => (string) ($this->pick($header, ['kode_jenis_impor']) ?? '1'),
            'kodeJenisEkspor' => $this->pick($header, ['kode_jenis_ekspor']),
            'kodeJenisProsedur' => (string) ($this->pick($header, ['kode_jenis_prosedur']) ?? '1'),
            'kodeCaraDagang' => $this->pick($header, ['kode_cara_dagang']),
            'kodeCaraBayar' => (string) ($this->pick($header, ['kode_cara_bayar']) ?? '1'),
            'kodeTutupPu' => $kodeTutupPu,
            'kodeNegaraTujuan' => $this->pick($header, ['kode_negara_tujuan']) ?? ($result['negara_mitra_luar_negeri'] ?? null),
            'kodeAsuransi' => strtoupper((string) ($this->pick($header, ['kode_asuransi']) ?? 'LN')),
            'kodeIncoterm' => strtoupper((string) ($this->pick($header, ['kode_incoterm']) ?? 'CIF')),
            'kodeJenisNilai' => strtoupper((string) ($this->pick($header, ['kode_jenis_nilai']) ?? 'LAI')),
            'flagVd' => strtoupper((string) ($this->pick($header, ['flag_vd']) ?? 'T')),
            'kodeValuta' => $valuta,
            'ndpbm' => $ndpbm,
            'ndbm' => $ndpbm,
            'cif' => $cif,
            'cifRupiah' => $result['total_nilai_idr'],
            'fob' => $fob,
            'freight' => $freight,
            'asuransi' => $asuransi,
            'nilaiBarang' => $this->toFloat($this->pick($header, ['nilai_barang'])) ?: $cif,
            'nilaiIncoterm' => $this->toFloat($this->pick($header, ['nilai_incoterm'])),
            'biayaTambahan' => $this->toFloat($this->pick($header, ['biaya_tambahan'])),
            'biayaPengurang' => $this->toFloat($this->pick($header, ['biaya_pengurang'])),
            'vd' => $this->toFloat($this->pick($header, ['vd'])),
            'bruto' => $bruto,
            'netto' => $netto,
            'volume' => $volume,
            'kodePelMuat' => $pelMuat,
            'pelabuhanMuat' => $pelMuat,
            'kodePelTujuan' => $pelTujuan,
            'pelabuhanTujuan' => $pelTujuan,
            'kodePelBongkar' => $pelBongkar,
            'pelabuhanBongkar' => $pelBongkar,
            'kodePelTransit' => $pelTransit,
            'kodePelEkspor' => $pelEkspor,
            'nomorBc11' => $nomorBc11,
            'tanggalBc11' => $tanggalBc11,
            'posBc11' => $posBc11,
            'subposBc11' => $subposBc11,
            'kodeTps' => $kodeTps,
            'tanggalTiba' => $tanggalTiba,
            'kotaTtd' => $kotaTtd,
            'tanggalTtd' => $tanggalTtd,
            'namaTtd' => $namaTtd,
            'jabatanTtd' => $jabatanTtd,
            'entitas' => $entitasPayload,
            'dokumen' => $dokumenPayload,
            'pengangkut' => $pengangkutPayload,
            'kemasan' => $kemasanPayload,
            'kontainer' => $kontainerPayload,
            'jumlahKontainer' => count($kontainerPayload),
            'barang' => $barangPayload,
            'pungutan' => $pungutanPayload,
            'bankDevisa' => $bankDevisaPayload,
            'komponenBiaya' => $sheets['KOMPONENBIAYA'] ?? [],
        ];

        return $result;
    }

    /**
     * Parse PDF Cetak Formulir PIB (BC 2.0) / PEB (BC 3.0) Portal CEISA 4.0
     */
    protected function parsePdfFile(string $path): array
    {
        $parser = new PdfParser();
        $pdf = $parser->parseFile($path);
        $text = $pdf->getText();

        $nomorAju = null;
        if (preg_match('/\b(\d{6}[A-Za-z0-9]{6}\d{14}|\d{6}-\d{6}-\d{8}-\d{6})\b/', $text, $m)) {
            $nomorAju = str_replace('-', '', $m[1]);
        }

        $npwp = null;
        if (preg_match('/\b(\d{2}\.\d{3}\.\d{3}\.\d-\d{3}\.\d{3}|\d{15,16})\b/', $text, $m)) {
            $npwp = preg_replace('/[^0-9]/', '', $m[1]);
        }

        $namaPerusahaan = null;
        if (preg_match('/(?:Importir|Eksportir|Nama)\s*[:\-]\s*(PT\.?\s*[A-Z0-9\s\.,\-]{3,60})/i', $text, $m)) {
            $namaPerusahaan = trim(preg_replace('/\s+/', ' ', $m[1]));
        }

        $kontainer = [];
        if (preg_match_all('/\b([A-Z]{4}\d{7})\b/', $text, $mc)) {
            $kontainer = array_values(array_unique($mc[1]));
        }

        $items = [];
        if (preg_match_all('/\b(\d{4}\.\d{2}\.\d{2})\b\s*([^\n]{5,120})/', $text, $mh, PREG_SET_ORDER)) {
            foreach ($mh as $idx => $match) {
                $items[] = [
                    'nomor_urut' => $idx + 1,
                    'kode_hs' => $match[1],
                    'uraian_barang' => trim($match[2]),
                ];
            }
        }

        return [
            'nomor_aju' => $nomorAju,
            'nama_perusahaan_lokal' => $namaPerusahaan,
            'npwp_perusahaan_lokal' => $npwp,
            'nomor_kontainer' => $kontainer,
            'total_kontainer' => count($kontainer),
            'items' => $items,
            'raw_payload' => ['pdf_text_excerpt' => mb_substr($text, 0, 5000)],
        ];
    }

    protected function sheetToAssoc(array $rows): array
    {
        if (count($rows) < 2) {
            return [];
        }
        $headers = array_map(function ($h) {
            return strtolower(trim((string) preg_replace('/[^a-zA-Z0-9]+/', '_', (string) $h), '_'));
        }, $rows[0]);

        $out = [];
        for ($i = 1; $i < count($rows); $i++) {
            $row = $rows[$i];
            if (!array_filter($row, fn ($v) => $v !== null && trim((string) $v) !== '')) {
                continue;
            }
            $assoc = [];
            foreach ($headers as $colIdx => $key) {
                if ($key !== '') {
                    if (!array_key_exists($key, $assoc) || $assoc[$key] === null || trim((string) $assoc[$key]) === '') {
                $assoc[$key] = $row[$colIdx] ?? null;
            }
                }
            }
            $out[] = $assoc;
        }
        return $out;
    }

    protected function pick(array $row, array $keys): mixed
    {
        foreach ($keys as $k) {
            if (array_key_exists($k, $row) && $row[$k] !== null && trim((string) $row[$k]) !== '') {
                return trim((string) $row[$k]);
            }
        }
        return null;
    }

    protected function toFloat(mixed $val): float
    {
        if ($val === null || $val === '') {
            return 0.0;
        }
        if (is_numeric($val)) {
            return (float) $val;
        }
        $clean = str_replace([',', ' '], '', (string) $val);
        return is_numeric($clean) ? (float) $clean : 0.0;
    }

    protected function normalizeDate(mixed $value): ?string
    {
        if (!$value || trim((string) $value) === '') {
            return null;
        }
        $trimmed = trim((string) $value);
        try {
            if (is_numeric($trimmed) && (float) $trimmed > 20000 && (float) $trimmed < 90000) {
                return \PhpOffice\PhpSpreadsheet\Shared\Date::excelToDateTimeObject((float) $trimmed)->format('Y-m-d');
            }
            if (preg_match('/^\d{2}-\d{2}-\d{4}$/', $trimmed)) {
                return Carbon::createFromFormat('d-m-Y', $trimmed)->format('Y-m-d');
            }
            return Carbon::parse($trimmed)->format('Y-m-d');
        } catch (\Throwable) {
            return null;
        }
    }

    protected function formatHsCode(string $raw): string
    {
        $digits = preg_replace('/[^0-9]/', '', $raw);
        if (strlen($digits) === 8) {
            return substr($digits, 0, 4) . '.' . substr($digits, 4, 2) . '.' . substr($digits, 6, 2);
        }
        return trim($raw) !== '' ? trim($raw) : '0000.00.00';
    }
}

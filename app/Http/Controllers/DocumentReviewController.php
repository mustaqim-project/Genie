<?php

namespace App\Http\Controllers;

use App\Models\DocumentReviewComment;
use App\Models\EmailAccount;
use App\Models\HsCode;
use App\Models\Shipment;
use App\Models\ShipmentEvent;
use App\Models\ShipmentItem;
use App\Services\Email\EmailCenterService;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\IOFactory;

class DocumentReviewController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:document.view', only: ['show']),
            new Middleware('permission:document.create|document.edit|document.verify|document.approve', only: [
                'storeComment',
                'resolveComment',
                'toggleChecklist',
                'createRevision',
                'sendReviewEmail',
                'importPackingListExcel',
                'markChecked',
            ]),
            new Middleware('permission:document.approve|workflow.rollback_stage', only: ['approve']),
        ];
    }

    /**
     * Build shared top-to-bottom PIB/PEB structure split Left (Sisi Kiri) & Right (Sisi Kanan)
     * for both Internal Review Workspace and Customer Portal Review Tab.
     */
    public static function buildStructuredDraft(Shipment $shipment): array
    {
        $shipment->loadMissing(['client', 'shippingVendor', 'ceisaDocument', 'items', 'documents', 'itemCustomsDocuments', 'reviewComments']);
        $ceisa = $shipment->ceisaDocument;
        $raw = is_array($ceisa?->raw_payload) ? $ceisa->raw_payload : [];
        $taxes = $shipment->estimated_taxes ?? ['kurs' => 15850, 'cif_idr' => 0, 'bea_masuk' => 0, 'ppn' => 0, 'pph' => 0, 'total_billing' => 0];
        $isExport = $shipment->is_export;
        $docKind = $isExport ? 'PEB' : 'PIB';

        $previewData = self::buildWizardAlignedPreviewData($shipment, $ceisa, $raw, $taxes, $isExport);

        $sections = [
            [
                'key' => 'header',
                'order' => 1,
                'title' => "1. Header Pemberitahuan ({$docKind})",
                'left_title' => 'Identitas Pengajuan',
                'left_fields' => [
                    ['label' => 'Nomor Pengajuan (AJU)', 'value' => $previewData['nomor_aju']],
                    ['label' => 'Nomor Proyek GENIE', 'value' => $shipment->project_no ?? '-'],
                    ['label' => 'Kantor Pabean', 'value' => $previewData['header']['kantor_label']],
                    ['label' => 'Jenis Dokumen', 'value' => $isExport ? 'BC 3.0 - Pemberitahuan Ekspor Barang (PEB)' : 'BC 2.0 - Pemberitahuan Impor Barang (PIB)'],
                ],
                'right_title' => 'Status & Prosedur',
                'right_fields' => [
                    ['label' => 'No. Pendaftaran / Nopen', 'value' => $previewData['nomor_daftar'] !== '-' ? $previewData['nomor_daftar'] : 'Belum Terdaftar'],
                    ['label' => 'Revisi Draft ke', 'value' => 'Rev-' . (int) ($shipment->doc_review_revision ?? 1)],
                    ['label' => 'Status Review', 'value' => $shipment->doc_review_status ?? 'PENDING'],
                    ['label' => 'Status CEISA', 'value' => $ceisa?->status ?? $shipment->status_tahap ?? 'DRAFT'],
                ],
            ],
            [
                'key' => 'parties',
                'order' => 2,
                'title' => '2. Para Pihak (Importir/Eksportir, Pemasok, PPJK)',
                'left_title' => ($isExport ? 'Eksportir / Pemilik Barang' : 'Importir / Pemilik Barang'),
                'left_fields' => [
                    ['label' => 'Nama Perusahaan', 'value' => $isExport ? $previewData['entitas']['eksportir_nama'] : $previewData['entitas']['importir_nama']],
                    ['label' => 'NPWP', 'value' => $isExport ? $previewData['entitas']['eksportir_npwp'] : $previewData['entitas']['importir_npwp']],
                    ['label' => 'Alamat', 'value' => $isExport ? $previewData['entitas']['eksportir_alamat'] : $previewData['entitas']['importir_alamat']],
                ],
                'right_title' => 'Pemasok / Pembeli & PPJK',
                'right_fields' => [
                    ['label' => $isExport ? 'Pembeli (Buyer)' : 'Pengirim / Pemasok (Shipper)', 'value' => $isExport ? $previewData['entitas']['buyer_nama'] : $previewData['entitas']['supplier_nama']],
                    ['label' => 'PPJK Pelaksana', 'value' => $previewData['entitas']['ppjk_nama'] ?: 'PT AGUNG TRANS SOLUSINDO'],
                    ['label' => 'PIC Klien / Email', 'value' => trim(($shipment->client?->pic_name ?? '-') . ' (' . ($shipment->client?->email ?? '-') . ')')],
                ],
            ],
            [
                'key' => 'transport',
                'order' => 3,
                'title' => '3. Sarana Pengangkut, Manifest & Kemasan',
                'left_title' => 'Kapal, Voyage & Dokumen Angkut',
                'left_fields' => [
                    ['label' => 'Nama Kapal / Pesawat', 'value' => $previewData['pengangkut']['nama_sarana_pengangkut'] ?: '-'],
                    ['label' => 'Voyage / Flight No', 'value' => $previewData['pengangkut']['nomor_voyage'] ?: '-'],
                    ['label' => 'No. B/L atau AWB', 'value' => $shipment->nomor_bl_awb ?? '-'],
                    ['label' => 'Tanggal B/L / ETA', 'value' => ($shipment->tgl_bl_awb?->format('d/m/Y') ?? '-') . ' / ' . ($isExport ? 'ETD: ' . ($previewData['pengangkut']['tanggal_ekspor'] ?: '-') : 'ETA: ' . ($previewData['pengangkut']['tanggal_tiba'] ?: '-'))],
                ],
                'right_title' => 'Pelabuhan, Kontainer & Manifest',
                'right_fields' => [
                    ['label' => 'Pelabuhan Muat -> Tujuan', 'value' => ($previewData['pengangkut']['pelabuhan_muat'] ?: '-') . ' -> ' . ($previewData['pengangkut']['pelabuhan_bongkar'] ?: '-')],
                    ['label' => 'Kontainer', 'value' => count($previewData['kontainer']) > 0 ? count($previewData['kontainer']) . ' Kontainer' : '-'],
                    ['label' => 'Total Kemasan', 'value' => number_format((int) collect($previewData['kemasan'])->sum('jumlah')) . ' ' . ($previewData['kemasan'][0]['jenis'] ?? 'PKG')],
                    ['label' => 'TPS / Gudang Timbun', 'value' => $previewData['pengangkut']['kode_tps'] ?: '-'],
                ],
            ],
            [
                'key' => 'valuation',
                'order' => 4,
                'title' => '4. Nilai Pabean, Kurs & Berat Total',
                'left_title' => 'Valuta, Kurs NDPBM & Nilai FOB',
                'left_fields' => [
                    ['label' => 'Kode Valuta', 'value' => $previewData['transaksi']['kode_valuta']],
                    ['label' => 'Kurs NDPBM', 'value' => 'Rp ' . number_format((float) $previewData['transaksi']['ndbm_kurs'], 2, ',', '.')],
                    ['label' => 'Total Nilai FOB', 'value' => number_format((float) $previewData['transaksi']['fob'], 2, ',', '.')],
                ],
                'right_title' => 'Nilai Rupiah, Bruto & Netto',
                'right_fields' => [
                    ['label' => $isExport ? 'Total FOB (IDR)' : 'Nilai Pabean CIF (IDR)', 'value' => 'Rp ' . number_format((float) ($isExport ? $previewData['transaksi']['fob_idr'] : $previewData['transaksi']['cif_idr']), 0, ',', '.')],
                    ['label' => 'Berat Kotor (Bruto)', 'value' => number_format((float) $previewData['transaksi']['bruto'], 2, ',', '.') . ' Kg'],
                    ['label' => 'Berat Bersih (Netto)', 'value' => number_format((float) $previewData['transaksi']['netto'], 2, ',', '.') . ' Kg'],
                ],
            ],
        ];

        $commentsBySlot = [];
        foreach ($shipment->reviewComments as $c) {
            $slotKey = $c->section_key . '|' . $c->side . '|' . ($c->shipment_item_id ?? 'section');
            $commentsBySlot[$slotKey][] = $c;
        }

        $mainChecklistItems = $isExport
            ? [
                ['key' => 'kantor_jenis', 'label' => 'Header, Skema & Jenis Ekspor', 'section' => 'header', 'side' => 'right', 'item_id' => '', 'margin' => 'right'],
                ['key' => 'eksportir', 'label' => '1. Eksportir & 3. Pemilik', 'section' => 'parties', 'side' => 'left', 'item_id' => '', 'margin' => 'left'],
                ['key' => 'pembeli', 'label' => '2. Penerima / Buyer & 4. PPJK', 'section' => 'parties', 'side' => 'right', 'item_id' => '', 'margin' => 'right'],
                ['key' => 'pengangkutan', 'label' => 'B. Pengangkutan, Pelabuhan & PKB', 'section' => 'transport', 'side' => 'right', 'item_id' => '', 'margin' => 'right'],
                ['key' => 'dokumen_pelengkap', 'label' => 'C. Dokumen Pelengkap Ekspor', 'section' => 'transport', 'side' => 'left', 'item_id' => '', 'margin' => 'left'],
                ['key' => 'nilai', 'label' => 'D. Transaksi Ekspor & Bank DHE', 'section' => 'valuation', 'side' => 'right', 'item_id' => '', 'margin' => 'right'],
                ['key' => 'kemasan_berat', 'label' => 'Kemasan & Peti Kemas', 'section' => 'transport', 'side' => 'left', 'item_id' => '', 'margin' => 'left'],
                ['key' => 'pungutan', 'label' => 'F. Pernyataan & Bea Keluar', 'section' => 'summary', 'side' => 'left', 'item_id' => '', 'margin' => 'left'],
            ]
            : [
                ['key' => 'kantor_jenis', 'label' => 'Header, Skema & Kantor Pabean', 'section' => 'header', 'side' => 'right', 'item_id' => '', 'margin' => 'right'],
                ['key' => 'pengirim', 'label' => '1. Pengirim & 2. Penjual', 'section' => 'parties', 'side' => 'left', 'item_id' => '', 'margin' => 'left'],
                ['key' => 'importir', 'label' => '3. Importir, 4. Pemilik & 5. PPJK', 'section' => 'parties', 'side' => 'left', 'item_id' => '', 'margin' => 'left'],
                ['key' => 'pengangkutan', 'label' => 'Pengangkutan, BC 1.1 & Pelabuhan', 'section' => 'transport', 'side' => 'right', 'item_id' => '', 'margin' => 'right'],
                ['key' => 'dokumen_pelengkap', 'label' => 'Dokumen Pelengkap Pabean', 'section' => 'transport', 'side' => 'left', 'item_id' => '', 'margin' => 'left'],
                ['key' => 'nilai', 'label' => 'Nilai Pabean, Valuta & Berat', 'section' => 'valuation', 'side' => 'right', 'item_id' => '', 'margin' => 'right'],
                ['key' => 'kemasan_berat', 'label' => 'Kemasan & Peti Kemas', 'section' => 'transport', 'side' => 'left', 'item_id' => '', 'margin' => 'left'],
                ['key' => 'pungutan', 'label' => 'Data Pungutan (BM & PDRI)', 'section' => 'summary', 'side' => 'left', 'item_id' => '', 'margin' => 'left'],
                ['key' => 'pernyataan', 'label' => 'E. Pernyataan & Pengesahan', 'section' => 'summary', 'side' => 'right', 'item_id' => '', 'margin' => 'right'],
            ];

        $itemChecklist = [];
        foreach ($previewData['barang'] as $idx => $bRow) {
            $itemTitle = Str::limit(trim((string) ($bRow['uraian'] ?: $bRow['hs_code'])), 24);
            $itemChecklist[] = [
                'key' => $bRow['checklist_key'],
                'label' => 'Barang ' . ($idx + 1) . ($itemTitle !== '' ? ' - ' . $itemTitle : ''),
                'section' => 'items',
                'side' => 'right',
                'item_id' => (string) ($bRow['shipment_item_id'] ?? ''),
                'margin' => 'right',
            ];
        }

        $attachmentChecklist = [
            [
                'key' => 'lampiran',
                'label' => 'Daftar dokumen lampiran',
                'section' => 'summary',
                'side' => 'right',
                'item_id' => '',
                'margin' => 'right',
            ],
        ];

        $checklistGroups = [
            ['group' => 'HALAMAN 1 - DATA UTAMA', 'items' => $mainChecklistItems],
            ['group' => 'BARANG (' . count($previewData['barang']) . ' POS)', 'items' => $itemChecklist],
            ['group' => 'LAMPIRAN', 'items' => $attachmentChecklist],
        ];

        return [
            'docKind' => $docKind,
            'isExport' => $isExport,
            'sections' => $sections,
            'taxes' => $taxes,
            'commentsBySlot' => $commentsBySlot,
            'checklistGroups' => $checklistGroups,
            'checklistState' => is_array($shipment->doc_review_checklist) ? $shipment->doc_review_checklist : [],
            'previewData' => $previewData,
        ];
    }

    /**
     * Normalisasi data PIB (BC 2.0) / PEB (BC 3.0) agar 100% selaras dengan
     * tampilan & state wizard pada /bc-20/{id}/edit dan /bc-30/{id}/edit.
     */
    protected static function buildWizardAlignedPreviewData(
        Shipment $shipment,
        ?\App\Models\CeisaDocument $ceisa,
        array $raw,
        array $taxes,
        bool $isExport
    ): array {
        $header = is_array($raw['header'] ?? null) ? $raw['header'] : [];
        $entitasByKode = collect($raw['entitas'] ?? [])->keyBy('kodeEntitas');
        $angkut = is_array($raw['pengangkut'][0] ?? null) ? $raw['pengangkut'][0] : [];
        $kesiapan = is_array($raw['kesiapanBarang'][0] ?? null) ? $raw['kesiapanBarang'][0] : [];
        $bankDevisa = is_array($raw['bankDevisa'][0] ?? null) ? $raw['bankDevisa'][0] : [];
        $client = $shipment->client;
        $company = \App\Support\CompanyProfile::get();

        // Reference lookup maps matching BC20Controller & BC30Controller
        $kantorList = \App\Models\CeisaReference::options('kantor_pabean') ?: config('ceisa.kantor_pabean', []);
        $pelabuhanLabels = \App\Models\CeisaReference::labeledOptions('pelabuhan', [
            'IDTPP' => 'IDTPP - Tanjung Priok, Jakarta (Sea)',
            'IDJKT' => 'IDJKT - Jakarta, Indonesia',
            'IDSUB' => 'IDSUB - Tanjung Perak, Surabaya',
            'IDSRG' => 'IDSRG - Tanjung Emas, Semarang',
            'IDBLW' => 'IDBLW - Belawan, Medan',
            'IDCGK' => 'IDCGK - Bandara Soekarno-Hatta',
            'CNSHA' => 'CNSHA - Shanghai, China',
            'CNNGB' => 'CNNGB - Ningbo, China',
            'CNYTN' => 'CNYTN - Yantian (Shenzhen), China',
            'CNCAN' => 'CNCAN - Guangzhou, China',
            'SGSIN' => 'SGSIN - Singapore',
            'MYPKG' => 'MYPKG - Port Klang, Malaysia',
            'HKHKG' => 'HKHKG - Hong Kong',
        ]);
        $pibJenisLabels = \App\Models\CeisaReference::labeledOptions('pib_jenis', ['1' => '1 - BIASA', '2' => '2 - BERKALA']);
        $jenisImporLabels = \App\Models\CeisaReference::labeledOptions('jenis_impor', [
            '1' => '1 - UNTUK DIPAKAI',
            '2' => '2 - SEMENTARA',
            '5' => '5 - PELAYANAN SEGERA',
            '6' => '6 - VOORUITSLAG',
            '9' => '9 - GABUNGAN',
        ]);
        $caraBayarImpLabels = \App\Models\CeisaReference::labeledOptions('cara_bayar', [
            '1' => '1 - BIASA/TUNAI',
            '2' => '2 - BERKALA',
            '3' => '3 - DENGAN JAMINAN',
            '9' => '9 - LAINNYA',
        ]);
        $jenisEksporLabels = \App\Models\CeisaReference::labeledOptions('jenis_ekspor', [
            '1' => '1 - Ekspor Biasa',
            '2' => '2 - Ekspor Terikat Fasilitas (KITE/KB)',
            '3' => '3 - Ekspor Kembali (Re-Ekspor)',
            '4' => '4 - Ekspor Komoditas Khusus',
        ]);
        $kategoriEksporLabels = \App\Models\CeisaReference::labeledOptions('kategori_ekspor', [
            '1' => '1 - Umum (General Cargo)',
            '2' => '2 - Barang Curah (Bulk Cargo)',
            '3' => '3 - Minyak & Gas (Oil & Gas)',
            '4' => '4 - Hasil Perikanan & Pertanian',
        ]);
        $caraDagangLabels = \App\Models\CeisaReference::labeledOptions('cara_dagang', [
            '1' => '1 - Biasa / Normal',
            '2' => '2 - Imbal Dagang (Barter/Counter Trade)',
            '3' => '3 - Konsinyasi (Consignment)',
            '4' => '4 - Maklon / Subkontrak (Toll Manufacturing)',
            '9' => '9 - Lainnya',
        ]);
        $caraBayarExpLabels = [
            '1' => '1 - Pembayaran Kemudian (Open Account)',
            '2' => '2 - Letter of Credit (L/C)',
            '3' => '3 - Pembayaran Dimuka (Advance Payment)',
            '4' => '4 - Collection / Dokumen Penagihan',
            '9' => '9 - Lainnya',
        ];
        $caraAngkutLabels = \App\Models\CeisaReference::labeledOptions('cara_angkut', [
            '1' => '1 - LAUT',
            '2' => '2 - KERETA API',
            '3' => '3 - DARAT',
            '4' => '4 - UDARA',
            '5' => '5 - POS',
            '6' => '6 - MULTIMODA',
            '7' => '7 - INSTALASI / PIPA',
            '8' => '8 - PERAIRAN',
            '9' => '9 - LAINNYA',
        ]);
        $fasilitasTarifLabels = \App\Models\CeisaReference::options('fasilitas_tarif') ?: [
            '1' => 'Dibayar',
            '2' => 'Ditanggung Pem.',
            '4' => 'Ditunda',
            '5' => 'Tidak Dipungut',
            '6' => 'Dibebaskan',
            '7' => 'Sudah Dilunasi',
        ];
        $docNameMap = array_map('strtoupper', \App\Models\CeisaReference::dokumenNameMap());

        $nomorAju = $ceisa?->nomor_aju ?: ($raw['nomorAju'] ?? 'DRAFT-' . $shipment->project_no);
        $nomorDaftar = $ceisa?->nomor_daftar ?: ($raw['nomorDaftar'] ?? '-');
        $tanggalDaftar = $ceisa?->tanggal_daftar
            ? $ceisa->tanggal_daftar->format('d-m-Y')
            : (!empty($raw['tanggalDaftar']) && strtotime((string) $raw['tanggalDaftar']) ? date('d-m-Y', strtotime((string) $raw['tanggalDaftar'])) : '-');

        $kodeKantor = (string) ($ceisa?->kode_kantor ?: ($raw['kodeKantor'] ?? '040300'));
        $namaKantor = (string) ($kantorList[$kodeKantor] ?? ($ceisa?->nama_kantor ?: 'KPU BEA DAN CUKAI TIPE A TANJUNG PRIOK'));
        $kantorLabel = $kodeKantor . ' - ' . strtoupper($namaKantor);

        // Header & Skema Aktif (identik dengan bc20 & bc30 _pdf_editable_preview)
        $kodeJenisProsedur = (string) ($raw['kodeJenisProsedur'] ?? '1');
        $kodeJenisImpor = (string) ($raw['kodeJenisImpor'] ?? '1');
        $kodeCaraBayar = (string) ($raw['kodeCaraBayar'] ?? '1');
        $kodeTutupPu = (string) ($raw['kodeTutupPu'] ?? '11');
        $kodeJenisNilai = (string) ($raw['kodeJenisNilai'] ?? ($isExport ? '' : 'NTR'));
        $flagVd = (string) ($raw['flagVd'] ?? 'T');

        $kodeJenisEkspor = (string) ($raw['kodeJenisEkspor'] ?? '1');
        $kodeKategoriEkspor = (string) ($raw['kodeKategoriEkspor'] ?? '1');
        $kodeCaraDagang = (string) ($raw['kodeCaraDagang'] ?? '1');
        $flagCurah = (string) ($raw['flagCurah'] ?? '2');
        $flagMigas = (string) ($raw['flagMigas'] ?? '2');
        $flagBarkir = (string) ($raw['flagBarkir'] ?? 'T');
        $detectedSchemaLabel = trim((string) ($raw['detectedSchemaLabel'] ?? ''));

        if ($isExport) {
            $skemaSummary = (['1' => 'Ekspor Biasa', '2' => 'Terikat (KITE/KB)', '3' => 'Re-Ekspor', '4' => 'Komoditas Khusus'][$kodeJenisEkspor] ?? 'Ekspor Biasa')
                . ' • Kategori: ' . (['1' => 'Umum', '2' => 'Curah/BK', '3' => 'Migas', '4' => 'Perikanan/Pertanian'][$kodeKategoriEkspor] ?? 'Umum')
                . ($flagCurah === '1' ? ' • Curah' : '')
                . ($flagMigas === '1' ? ' • Migas' : '')
                . ($flagBarkir === 'Y' ? ' • Barang Kiriman' : '');
        } else {
            $skemaSummary = (['1' => 'Biasa', '2' => 'Berkala'][$kodeJenisProsedur] ?? 'Biasa')
                . ' • ' . (['1' => 'Untuk Dipakai', '2' => 'Impor Sementara', '5' => 'Pelayanan Segera', '6' => 'Vooruitslag', '9' => 'Gabungan'][$kodeJenisImpor] ?? 'Untuk Dipakai')
                . ' • ' . (['11' => 'BC 1.1', '12' => 'BC 1.2', '14' => 'BC 1.4'][$kodeTutupPu] ?? 'BC 1.1')
                . ' • Nilai ' . ($kodeJenisNilai ?: 'NTR');
        }

        // Entitas
        $eImp = $entitasByKode->get('1', []);
        $eEksp = $entitasByKode->get('2', []);
        $ePpjk = $entitasByKode->get('4', []);
        $eBuyer = $entitasByKode->get('6', $entitasByKode->get('8', []));
        $ePemilik = $entitasByKode->get('7', []);
        $ePengirim = $entitasByKode->get('9', []);
        $ePenjual = $entitasByKode->get('10', []);

        $localNama = (string) ($client?->nama_perusahaan ?? $client?->name ?? ($ceisa?->nama_perusahaan_lokal ?: '-'));
        $localNpwp = (string) ($client?->npwp ?? ($ceisa?->npwp_perusahaan_lokal ?: '-'));
        $localNib = (string) ($client?->nib ?? '-');
        $localAlamat = (string) ($client?->alamat ?? $client?->address ?? '-');

        $entitas = [
            'supplier_nama' => (string) ($ePengirim['namaEntitas'] ?? ($ceisa?->nama_mitra_luar_negeri ?: ($shipment->shippingVendor?->name ?? '-'))),
            'supplier_negara' => strtoupper((string) ($ePengirim['kodeNegara'] ?? ($ceisa?->negara_mitra_luar_negeri ?: '-'))),
            'supplier_alamat' => (string) ($ePengirim['alamatEntitas'] ?? '-'),
            'seller_nama' => (string) ($ePenjual['namaEntitas'] ?? ($ePengirim['namaEntitas'] ?? ($ceisa?->nama_mitra_luar_negeri ?: '-'))),
            'seller_negara' => strtoupper((string) ($ePenjual['kodeNegara'] ?? ($ePengirim['kodeNegara'] ?? ($ceisa?->negara_mitra_luar_negeri ?: '-')))),
            'seller_alamat' => (string) ($ePenjual['alamatEntitas'] ?? ($ePengirim['alamatEntitas'] ?? '-')),
            'importir_npwp' => (string) ($eImp['nomorIdentitas'] ?? $localNpwp),
            'importir_nib' => (string) ($eImp['nibEntitas'] ?? $localNib),
            'importir_nama' => (string) ($eImp['namaEntitas'] ?? $localNama),
            'importir_alamat' => (string) ($eImp['alamatEntitas'] ?? $localAlamat),
            'eksportir_npwp' => (string) ($eEksp['nomorIdentitas'] ?? $localNpwp),
            'eksportir_nib' => (string) ($eEksp['nibEntitas'] ?? $localNib),
            'eksportir_nama' => (string) ($eEksp['namaEntitas'] ?? $localNama),
            'eksportir_alamat' => (string) ($eEksp['alamatEntitas'] ?? $localAlamat),
            'buyer_nama' => (string) ($eBuyer['namaEntitas'] ?? ($raw['buyer_nama'] ?? ($ceisa?->nama_mitra_luar_negeri ?: '-'))),
            'buyer_negara' => strtoupper((string) ($eBuyer['kodeNegara'] ?? ($raw['kodeNegaraTujuan'] ?? ($ceisa?->negara_mitra_luar_negeri ?: '-')))),
            'buyer_alamat' => (string) ($eBuyer['alamatEntitas'] ?? ($raw['buyer_alamat'] ?? '-')),
            'pemilik_npwp' => (string) ($ePemilik['nomorIdentitas'] ?? ($isExport ? ($eEksp['nomorIdentitas'] ?? $localNpwp) : ($eImp['nomorIdentitas'] ?? $localNpwp))),
            'pemilik_nama' => (string) ($ePemilik['namaEntitas'] ?? ($isExport ? ($eEksp['namaEntitas'] ?? $localNama) : ($eImp['namaEntitas'] ?? $localNama))),
            'pemilik_alamat' => (string) ($ePemilik['alamatEntitas'] ?? ($isExport ? ($eEksp['alamatEntitas'] ?? $localAlamat) : ($eImp['alamatEntitas'] ?? $localAlamat))),
            'ppjk_npwp' => (string) ($ePpjk['nomorIdentitas'] ?? ($company['npwp'] ?? config('ceisa.company.npwp', '-'))),
            'ppjk_nama' => (string) ($ePpjk['namaEntitas'] ?? ($company['name'] ?? config('ceisa.company.name', 'PT AGUNG TRANS SOLUSINDO'))),
            'ppjk_alamat' => (string) ($ePpjk['alamatEntitas'] ?? ($company['address'] ?? config('ceisa.company.address', '-'))),
        ];

        // Pengangkutan & PKB
        $caraAngkutKode = (string) ($angkut['kodeCaraAngkut'] ?? ($raw['kodeJenisPengangkutan'] ?? ($shipment->is_air_freight ? '4' : '1')));
        $polCode = strtoupper((string) ($raw['kodePelMuat'] ?? ($header['kodePelMuat'] ?? ($shipment->pelabuhan_muat ?: ''))));
        $pelTransitCode = strtoupper((string) ($raw['kodePelTransit'] ?? ''));
        $pelEksporCode = strtoupper((string) ($raw['kodePelEkspor'] ?? ($header['kodePelEkspor'] ?? $polCode)));
        $podCode = strtoupper((string) ($raw['kodePelTujuan'] ?? ($raw['kodePelBongkar'] ?? ($header['kodePelBongkar'] ?? ($shipment->pelabuhan_bongkar ?: '')))));

        $pengangkut = [
            'cara_angkut' => $caraAngkutKode,
            'cara_angkut_label' => $caraAngkutLabels[$caraAngkutKode] ?? ($caraAngkutKode . ' - LAUT'),
            'nama_sarana_pengangkut' => (string) ($angkut['namaPengangkut'] ?? ($angkut['namaSaranaPengangkut'] ?? ($shipment->nama_kapal ?: '-'))),
            'nomor_voyage' => (string) ($angkut['nomorPengangkut'] ?? ($angkut['nomorVoyageFlight'] ?? ($shipment->voyage_no ?: '-'))),
            'bendera_kapal' => strtoupper((string) ($angkut['kodeBendera'] ?? '-')),
            'tanggal_tiba' => $ceisa?->tanggal_tiba?->format('d/m/Y')
                ?? (!empty($raw['tanggalTiba']) && strtotime((string) $raw['tanggalTiba']) ? date('d/m/Y', strtotime((string) $raw['tanggalTiba'])) : ($shipment->eta_date?->format('d/m/Y') ?? '-')),
            'tanggal_ekspor' => !empty($raw['tanggalEkspor']) && strtotime((string) $raw['tanggalEkspor'])
                ? date('d/m/Y', strtotime((string) $raw['tanggalEkspor']))
                : ($shipment->etd_date?->format('d/m/Y') ?? '-'),
            'pelabuhan_muat' => $polCode,
            'pelabuhan_muat_label' => $polCode !== '' ? ($pelabuhanLabels[$polCode] ?? $polCode) : '-',
            'pelabuhan_transit' => $pelTransitCode,
            'pelabuhan_transit_label' => $pelTransitCode !== '' ? ($pelabuhanLabels[$pelTransitCode] ?? $pelTransitCode) : 'Tanpa Transit',
            'pelabuhan_ekspor' => $pelEksporCode,
            'pelabuhan_ekspor_label' => $pelEksporCode !== '' ? ($pelabuhanLabels[$pelEksporCode] ?? $pelEksporCode) : '-',
            'pelabuhan_bongkar' => $podCode,
            'pelabuhan_bongkar_label' => $podCode !== '' ? ($pelabuhanLabels[$podCode] ?? $podCode) : '-',
            'kode_tutup_pu' => $kodeTutupPu,
            'tutup_pu_label' => ['11' => 'BC 1.1', '12' => 'BC 1.2', '14' => 'BC 1.4'][$kodeTutupPu] ?? ('BC ' . $kodeTutupPu),
            'nomor_bc11' => (string) ($ceisa?->nomor_bc11 ?: ($raw['nomorBc11'] ?? '-')),
            'tanggal_bc11' => $ceisa?->tanggal_bc11?->format('d/m/Y')
                ?? (!empty($raw['tanggalBc11']) && strtotime((string) $raw['tanggalBc11']) ? date('d/m/Y', strtotime((string) $raw['tanggalBc11'])) : '-'),
            'pos_bc11' => (string) ($ceisa?->pos_bc11 ?: ($raw['posBc11'] ?? '-')),
            'subpos_bc11' => (string) ($ceisa?->subpos_bc11 ?: ($raw['subposBc11'] ?? '-')),
            'kode_tps' => strtoupper((string) ($ceisa?->kode_tps ?: ($raw['kodeTps'] ?? ($shipment->tps_location ?: '-')))),
        ];

        $kesiapanData = [
            'lokasi_siap_periksa' => (string) ($kesiapan['lokasiSiapPeriksa'] ?? ($ceisa?->lokasi_siap_periksa ?: '-')),
            'tanggal_periksa' => !empty($kesiapan['tanggalPkb']) && strtotime((string) $kesiapan['tanggalPkb'])
                ? date('d/m/Y', strtotime((string) $kesiapan['tanggalPkb']))
                : ($ceisa?->tanggal_periksa?->format('d/m/Y') ?? '-'),
            'pic_pembuat' => (string) ($kesiapan['namaPic'] ?? ($ceisa?->pic_pembuat ?: '-')),
            'telepon_pembuat' => (string) ($kesiapan['nomorTelpPic'] ?? ($ceisa?->telepon_pembuat ?: '-')),
        ];

        // Dokumen Pelengkap (identik dengan w.dokumen di wizard + fallback shipment docs)
        $dokumenRows = [];
        $rawDocs = is_array($raw['dokumen'] ?? null) ? $raw['dokumen'] : [];
        if (!empty($rawDocs)) {
            foreach (collect($rawDocs)->sortBy(fn ($d) => (int) ($d['seriDokumen'] ?? 999))->values() as $idx => $pd) {
                if (!is_array($pd)) {
                    continue;
                }
                $kDok = trim((string) ($pd['kodeDokumen'] ?? '-'));
                $nDok = trim((string) ($pd['nomorDokumen'] ?? '-'));
                $namaDok = trim((string) ($pd['namaDokumen'] ?? ''));
                $tRaw = trim((string) ($pd['tanggalDokumen'] ?? ''));
                $tFmt = ($tRaw !== '' && $tRaw !== '-' && strtotime($tRaw)) ? date('d/m/Y', strtotime($tRaw)) : ($tRaw ?: '-');
                $dokumenRows[] = [
                    'seri' => $idx + 1,
                    'kode' => $kDok,
                    'nama' => $namaDok !== '' ? strtoupper($namaDok) : ($docNameMap[$kDok] ?? 'DOKUMEN PELENGKAP PABEAN'),
                    'nomor' => $nDok !== '' ? $nDok : '-',
                    'tanggal' => $tFmt,
                ];
            }
        } else {
            if (!empty($shipment->nomor_bl_awb)) {
                $dokumenRows[] = [
                    'seri' => 1,
                    'kode' => $shipment->is_air_freight ? '740' : '705',
                    'nama' => $shipment->is_air_freight ? 'AWB' : 'B/L',
                    'nomor' => $shipment->nomor_bl_awb,
                    'tanggal' => $shipment->tgl_bl_awb?->format('d/m/Y') ?? '-',
                ];
            }
            foreach (($shipment->documents ?? collect()) as $sd) {
                $mappedCode = match (strtoupper((string) $sd->jenis_dokumen)) {
                    'INVOICE', 'COMMERCIAL_INVOICE' => '380',
                    'PACKING_LIST' => '217',
                    'COO_FORME', 'CERTIFICATE_OF_ORIGIN' => '861',
                    'INSURANCE' => '640',
                    default => null,
                };
                if ($mappedCode !== null) {
                    $dokumenRows[] = [
                        'seri' => count($dokumenRows) + 1,
                        'kode' => $mappedCode,
                        'nama' => $docNameMap[$mappedCode] ?? strtoupper((string) $sd->jenis_dokumen),
                        'nomor' => (string) ($sd->nama_file ?: '-'),
                        'tanggal' => $sd->created_at?->format('d/m/Y') ?? '-',
                    ];
                }
            }
        }
        $existingDocKeys = collect($dokumenRows)->map(fn ($r) => $r['kode'] . '|' . $r['nomor'])->all();
        foreach (($shipment->itemCustomsDocuments ?? collect()) as $icd) {
            $cKey = trim((string) $icd->kode_dokumen) . '|' . trim((string) ($icd->nomor_dokumen ?: ''));
            if (!in_array($cKey, $existingDocKeys, true)) {
                $dokumenRows[] = [
                    'seri' => count($dokumenRows) + 1,
                    'kode' => (string) $icd->kode_dokumen,
                    'nama' => strtoupper((string) ($icd->nama_dokumen ?: ($docNameMap[$icd->kode_dokumen] ?? 'DOKUMEN LARTAS'))),
                    'nomor' => (string) ($icd->nomor_dokumen ?: 'DALAM PROSES'),
                    'tanggal' => $icd->tanggal_dokumen ? $icd->tanggal_dokumen->format('d/m/Y') : '-',
                ];
            }
        }

        // Kemasan & Kontainer (identik dengan tabel multi-baris di wizard)
        $kemasanRows = [];
        foreach (($raw['kemasan'] ?? []) as $idx => $kRow) {
            if (!is_array($kRow)) {
                continue;
            }
            $kemasanRows[] = [
                'seri' => (int) ($kRow['seriKemasan'] ?? ($idx + 1)),
                'jumlah' => (int) ($kRow['jumlahKemasan'] ?? 0),
                'jenis' => strtoupper((string) ($kRow['kodeJenisKemasan'] ?? 'CT')),
                'merk' => (string) ($kRow['merkKemasan'] ?? '-'),
            ];
        }
        if (empty($kemasanRows)) {
            $fallbackKem = (int) ($shipment->total_kemasan ?: ($ceisa?->total_kemasan ?: $shipment->items->sum('jumlah_kemasan')));
            $fallbackJenis = strtoupper((string) ($shipment->jenis_kemasan ?: ($shipment->items->first()?->jenis_kemasan ?: ($isExport ? 'PK' : 'CT'))));
            $kemasanRows[] = [
                'seri' => 1,
                'jumlah' => $fallbackKem,
                'jenis' => $fallbackJenis,
                'merk' => '-',
            ];
        }

        $kontainerRows = [];
        $rawKon = $raw['kontainer'] ?? ($raw['petiKemas'] ?? []);
        foreach ($rawKon as $idx => $cRow) {
            if (!is_array($cRow)) {
                continue;
            }
            $no = strtoupper(trim((string) ($cRow['nomorKontainer'] ?? ($cRow['nomorPetiKemas'] ?? ''))));
            if ($no === '') {
                continue;
            }
            $kontainerRows[] = [
                'seri' => (int) ($cRow['seriKontainer'] ?? ($idx + 1)),
                'nomor' => $no,
                'ukuran' => (string) ($cRow['kodeUkuranKontainer'] ?? ($cRow['kodeUkuranPetiKemas'] ?? '40')),
                'jenis' => (string) ($cRow['kodeJenisKontainer'] ?? '8'),
                'tipe' => (string) ($cRow['kodeTipeKontainer'] ?? ($cRow['kodeTipePetiKemas'] ?? '1')),
            ];
        }
        if (empty($kontainerRows) && !empty($shipment->nomor_kontainer)) {
            preg_match_all('/\b([A-Z]{4}\s*[0-9]{7})\b/i', (string) $shipment->nomor_kontainer, $cm);
            $nums = !empty($cm[1])
                ? array_values(array_unique(array_map(fn ($v) => strtoupper(preg_replace('/\s+/', '', $v)), $cm[1])))
                : array_values(array_filter(array_map('trim', explode(',', (string) $shipment->nomor_kontainer))));
            foreach ($nums as $idx => $num) {
                $kontainerRows[] = ['seri' => $idx + 1, 'nomor' => $num, 'ukuran' => '40', 'jenis' => '8', 'tipe' => '1'];
            }
        }

        // Barang: Utamakan raw_payload['barang'] (persis seperti /bc-20/{id}/edit & /bc-30/{id}/edit), fallback ke $shipment->items
        $shipmentItems = ($shipment->items ?? collect())->values();
        $rawBarang = is_array($raw['barang'] ?? null) ? array_values($raw['barang']) : [];
        $defaultPpnRate = \App\Models\TaxRule::activeRate('PPN_UMUM', null, 11.0);
        $fallbackNegaraAsal = strtoupper(trim((string) ($ePengirim['kodeNegara'] ?? '')));
        $barangRows = [];

        if (!empty($rawBarang)) {
            $rawDocsBySeri = collect($rawDocs)->keyBy(fn ($d) => (int) ($d['seriDokumen'] ?? 0));

            foreach ($rawBarang as $idx => $b) {
                if (!is_array($b)) {
                    continue;
                }
                $matchedItem = $shipmentItems->get($idx);
                $tarifs = collect($b['barangTarif'] ?? [])->keyBy(fn ($t) => strtoupper((string) ($t['kodeJenisPungutan'] ?? '')));
                $bm = $tarifs->get('BM', []);
                $ppn = $tarifs->get('PPN', []);
                $pph = $tarifs->get('PPH', []);
                $bk = $tarifs->get('BK', []);

                $mergedItemDocs = [];
                $seenDocKeys = [];
                foreach (($b['barangDokumen'] ?? ($b['barang_dokumen'] ?? [])) as $bd) {
                    $sDoc = is_array($bd) ? (int) ($bd['seriDokumen'] ?? 0) : (int) $bd;
                    $docEntry = $sDoc > 0 ? $rawDocsBySeri->get($sDoc) : null;
                    $kD = trim((string) ($docEntry['kodeDokumen'] ?? (is_array($bd) ? ($bd['kodeDokumen'] ?? '') : '')));
                    $nD = trim((string) ($docEntry['nomorDokumen'] ?? (is_array($bd) ? ($bd['nomorDokumen'] ?? '') : '')));
                    if ($kD !== '' || $nD !== '') {
                        $dKey = $kD . '|' . $nD;
                        if (!isset($seenDocKeys[$dKey])) {
                            $mergedItemDocs[] = ['kode' => $kD ?: '-', 'nomor' => $nD ?: 'Proses', 'seri' => $sDoc];
                            $seenDocKeys[$dKey] = true;
                        }
                    }
                }
                foreach (($matchedItem?->customsDocuments ?? collect()) as $idoc) {
                    $kD = trim((string) $idoc->kode_dokumen);
                    $nD = trim((string) ($idoc->nomor_dokumen ?: 'Proses'));
                    $dKey = $kD . '|' . $nD;
                    if (!isset($seenDocKeys[$dKey])) {
                        $mergedItemDocs[] = ['kode' => $kD ?: '-', 'nomor' => $nD, 'seri' => null];
                        $seenDocKeys[$dKey] = true;
                    }
                }

                $ket33 = trim((string) ($b['keteranganFasilitas'] ?? ($b['keterangan_fasilitas'] ?? '')));
                if (!$isExport && $ket33 === '') {
                    $ket33 = \App\Services\Ceisa\DocumentBC20Service::resolveDefaultColumn33(
                        array_merge($b, ['kodeNegaraAsal' => (string) ($b['kodeNegaraAsal'] ?? $fallbackNegaraAsal)]),
                        $rawDocs
                    );
                }

                $fasBm = (string) ($bm['kodeFasilitasTarif'] ?? ($b['kodeFasilitasBm'] ?? '1'));
                $fasPpn = (string) ($ppn['kodeFasilitasTarif'] ?? ($b['kodeFasilitasPpn'] ?? '1'));
                $fasPph = (string) ($pph['kodeFasilitasTarif'] ?? ($b['kodeFasilitasPph'] ?? '1'));

                $barangRows[] = [
                    'seri' => (int) ($b['seriBarang'] ?? ($idx + 1)),
                    'shipment_item_id' => $matchedItem?->id ? (string) $matchedItem->id : '',
                    'checklist_key' => $matchedItem?->id ? ('item_' . $matchedItem->id) : ('item_seri_' . ($idx + 1)),
                    'hs_code' => (string) ($b['posTarif'] ?? ($b['hs_code'] ?? ($b['kodeHs'] ?? '-'))),
                    'uraian' => (string) ($b['uraian'] ?? ($b['uraianBarang'] ?? '-')),
                    'merk' => (string) ($b['merk'] ?? '-'),
                    'tipe' => (string) ($b['tipe'] ?? '-'),
                    'spesifikasi' => (string) ($b['spesifikasiLain'] ?? ($b['spesifikasi'] ?? '-')),
                    'keterangan_fasilitas' => $ket33,
                    'negara_asal' => strtoupper((string) ($b['kodeNegaraAsal'] ?? ($isExport ? 'ID' : ($fallbackNegaraAsal ?: '-')))),
                    'jumlah' => (float) ($b['jumlahSatuan'] ?? ($b['jumlah'] ?? 1)),
                    'satuan' => strtoupper((string) ($b['kodeSatuanBarang'] ?? ($b['satuan'] ?? ($isExport ? 'KGM' : 'PCE')))),
                    'netto' => (float) ($b['netto'] ?? 0),
                    'fob' => (float) (!empty($b['fob']) ? $b['fob'] : ($b['cif'] ?? 0)),
                    'cif' => (float) ($b['cif'] ?? ($b['fob'] ?? 0)),
                    'tarif_bm' => (float) ($bm['tarif'] ?? ($b['tarifBm'] ?? ($b['tarif_bm'] ?? 0))),
                    'tarif_ppn' => (float) ($ppn['tarif'] ?? ($b['tarifPpn'] ?? ($b['tarif_ppn'] ?? $defaultPpnRate))),
                    'tarif_pph' => (float) ($pph['tarif'] ?? ($b['tarifPph'] ?? ($b['tarif_pph'] ?? 2.5))),
                    'kode_fasilitas_bm' => $fasBm,
                    'kode_fasilitas_ppn' => $fasPpn,
                    'kode_fasilitas_pph' => $fasPph,
                    'fasilitas_bm_label' => $fasilitasTarifLabels[$fasBm] ?? 'Dibayar',
                    'fasilitas_ppn_label' => $fasilitasTarifLabels[$fasPpn] ?? 'Dibayar',
                    'fasilitas_pph_label' => $fasilitasTarifLabels[$fasPph] ?? 'Dibayar',
                    'tarif_bk' => (float) ($bk['tarif'] ?? ($b['tarifBk'] ?? ($b['tarif_bk'] ?? 0))),
                    'nilai_dana_sawit' => (float) ($b['nilaiDanaSawit'] ?? ($b['nilai_dana_sawit'] ?? 0)),
                    'pernyataan_lartas' => strtoupper((string) ($b['pernyataanLartas'] ?? 'T')) === 'Y' ? 'Y' : 'T',
                    'linked_docs' => $mergedItemDocs,
                ];
            }
        } else {
            foreach ($shipmentItems as $idx => $it) {
                $hasAcfta = !$isExport && ((float) ($it->tarif_bm_persen ?? 5) == 0.0 || str_contains(strtolower((string) ($it->hs_legal_basis ?? '')), 'acfta'));
                $fallbackItemDocs = ($it->customsDocuments ?? collect())->map(fn ($idoc) => [
                    'kode' => trim((string) $idoc->kode_dokumen) ?: '-',
                    'nomor' => trim((string) ($idoc->nomor_dokumen ?: 'Proses')),
                    'seri' => null,
                ])->values()->all();
                $barangRows[] = [
                    'seri' => $idx + 1,
                    'shipment_item_id' => (string) $it->id,
                    'checklist_key' => 'item_' . $it->id,
                    'hs_code' => (string) ($it->kode_hs ?? '-'),
                    'uraian' => (string) ($it->uraian_barang ?? '-'),
                    'merk' => (string) ($it->merk ?? '-'),
                    'tipe' => (string) ($it->tipe ?? '-'),
                    'spesifikasi' => (string) ($it->spesifikasi_lain ?? '-'),
                    'keterangan_fasilitas' => $hasAcfta ? '- PREFERENSI TARIF IMPORTASI ASEAN-CHINA (ACFTA)' : '',
                    'negara_asal' => strtoupper((string) ($it->negara_asal ?: ($isExport ? 'ID' : ($fallbackNegaraAsal ?: '-')))),
                    'jumlah' => (float) ($it->jumlah_satuan ?: ($it->jumlah_kemasan ?? 1)),
                    'satuan' => strtoupper((string) ($it->satuan ?: ($it->jenis_kemasan ?: ($isExport ? 'KGM' : 'PCE')))),
                    'netto' => (float) ($it->berat_netto ?? 0),
                    'fob' => (float) ($it->nilai_fob ?? 0),
                    'cif' => (float) ($it->nilai_fob ?? 0),
                    'tarif_bm' => (float) ($it->tarif_bm_persen ?? 0),
                    'tarif_ppn' => (float) ($it->tarif_ppn_persen ?? $defaultPpnRate),
                    'tarif_pph' => (float) ($it->tarif_pph_persen ?? 2.5),
                    'kode_fasilitas_bm' => '1',
                    'kode_fasilitas_ppn' => '1',
                    'kode_fasilitas_pph' => '1',
                    'fasilitas_bm_label' => 'Dibayar',
                    'fasilitas_ppn_label' => 'Dibayar',
                    'fasilitas_pph_label' => 'Dibayar',
                    'tarif_bk' => (float) ($it->tarif_bk ?? 0),
                    'nilai_dana_sawit' => 0.0,
                    'pernyataan_lartas' => !empty($it->is_lartas) ? 'Y' : 'T',
                    'linked_docs' => $fallbackItemDocs,
                ];
            }
        }

        // Transaksi & Valuta (identik dengan computedCifValuta/computedCifRupiah/computedFobRupiah di wizard)
        $kodeValuta = strtoupper((string) ($ceisa?->kode_valuta ?: ($raw['kodeValuta'] ?? ($shipment->kode_valuta ?: 'USD'))));
        $kurs = (float) ($ceisa?->ndbm_kurs ?: ($raw['ndpbm'] ?? ($shipment->ndbm_kurs ?: ($taxes['kurs'] ?? 15850))));
        $fob = (float) ($header['fob'] ?? ($raw['fob'] ?? 0));
        if ($fob <= 0 && !empty($barangRows)) {
            $fob = (float) collect($barangRows)->sum('fob');
        }
        if ($fob <= 0) {
            $fob = (float) ($ceisa?->total_nilai ?: ($shipment->total_nilai_valuta ?: 0));
        }
        $freight = (float) ($header['freight'] ?? ($raw['freight'] ?? 0));
        $asuransi = (float) ($header['asuransi'] ?? ($raw['asuransi'] ?? 0));
        $biayaTambahan = (float) ($raw['biayaTambahan'] ?? 0);
        $biayaPengurang = (float) ($raw['biayaPengurang'] ?? 0);
        $vd = (float) ($raw['vd'] ?? 0);
        $nilaiMaklon = (float) ($raw['nilaiMaklon'] ?? ($header['nilaiMaklon'] ?? 0));

        $cifValuta = (float) ($raw['cif'] ?? max(0, $fob + $freight + $asuransi + $biayaTambahan - $biayaPengurang));
        if ($cifValuta <= 0) {
            $cifValuta = (float) ($ceisa?->total_nilai ?: ($shipment->total_nilai_valuta ?: $fob));
        }
        $cifIdr = (float) ($raw['cifRupiah'] ?? ($ceisa?->total_nilai_idr ?: round($cifValuta * $kurs)));
        $fobIdr = round($fob * $kurs);

        $bruto = (float) ($ceisa?->total_bruto ?: ($raw['bruto'] ?? ($shipment->total_bruto ?: 0)));
        if ($bruto <= 0 && $shipmentItems->isNotEmpty()) {
            $bruto = (float) $shipmentItems->sum('berat_bruto');
        }
        $netto = (float) ($ceisa?->total_netto ?: ($raw['netto'] ?? ($shipment->total_netto ?: 0)));
        if ($netto <= 0 && !empty($barangRows)) {
            $netto = (float) collect($barangRows)->sum('netto');
        }

        // Matriks Pungutan 6 Bucket (Dibayar, Ditanggung Pem., Ditunda, Tidak Dipungut, Dibebaskan, Sudah Dilunasi)
        $emptyBuckets = [
            'dibayar' => 0.0,
            'ditanggung_pemerintah' => 0.0,
            'ditunda' => 0.0,
            'tidak_dipungut' => 0.0,
            'dibebaskan' => 0.0,
            'sudah_dilunasi' => 0.0,
        ];
        $pungutanMatrix = [
            'BM' => $emptyBuckets,
            'PPN' => $emptyBuckets,
            'PPH' => $emptyBuckets,
            'TOTAL' => $emptyBuckets,
        ];
        $fasKeyMap = [
            '1' => 'dibayar',
            '2' => 'ditanggung_pemerintah',
            '4' => 'ditunda',
            '5' => 'tidak_dipungut',
            '6' => 'dibebaskan',
            '7' => 'sudah_dilunasi',
        ];

        $totalBk = 0.0;
        $totalDanaSawit = 0.0;

        if ($isExport) {
            foreach ($barangRows as $bRow) {
                $itemFobIdr = round(((float) $bRow['fob']) * $kurs);
                $totalBk += round($itemFobIdr * (((float) $bRow['tarif_bk']) / 100));
                $totalDanaSawit += (float) $bRow['nilai_dana_sawit'];
            }
            if ($totalBk <= 0 && (float) ($ceisa?->total_billing ?? 0) > 0) {
                $totalBk = (float) $ceisa->total_billing;
            }
        } else {
            $hasRawMatrix = is_array($raw['pungutan_matrix'] ?? null) && isset($raw['pungutan_matrix']['TOTAL']);
            if ($hasRawMatrix) {
                foreach (['BM', 'PPN', 'PPH', 'TOTAL'] as $k) {
                    if (is_array($raw['pungutan_matrix'][$k] ?? null)) {
                        foreach ($emptyBuckets as $bKey => $zero) {
                            $pungutanMatrix[$k][$bKey] = (float) ($raw['pungutan_matrix'][$k][$bKey] ?? 0);
                        }
                    }
                }
            } elseif (!empty($barangRows)) {
                $sumItemFob = (float) collect($barangRows)->sum('fob');
                $proration = ($sumItemFob > 0 && $cifValuta > 0) ? ($cifValuta / $sumItemFob) : 1.0;
                foreach ($barangRows as $bRow) {
                    $itemCif = ((float) $bRow['cif'] > 0 && abs(((float) $bRow['cif']) - ((float) $bRow['fob'])) > 0.01)
                        ? (float) $bRow['cif']
                        : round(((float) $bRow['fob']) * $proration, 2);
                    $itemCifIdr = round($itemCif * $kurs);

                    $vBm = round($itemCifIdr * (((float) $bRow['tarif_bm']) / 100));
                    $nilaiImpor = $itemCifIdr + $vBm;
                    $vPpn = round($nilaiImpor * (((float) $bRow['tarif_ppn']) / 100));
                    $vPph = round($nilaiImpor * (((float) $bRow['tarif_pph']) / 100));

                    $bBm = $fasKeyMap[$bRow['kode_fasilitas_bm']] ?? 'dibayar';
                    $bPpn = $fasKeyMap[$bRow['kode_fasilitas_ppn']] ?? 'dibayar';
                    $bPph = $fasKeyMap[$bRow['kode_fasilitas_pph']] ?? 'dibayar';

                    $pungutanMatrix['BM'][$bBm] += $vBm;
                    $pungutanMatrix['PPN'][$bPpn] += $vPpn;
                    $pungutanMatrix['PPH'][$bPph] += $vPph;
                }
                foreach (array_keys($emptyBuckets) as $bKey) {
                    $pungutanMatrix['TOTAL'][$bKey] = $pungutanMatrix['BM'][$bKey] + $pungutanMatrix['PPN'][$bKey] + $pungutanMatrix['PPH'][$bKey];
                }
            } else {
                $pungutanMatrix['BM']['dibayar'] = (float) ($taxes['bea_masuk'] ?? 0);
                $pungutanMatrix['PPN']['dibayar'] = (float) ($taxes['ppn'] ?? 0);
                $pungutanMatrix['PPH']['dibayar'] = (float) ($taxes['pph'] ?? 0);
                $pungutanMatrix['TOTAL']['dibayar'] = $pungutanMatrix['BM']['dibayar'] + $pungutanMatrix['PPN']['dibayar'] + $pungutanMatrix['PPH']['dibayar'];
            }
        }

        // Pernyataan (identik dengan w.pernyataan di wizard)
        $rawTglTtd = (string) ($raw['tanggalTtd'] ?? ($header['tanggalTtd'] ?? ''));
        $tglTtdFmt = ($rawTglTtd !== '' && strtotime($rawTglTtd))
            ? date('d/m/Y', strtotime($rawTglTtd))
            : ($ceisa?->created_at ? $ceisa->created_at->format('d/m/Y') : now()->format('d/m/Y'));

        $pernyataan = [
            'kota_ttd' => strtoupper((string) ($raw['kotaTtd'] ?? ($header['kotaTtd'] ?? 'JAKARTA'))),
            'tanggal_ttd' => $tglTtdFmt,
            'nama_ttd' => strtoupper(trim((string) ($raw['namaTtd'] ?? ($header['namaTtd'] ?? '')))) ?: strtoupper((string) ($ceisa?->pic_pembuat ?: 'JOHANA MEGAWATI')),
            'jabatan_ttd' => strtoupper((string) ($raw['jabatanTtd'] ?? ($header['jabatanTtd'] ?? ($isExport ? 'KUASA EKSPORTIR / PPJK' : 'KUASA PENGUSAHA / PPJK')))),
        ];

        return [
            'nomor_aju' => $nomorAju,
            'nomor_daftar' => $nomorDaftar,
            'tanggal_daftar' => $tanggalDaftar,
            'skema_summary' => $skemaSummary,
            'detected_schema_label' => $detectedSchemaLabel,
            'header' => [
                'kode_kantor' => $kodeKantor,
                'kantor_label' => $kantorLabel,
                'kode_jenis_prosedur' => $kodeJenisProsedur,
                'jenis_pib_label' => $pibJenisLabels[$kodeJenisProsedur] ?? $kodeJenisProsedur,
                'kode_jenis_impor' => $kodeJenisImpor,
                'jenis_impor_label' => $jenisImporLabels[$kodeJenisImpor] ?? $kodeJenisImpor,
                'kode_cara_bayar' => $kodeCaraBayar,
                'cara_bayar_label' => $isExport
                    ? ($caraBayarExpLabels[$kodeCaraBayar] ?? $kodeCaraBayar)
                    : ($caraBayarImpLabels[$kodeCaraBayar] ?? $kodeCaraBayar),
                'kode_jenis_ekspor' => $kodeJenisEkspor,
                'jenis_ekspor_label' => $jenisEksporLabels[$kodeJenisEkspor] ?? $kodeJenisEkspor,
                'kode_kategori_ekspor' => $kodeKategoriEkspor,
                'kategori_ekspor_label' => $kategoriEksporLabels[$kodeKategoriEkspor] ?? $kodeKategoriEkspor,
                'kode_cara_dagang' => $kodeCaraDagang,
                'cara_dagang_label' => $caraDagangLabels[$kodeCaraDagang] ?? $kodeCaraDagang,
                'flag_curah' => $flagCurah,
                'flag_curah_label' => $flagCurah === '1' ? '1 - Ya (Curah / Bulk)' : '2 - Tidak (Non-Curah)',
                'flag_migas' => $flagMigas,
                'flag_migas_label' => $flagMigas === '1' ? '1 - Ya (Minyak & Gas)' : '2 - Tidak (Non-Migas)',
                'flag_barkir' => $flagBarkir,
                'flag_barkir_label' => $flagBarkir === 'Y' ? 'Y - Ya (Barang Kiriman)' : 'T - Tidak (Ekspor Reguler)',
                'flag_vd' => $flagVd,
            ],
            'entitas' => $entitas,
            'pengangkut' => $pengangkut,
            'kesiapan' => $kesiapanData,
            'dokumen' => $dokumenRows,
            'kemasan' => $kemasanRows,
            'kontainer' => $kontainerRows,
            'transaksi' => [
                'kode_valuta' => $kodeValuta,
                'ndbm_kurs' => $kurs,
                'kode_incoterm' => strtoupper((string) ($raw['kodeIncoterm'] ?? ($header['kodeIncoterm'] ?? 'FOB'))),
                'kode_asuransi' => strtoupper((string) ($raw['kodeAsuransi'] ?? ($isExport ? 'DN' : 'LN'))),
                'kode_jenis_nilai' => strtoupper($kodeJenisNilai ?: 'NTR'),
                'fob' => $fob,
                'freight' => $freight,
                'asuransi' => $asuransi,
                'biaya_tambahan' => $biayaTambahan,
                'biaya_pengurang' => $biayaPengurang,
                'vd' => $vd,
                'nilai_maklon' => $nilaiMaklon,
                'bruto' => $bruto,
                'netto' => $netto,
                'cif_valuta' => $cifValuta,
                'cif_idr' => $cifIdr,
                'fob_idr' => $fobIdr,
                'bank_kode' => strtoupper((string) ($bankDevisa['kodeBank'] ?? ($ceisa?->bank_kode ?: '-'))),
                'bank_nama' => (string) ($bankDevisa['namaBank'] ?? ($ceisa?->bank_nama ?: '-')),
                'total_bk' => $totalBk,
                'total_dana_sawit' => $totalDanaSawit,
            ],
            'barang' => $barangRows,
            'pungutan' => $pungutanMatrix,
            'pernyataan' => $pernyataan,
        ];
    }

    public function show(string $id)
    {
        $shipment = Shipment::with(['client', 'shippingVendor', 'ceisaDocument', 'items', 'documents', 'itemCustomsDocuments', 'reviewComments'])->findOrFail($id);
        $structured = self::buildStructuredDraft($shipment);

        return view('core.document_preview_review', [
            'shipment' => $shipment,
            'docKind' => $structured['docKind'],
            'sections' => $structured['sections'],
            'taxes' => $structured['taxes'],
            'commentsBySlot' => $structured['commentsBySlot'],
            'structuredDraft' => $structured,
        ]);
    }

    public function storeComment(Request $request, string $id)
    {
        $shipment = Shipment::with('ceisaDocument')->findOrFail($id);
        $validated = $request->validate([
            'section_key' => 'required|string|max:60',
            'side' => 'required|in:left,right',
            'shipment_item_id' => 'nullable|uuid|exists:shipment_items,id',
            'field_label' => 'nullable|string|max:120',
            'checklist_key' => 'nullable|string|max:80',
            'comment' => 'required|string|max:2000',
            'request_revision' => 'nullable|boolean',
        ]);

        $user = $request->user();
        $isSpv = $user->hasRole(['R-ADM', 'R-OWN', 'R-MGR', 'R-DOC-SPV']) || $user->isSuperAdmin();
        $jlUpper = strtoupper((string) $shipment->jenis_layanan);
        $isExport = strtoupper((string) $shipment->type) === 'EXPORT' || str_contains($jlUpper, 'EXPORT') || str_contains($jlUpper, 'EKSPORT');

        $comment = DocumentReviewComment::create([
            'shipment_id' => $shipment->id,
            'ceisa_document_id' => $shipment->ceisa_document_id,
            'document_kind' => $isExport ? 'PEB' : 'PIB',
            'revision_no' => (int) ($shipment->doc_review_revision ?? 1),
            'section_key' => $validated['section_key'],
            'side' => $validated['side'],
            'shipment_item_id' => $validated['shipment_item_id'] ?? null,
            'field_label' => $validated['field_label'] ?? null,
            'author_type' => $isSpv ? 'SPV_MANAGER' : 'STAFF',
            'author_name' => $user->name,
            'user_id' => $user->id,
            'comment' => $validated['comment'],
            'status' => DocumentReviewComment::STATUS_OPEN,
        ]);

        $checklist = is_array($shipment->doc_review_checklist) ? $shipment->doc_review_checklist : [];
        if (!empty($validated['checklist_key'])) {
            $checklist[$validated['checklist_key']] = [
                'status' => 'rejected',
                'updated_by' => $user->name,
                'updated_at' => now()->toIso8601String(),
            ];
            $shipment->doc_review_checklist = $checklist;
        }

        if (!empty($validated['request_revision'])) {
            $shipment->doc_review_status = 'CHANGES_REQUESTED';
            $shipment->doc_review_approved_at = null;
        }

        if ($shipment->isDirty(['doc_review_checklist', 'doc_review_status', 'doc_review_approved_at'])) {
            $shipment->save();
        }

        ShipmentEvent::create([
            'shipment_id' => $shipment->id,
            'process_code' => 'DOC_REVIEW_COMMENT',
            'from_status' => $shipment->status_tahap,
            'to_status' => $shipment->status_tahap ?? 'PENDING',
            'actor_id' => $user->id,
            'note' => "Komentar Review ({$comment->document_kind} - {$comment->section_key}/{$comment->side}): " . $validated['comment'],
            'created_at' => now(),
        ]);

        if ($request->wantsJson()) {
            return response()->json(['success' => true, 'comment' => $comment], 201);
        }

        return back()->with('success', 'Catatan review berhasil ditambahkan pada draft ' . ($comment->document_kind ?? 'dokumen') . '.');
    }

    public function resolveComment(Request $request, string $id, string $commentId)
    {
        $shipment = Shipment::findOrFail($id);
        $comment = DocumentReviewComment::where('shipment_id', $shipment->id)->findOrFail($commentId);

        $comment->update([
            'status' => DocumentReviewComment::STATUS_RESOLVED,
            'resolved_at' => now(),
            'resolved_by_name' => $request->user()?->name ?? 'Tim Dokumen',
        ]);

        if ($request->wantsJson()) {
            return response()->json(['success' => true, 'comment' => $comment]);
        }

        return back()->with('success', 'Komentar review ditandai selesai (Resolved).');
    }

    public function toggleChecklist(Request $request, string $id)
    {
        $shipment = Shipment::findOrFail($id);
        $validated = $request->validate([
            'item_key' => 'required|string|max:80',
            'status' => 'required|in:approved,rejected,pending',
        ]);

        $checklist = is_array($shipment->doc_review_checklist) ? $shipment->doc_review_checklist : [];
        if ($validated['status'] === 'pending') {
            unset($checklist[$validated['item_key']]);
        } else {
            $checklist[$validated['item_key']] = [
                'status' => $validated['status'],
                'updated_by' => $request->user()?->name ?? 'Tim Dokumen',
                'updated_at' => now()->toIso8601String(),
            ];
        }

        $shipment->update(['doc_review_checklist' => $checklist]);

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'checklist' => $checklist,
            ]);
        }

        return back()->with('success', 'Status checklist bagian draft diperbarui.');
    }

    public function createRevision(Request $request, string $id)
    {
        $shipment = Shipment::findOrFail($id);
        $nextRevision = ((int) ($shipment->doc_review_revision ?? 1)) + 1;

        $shipment->update([
            'doc_review_revision' => $nextRevision,
            'doc_review_status' => 'PENDING',
            'doc_review_approved_by_type' => null,
            'doc_review_approved_by_name' => null,
            'doc_review_approved_at' => null,
            'doc_review_checklist' => null,
        ]);

        DocumentReviewComment::where('shipment_id', $shipment->id)
            ->where('status', DocumentReviewComment::STATUS_OPEN)
            ->update([
                'status' => DocumentReviewComment::STATUS_RESOLVED,
                'resolved_at' => now(),
                'resolved_by_name' => $request->user()?->name . " (Revisi Rev-{$nextRevision})",
            ]);

        ShipmentEvent::create([
            'shipment_id' => $shipment->id,
            'process_code' => 'DOC_REVIEW_REVISION',
            'from_status' => $shipment->status_tahap,
            'to_status' => $shipment->status_tahap ?? 'PENDING',
            'actor_id' => $request->user()?->id,
            'note' => "Draft Revisi Rev-{$nextRevision}: " . trim((string) $request->input('notes', 'Draft PIB/PEB diperbarui berdasarkan catatan review.')),
            'created_at' => now(),
        ]);

        try {
            app(\App\Services\Shipment\WorkflowStepKpiService::class)->incrementRevision(
                $shipment,
                \App\Models\ShipmentStepLog::TRACK_DRAFTER,
                'DRAFTER_04_CLIENT_APPROVAL',
                "Revisi Draft Rev-{$nextRevision}.",
                $request->user()?->id ? (string) $request->user()->id : null
            );
        } catch (\Throwable) {
        }

        return back()->with('success', "Revisi Draft Rev-{$nextRevision} disimpan. Riwayat komentar sebelumnya tetap terdokumentasi.");
    }

    /**
     * Step 3 Tim Dok Drafter: Tandai hasil generate draft PIB/PEB telah dicek internal.
     */
    public function markChecked(Request $request, string $id)
    {
        $shipment = Shipment::findOrFail($id);

        try {
            app(\App\Services\Shipment\WorkflowStepKpiService::class)->completeStep(
                $shipment,
                \App\Models\ShipmentStepLog::TRACK_DRAFTER,
                'DRAFTER_03_CHECK_DRAFT',
                $request->user()?->id ? (string) $request->user()->id : null,
                'Hasil generate draft PIB/PEB telah dicek internal Drafter.'
            );
        } catch (\Throwable) {
        }

        ShipmentEvent::create([
            'shipment_id' => $shipment->id,
            'process_code' => 'DOC_DRAFT_CHECKED',
            'from_status' => $shipment->status_tahap,
            'to_status' => $shipment->status_tahap ?? 'DRAFT_REVIEW',
            'actor_id' => $request->user()?->id,
            'note' => 'Drafter menandai hasil generate draft PIB/PEB telah diperiksa (Siap kirim approval customer).',
            'created_at' => now(),
        ]);

        return back()->with('success', 'Pengecekan hasil generate draft PIB/PEB dicatat ke KPI Step 3.');
    }

    public function approve(Request $request, string $id)
    {
        $shipment = Shipment::findOrFail($id);
        $user = $request->user();

        if (
            !$user->isSuperAdmin()
            && $shipment->doc_review_sent_by_id
            && (string) $shipment->doc_review_sent_by_id === (string) $user->id
        ) {
            return back()->with('error', 'Pelanggaran Segregation of Duties (SoD): Pengirim draft review tidak diizinkan menyetujui draft PIB/PEB sendiri.');
        }

        $shipment->update([
            'doc_review_status' => 'APPROVED',
            'doc_review_approved_by_type' => 'SPV_MANAGER',
            'doc_review_approved_by_name' => $user->name,
            'doc_review_approved_at' => now(),
        ]);

        DocumentReviewComment::where('shipment_id', $shipment->id)
            ->where('status', DocumentReviewComment::STATUS_OPEN)
            ->update([
                'status' => DocumentReviewComment::STATUS_RESOLVED,
                'resolved_at' => now(),
                'resolved_by_name' => $user->name . ' (Approved)',
            ]);

        ShipmentEvent::create([
            'shipment_id' => $shipment->id,
            'process_code' => 'DOC_REVIEW_APPROVED',
            'from_status' => $shipment->status_tahap,
            'to_status' => $shipment->status_tahap ?? 'APPROVED',
            'actor_id' => $user->id,
            'note' => "Draft PIB/PEB disetujui SPV/Manager ({$user->name}, Rev-" . ($shipment->doc_review_revision ?? 1) . '). Siap untuk submit & penagihan.',
            'created_at' => now(),
        ]);

        try {
            app(\App\Services\Shipment\WorkflowStepKpiService::class)->completeStep(
                $shipment,
                \App\Models\ShipmentStepLog::TRACK_DRAFTER,
                'DRAFTER_04_CLIENT_APPROVAL',
                (string) $user->id,
                "Disetujui SPV/Manager ({$user->name}, Rev-" . ($shipment->doc_review_revision ?? 1) . ').'
            );
        } catch (\Throwable) {
        }

        if ($request->wantsJson()) {
            return response()->json(['success' => true, 'doc_review_status' => 'APPROVED']);
        }

        return back()->with('success', 'Draft PIB/PEB resmi disetujui oleh SPV/Manager. Kunci penagihan dan pengajuan dibuka.');
    }

    public function sendReviewEmail(Request $request, string $id, EmailCenterService $emailCenter)
    {
        $shipment = Shipment::with(['client', 'ceisaDocument'])->findOrFail($id);
        $validated = $request->validate([
            'recipient_email' => 'nullable|email|max:160',
            'cc_emails' => 'nullable|string|max:2000',
            'notes' => 'nullable|string|max:1000',
        ]);

        $recipient = $validated['recipient_email'] ?? $shipment->client?->email;
        if (empty($recipient)) {
            return back()->with('error', 'Email klien belum diisi. Lengkapi di Master Client atau ketik manual email tujuan.');
        }

        $ccList = $emailCenter->normalizeEmailList($validated['cc_emails'] ?? '');

        if (empty($shipment->portal_token) || ($shipment->portal_expires_at && $shipment->portal_expires_at->isPast())) {
            $token = Str::random(36);
            $expiresAt = now()->addDays(30);
            $shipment->update([
                'portal_token' => $token,
                'portal_expires_at' => $expiresAt,
                'portal_duration_days' => 30,
            ]);

            try {
                if (\Illuminate\Support\Facades\Schema::hasTable('client_portal_tokens')) {
                    DB::table('client_portal_tokens')->insert([
                        'id' => (string) Str::uuid(),
                        'token_hash' => hash('sha256', $token),
                        'shipment_id' => $shipment->id,
                        'client_id' => $shipment->client_id,
                        'expires_at' => $expiresAt,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
            } catch (\Throwable) {
            }
        }

        $reviewLink = route('portal.track', ['token' => $shipment->portal_token]) . '#pib-review';
        $jlUpper = strtoupper((string) $shipment->jenis_layanan);
        $isExport = strtoupper((string) $shipment->type) === 'EXPORT' || str_contains($jlUpper, 'EXPORT') || str_contains($jlUpper, 'EKSPORT');
        $docKind = $isExport ? 'PEB (BC 3.0)' : 'PIB (BC 2.0)';
        $notes = trim((string) ($validated['notes'] ?? ''));

        $account = EmailAccount::where('code', 'document')->where('is_active', true)->first()
            ?? EmailAccount::where('is_active', true)->first();

        $rawAttachments = [];
        try {
            if ($shipment->ceisaDocument) {
                $pdfView = $isExport ? 'pdf.peb' : 'pdf.pib';
                $pdfBytes = \Barryvdh\DomPDF\Facade\Pdf::loadView($pdfView, compact('shipment'))->setPaper('a4')->output();
                $rawAttachments[] = [
                    'filename' => ($isExport ? 'Draft_PEB_' : 'Draft_PIB_') . ($shipment->project_no ?: 'doc') . '.pdf',
                    'content' => $pdfBytes,
                    'mime_type' => 'application/pdf',
                ];
            }
        } catch (\Throwable $e) {
            Log::warning('Draft PDF generation for review email skipped: ' . $e->getMessage());
        }

        $emailSent = false;
        $emailError = null;
        $emailStatusMsg = 'Link review dicatat ke sistem.';
        if (!$account) {
            $emailError = 'Akun email Divisi Dokumen / default belum aktif.';
            $emailStatusMsg = "Link review dibuat untuk {$recipient}, NAMUN email gagal dikirim ({$emailError}).";
        } else {
            try {
                $bodyHtml = "<p>Yth. <strong>" . e($shipment->client?->nama_perusahaan ?? $shipment->client?->name ?? 'Customer') . "</strong>,</p>"
                    . "<p>Mohon review dan persetujuan Draft <strong>{$docKind}</strong> untuk proyek <strong>" . e($shipment->project_no) . "</strong> (Rev-" . ($shipment->doc_review_revision ?? 1) . ").</p>"
                    . (!empty($rawAttachments) ? "<p>Terlampir dokumen PDF Draft {$docKind} untuk diperiksa bersama.</p>" : '')
                    . ($notes !== '' ? "<p><strong>Catatan Tim Dokumen:</strong> " . nl2br(e($notes)) . "</p>" : '')
                    . "<p><a href=\"" . e($reviewLink) . "\" style=\"display:inline-block;padding:10px 18px;background:#0284c7;color:#fff;border-radius:8px;text-decoration:none;font-weight:bold;\">Buka Preview &amp; Beri Komentar / Approve</a></p>"
                    . "<p>Tautan langsung: <br><a href=\"" . e($reviewLink) . "\">" . e($reviewLink) . "</a></p>";

                $emailCenter->compose($request->user(), $account, [
                    'to' => [$recipient],
                    'cc' => $ccList,
                    'subject' => "[Approval Draft {$docKind}] {$shipment->project_no} - Mohon Review & Persetujuan",
                    'body_html' => $bodyHtml,
                    'shipment_id' => $shipment->id,
                    'append_signature' => true,
                    'raw_attachments' => $rawAttachments,
                ]);
                $emailSent = true;
                $emailStatusMsg = "Email undangan review" . (!empty($rawAttachments) ? ' (+ Draft PDF)' : '') . " dikirim ke {$recipient} melalui akun {$account->email_address}.";
            } catch (\Throwable $e) {
                $emailError = $e->getMessage();
                Log::warning('Send review email fallback notice: ' . $emailError);
                $emailStatusMsg = "Link review dibuat untuk {$recipient}, NAMUN email gagal dikirim ({$emailError}).";
            }
        }

        $shipment->update([
            'doc_review_sent_at' => now(),
            'doc_review_sent_by_id' => $request->user()?->id,
            'doc_review_status' => $shipment->isDocReviewApproved() ? 'APPROVED' : 'PENDING',
        ]);

        try {
            $kpi = app(\App\Services\Shipment\WorkflowStepKpiService::class);
            $actorId = $request->user()?->id ? (string) $request->user()->id : null;
            $kpi->completeStep($shipment, \App\Models\ShipmentStepLog::TRACK_DRAFTER, 'DRAFTER_03_CHECK_DRAFT', $actorId, 'Draft selesai dicek sebelum dikirim ke customer.');
            $kpi->startStep(
                $shipment,
                \App\Models\ShipmentStepLog::TRACK_DRAFTER,
                'DRAFTER_04_CLIENT_APPROVAL',
                $actorId,
                $emailSent ? "Link approval (+ PDF) dikirim ke {$recipient}." : "Link approval dibuat (pengiriman email tertunda/gagal).",
                \App\Models\ShipmentStepLog::STATUS_WAITING_EXTERNAL
            );
        } catch (\Throwable) {
        }

        ShipmentEvent::create([
            'shipment_id' => $shipment->id,
            'process_code' => 'DOC_REVIEW_SENT',
            'from_status' => $shipment->status_tahap,
            'to_status' => $shipment->status_tahap ?? 'PENDING',
            'actor_id' => $request->user()?->id,
            'note' => "Link Review {$docKind} " . ($emailSent ? "dikirim ke {$recipient}" : "dibuat untuk {$recipient} [EMAIL GAGAL: {$emailError}]") . ": {$reviewLink}",
            'created_at' => now(),
        ]);

        return back()->with($emailSent ? 'success' : 'warning', $emailStatusMsg . ' Link review portal: ' . $reviewLink);
    }

    /**
     * Upload Packing List Excel (.xlsx / .xls / .csv) dengan format minimal {Item, Keterangan, Qty}
     * lalu otomatis cek & cocokkan terhadap master database HS Code.
     */
    public function importPackingListExcel(Request $request, string $id)
    {
        $shipment = Shipment::with('items')->findOrFail($id);
        $request->validate([
            'excel_file' => 'required|file|mimes:xlsx,xls,csv,txt|max:15360',
            'replace_existing' => 'nullable|boolean',
        ]);

        $file = $request->file('excel_file');
        $spreadsheet = IOFactory::load($file->getRealPath());
        $sheet = $spreadsheet->getActiveSheet();
        $rows = $sheet->toArray(null, true, true, true);

        if (count($rows) < 2) {
            return back()->with('error', 'File Packing List Excel kosong atau tidak memiliki baris data.');
        }

        // Map header column letters case-insensitively
        $headerRow = array_shift($rows);
        $colMap = [];
        foreach ($headerRow as $colLetter => $headerVal) {
            $norm = strtolower(trim((string) $headerVal));
            $colMap[$norm] = $colLetter;
        }

        $findCol = function (array $candidates) use ($colMap) {
            foreach ($candidates as $cand) {
                if (isset($colMap[$cand])) {
                    return $colMap[$cand];
                }
            }
            foreach ($colMap as $key => $letter) {
                foreach ($candidates as $cand) {
                    if (str_contains($key, $cand)) {
                        return $letter;
                    }
                }
            }
            return null;
        };

        $itemCol = $findCol(['item', 'nama barang', 'uraian', 'komoditas', 'description']) ?? 'A';
        $ketCol = $findCol(['keterangan', 'spesifikasi', 'spek', 'remark', 'notes']) ?? 'B';
        $qtyCol = $findCol(['qty', 'jumlah', 'quantity', 'jumlah kemasan']) ?? 'C';
        $hsCol = $findCol(['hs', 'hs code', 'kode_hs', 'pos tarif']);
        $unitCol = $findCol(['satuan', 'kemasan', 'unit']);
        $weightCol = $findCol(['berat', 'netto', 'weight']);
        $valueCol = $findCol(['nilai', 'fob', 'cif', 'price', 'amount']);

        if ($request->boolean('replace_existing')) {
            $shipment->items()->delete();
        }

        $nextUrut = ((int) $shipment->items()->max('nomor_urut')) + 1;
        $hsMaster = HsCode::all();
        $imported = 0;
        $matchedHsCount = 0;

        foreach ($rows as $row) {
            $itemName = trim((string) ($row[$itemCol] ?? ''));
            $ket = trim((string) ($row[$ketCol] ?? ''));
            $qty = (int) preg_replace('/[^0-9]/', '', (string) ($row[$qtyCol] ?? '0'));

            if ($itemName === '' && $ket === '') {
                continue;
            }
            if ($qty <= 0) {
                $qty = 1;
            }

            $explicitHs = $hsCol ? trim((string) ($row[$hsCol] ?? '')) : '';
            $matchedHs = null;

            if ($explicitHs !== '') {
                $cleanExplicit = str_replace(['.', ' ', '-'], '', $explicitHs);
                $matchedHs = $hsMaster->first(fn ($h) => $h->clean_code === $cleanExplicit || str_starts_with($h->clean_code, substr($cleanExplicit, 0, 6)));
            }

            if (!$matchedHs) {
                $searchText = strtolower(trim($itemName . ' ' . $ket));
                $tokens = array_values(array_filter(preg_split('/[\s,;\/\-]+/', $searchText), fn ($w) => strlen($w) >= 3));
                $bestScore = 0;
                foreach ($hsMaster as $cand) {
                    $desc = strtolower((string) $cand->description);
                    $score = 0;
                    foreach ($tokens as $tk) {
                        if (str_contains($desc, $tk)) {
                            $score++;
                        }
                    }
                    if ($score > $bestScore) {
                        $bestScore = $score;
                        $matchedHs = $cand;
                    }
                }
            }

            if ($matchedHs) {
                $matchedHsCount++;
            }

            $uraian = $ket !== '' ? "{$itemName} - {$ket}" : $itemName;
            ShipmentItem::create([
                'shipment_id' => $shipment->id,
                'nomor_urut' => $nextUrut++,
                'kode_hs' => $matchedHs?->code ?? ($explicitHs !== '' ? $explicitHs : '9999.00.00'),
                'uraian_barang' => $uraian,
                'spesifikasi_lain' => $ket ?: null,
                'jumlah_kemasan' => $qty,
                'jenis_kemasan' => $unitCol && !empty($row[$unitCol]) ? strtoupper(trim((string) $row[$unitCol])) : ($matchedHs?->satuan ?? 'CTN'),
                'berat_netto' => $weightCol ? (float) ($row[$weightCol] ?? 0) : 0,
                'berat_bruto' => $weightCol ? (float) ($row[$weightCol] ?? 0) : 0,
                'nilai_fob' => $valueCol ? (float) ($row[$valueCol] ?? 0) : 0,
                'tarif_bm_persen' => (float) ($matchedHs?->duty_bm ?? 5),
                'tarif_ppn_persen' => (float) ($matchedHs?->duty_ppn ?? 11),
                'tarif_pph_persen' => (float) ($matchedHs?->duty_pph ?? 2.5),
                'has_lartas' => (bool) ($matchedHs?->has_lartas ?? false),
            ]);

            $imported++;
        }

        if ($imported === 0) {
            return back()->with('error', 'Tidak ada baris item yang valid ditemukan pada Packing List Excel.');
        }

        $shipment->update([
            'total_kemasan' => (int) $shipment->items()->sum('jumlah_kemasan'),
            'total_bruto' => (float) $shipment->items()->sum('berat_bruto'),
            'total_netto' => (float) $shipment->items()->sum('berat_netto'),
            'total_nilai_valuta' => (float) $shipment->items()->sum('nilai_fob'),
        ]);

        return back()->with('success', "Berhasil mengimpor {$imported} item Packing List Excel ({$matchedHsCount} cocok otomatis dengan master HS Code).");
    }
}

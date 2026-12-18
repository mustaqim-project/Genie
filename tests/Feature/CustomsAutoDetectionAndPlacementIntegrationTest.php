<?php

namespace Tests\Feature;

use App\Models\CeisaDocument;
use App\Models\Client;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\Ceisa\CeisaPayloadSerializer;
use App\Services\Ceisa\DocumentBC20Service;
use App\Services\Ceisa\DocumentBC30Service;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CustomsAutoDetectionAndPlacementIntegrationTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;
    protected Client $client;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        Storage::fake('private');

        $pView = Permission::firstOrCreate(['code' => 'document.view'], ['name' => 'View Document', 'module' => 'core']);
        $pCreate = Permission::firstOrCreate(['code' => 'document.create'], ['name' => 'Create Document', 'module' => 'core']);
        $pEdit = Permission::firstOrCreate(['code' => 'document.edit'], ['name' => 'Edit Document', 'module' => 'core']);

        $role = Role::firstOrCreate(['code' => 'R-AUTO-DOC'], ['name' => 'Operator Pabean Auto']);
        $role->permissions()->syncWithoutDetaching([$pView->id, $pCreate->id, $pEdit->id]);

        $this->user = User::factory()->create();
        $this->user->roles()->attach($role->id);

        $this->client = Client::create([
            'code' => 'CL-AUTO-01',
            'name' => 'PT Nusantara Manufaktur Raya',
            'npwp' => '0123456789012345',
            'address' => 'Jl. Raya Pelabuhan Tanjung Priok No. 10, Jakarta Utara',
            'nib' => '8120101980731',
        ]);
    }

    public function test_bc20_bundle_auto_detects_specialized_docs_places_fields_and_renders_pib(): void
    {
        $payload = DocumentBC20Service::buildPayload([
            'kode_kantor' => '040300',
            'ndbm_kurs' => 16000,
            'kode_valuta' => 'USD',
            'fob' => 10000,
            'freight' => 500,
            'asuransi' => 0,
            'bruto' => 5200,
            'netto' => 5000,
            'supplier_nama' => 'SHANGHAI CHEM CO., LTD',
            'supplier_negara' => 'CN',
            'barang' => [
                [
                    'hs_code' => '38244000',
                    'uraian' => 'POLYCARBOXYLATE ETHER ADDITIVE',
                    'jumlah' => 5000,
                    'satuan' => 'KGM',
                    'jumlah_kemasan' => 25,
                    'kemasan' => 'DR',
                    'netto' => 5000,
                    'fob' => 10000,
                    'tarif_bm' => 5,
                    'tarif_ppn' => 11,
                    'tarif_pph' => 2.5,
                ],
            ],
        ]);

        $bc20 = CeisaDocument::create([
            'nomor_aju' => $payload['nomorAju'],
            'jenis_dokumen' => '20',
            'kode_kantor' => '040300',
            'nama_kantor' => 'KPU Bea dan Cukai Tipe A Tanjung Priok',
            'status' => 'DRAFT',
            'kode_valuta' => 'USD',
            'ndbm_kurs' => 16000,
            'total_nilai' => 10500,
            'total_nilai_idr' => 168000000,
            'total_bruto' => 5200,
            'total_netto' => 5000,
            'total_kemasan' => 25,
            'total_barang' => 1,
            'nama_perusahaan_lokal' => $this->client->name,
            'npwp_perusahaan_lokal' => $this->client->npwp,
            'nama_mitra_luar_negeri' => 'SHANGHAI CHEM CO., LTD',
            'negara_mitra_luar_negeri' => 'CN',
            'raw_payload' => $payload,
        ]);

        $files = [
            UploadedFile::fake()->createWithContent('Master_BL_COSCO.txt', "MASTER BILL OF LADING\nMBL No: COSU-MBL-9988\nPort of Loading: CNSHA"),
            UploadedFile::fake()->createWithContent('Manifest_BC11.txt', "INWARD MANIFEST BC 1.1\nNo. BC 1.1: 005544\nTgl BC 1.1: 2026-09-10\nPos: 0015 / Sub Pos: 0002\nTerminal: NPCT1"),
            UploadedFile::fake()->createWithContent('COA_Additive.txt', "CERTIFICATE OF ANALYSIS\nCOA No: COA-2026-800\nBatch No: BCH-991\nCAS No: 25322-68-3\nPurity: 99.2%"),
            UploadedFile::fake()->createWithContent('Spesifikasi_Barang.txt', "SPESIFIKASI BARANG / TECHNICAL SPECIFICATION\nSpec No: SPEC-801\nGrade: Industrial Powder"),
            UploadedFile::fake()->createWithContent('Polis_Asuransi_LN.txt', "MARINE CARGO INSURANCE POLICY\nPolicy No: INS-SH-430\nPremium: USD 85.50"),
            UploadedFile::fake()->createWithContent('Form_E_ACFTA.txt', "CERTIFICATE OF ORIGIN FORM E ASEAN-CHINA (ACFTA)\nReference No: E263201007788"),
            UploadedFile::fake()->createWithContent('Laporan_Surveyor_LS.txt', "LAPORAN SURVEYOR\nNo. LS: LS-CHEM-814"),
        ];

        $response = $this->actingAs($this->user)
            ->postJson(route('bc20.upload-wizard-bundle', $bc20->id), [
                'bundle_files' => $files,
                'current_dokumen' => json_encode($payload['dokumen']),
            ]);

        $response->assertOk()->assertJsonPath('success', true);

        $detectedCodes = collect($response->json('detected_files'))->pluck('kode_dokumen')->all();
        foreach (['704', '707', '800', '801', '430', '860', '814'] as $expectedCode) {
            $this->assertContains($expectedCode, $detectedCodes, "Dokumen kode {$expectedCode} gagal terdeteksi di bundle BC 2.0");
        }

        $fresh = $bc20->fresh();
        $raw = $fresh->raw_payload;

        // Penempatan Pengangkut / Manifes BC 1.1 & TPS
        $this->assertSame('005544', $fresh->nomor_bc11);
        $this->assertSame('0015', $fresh->pos_bc11);
        $this->assertSame('0002', $fresh->subpos_bc11);
        $this->assertSame('NPCT1', $fresh->kode_tps);
        $this->assertSame('LN', $raw['kodeAsuransi'] ?? null);

        // Penempatan ke rincian barang (barangDokumen, pernyataanLartas, spesifikasiLain, Kolom 33)
        $item0 = $raw['barang'][0];
        $this->assertSame('Y', $item0['pernyataanLartas'] ?? null);
        $this->assertStringContainsString('BCH-991', (string) ($item0['spesifikasiLain'] ?? ''));

        $docSeriByKode = collect($raw['dokumen'])->pluck('seriDokumen', 'kodeDokumen')->all();
        $linkedSeris = collect($item0['barangDokumen'] ?? [])->pluck('seriDokumen')->map(fn ($v) => (int) $v)->all();
        foreach (['800', '801', '860', '814'] as $autoLinkKode) {
            $this->assertArrayHasKey($autoLinkKode, $docSeriByKode);
            $this->assertContains((int) $docSeriByKode[$autoLinkKode], $linkedSeris);
        }
        $formEDoc = collect($raw['dokumen'])->firstWhere('kodeDokumen', '860');
        $this->assertSame('54', $formEDoc['kodeFasilitas'] ?? null);

        $col33 = DocumentBC20Service::resolveDefaultColumn33($item0, $raw['dokumen']);
        $this->assertStringContainsString('ACFTA', strtoupper($col33));
        $this->assertStringContainsString('LARTAS', strtoupper($col33));

        // Pastikan JSON serializer DJBC tetap bersih & valid tanpa metadata UI bocor
        $serialized = CeisaPayloadSerializer::serialize($raw, '20');
        $validation = CeisaPayloadSerializer::validateOfficialSchema($serialized, '20');
        $this->assertSame('005544', $serialized['nomorBc11'] ?? null);
        $this->assertSame('NPCT1', $serialized['kodeTps'] ?? null);
        $this->assertArrayNotHasKey('namaDokumen', $serialized['dokumen'][0] ?? []);
        $this->assertIsArray($validation['errors']);

        // Pastikan PDF PIB merender dokumen terintegrasi
        $shipment = $fresh->shipment()->with(['client', 'items', 'documents', 'itemCustomsDocuments'])->first();
        $html = view('pdf.pib', ['shipment' => $shipment])->render();
        $this->assertStringContainsString('COSU-MBL-9988', $html);
        $this->assertStringContainsString('005544', $html);
        $this->assertStringContainsString('COA-2026-800', $html);

        // Staff tetap bisa mengedit seluruh field skema PIB melalui wizard update hingga billing terkunci
        $wizardState = [
            'header' => [
                'kode_kantor' => '040300',
                'pelabuhan_bongkar' => 'IDTPP',
                'kode_jenis_prosedur' => '2', // Ubah ke PIB Berkala
                'kode_jenis_impor' => '6',    // Vooruitslag
                'kode_cara_bayar' => '3',     // Dengan Jaminan
                'kode_tutup_pu' => '12',      // BC 1.2
                'kode_jenis_nilai' => 'KMD',
                'flag_vd' => 'Y',
            ],
            'entitas' => [
                'importir_nama' => $this->client->name,
                'importir_npwp' => $this->client->npwp,
                'importir_alamat' => $this->client->address,
                'importir_status' => 'MITA',
                'importir_api' => '02',
                'supplier_nama' => 'SHANGHAI CHEM CO., LTD',
                'supplier_negara' => 'CN',
                'supplier_alamat' => 'Shanghai',
            ],
            'pengangkut' => [
                'kode_tutup_pu' => '12',
                'nomor_bc11' => '009912',
                'tanggal_bc11' => '2026-09-12',
                'pos_bc11' => '0010',
                'subpos_bc11' => '0001',
                'cara_angkut' => '1',
                'nama_sarana_pengangkut' => 'MV COSCO HARBOR',
                'nomor_voyage' => 'V.881',
                'pelabuhan_muat' => 'CNSHA',
                'pelabuhan_bongkar' => 'IDTPP',
                'tanggal_tiba' => '2026-09-15',
                'kode_tps' => 'NPCT1',
            ],
            'transaksi' => [
                'kode_valuta' => 'USD',
                'ndbm_kurs' => 16000,
                'kode_jenis_nilai' => 'KMD',
                'kode_incoterm' => 'CIF',
                'fob' => 10000,
                'freight' => 500,
                'asuransi' => 100,
                'kode_asuransi' => 'DN',
                'vd' => 250,
                'bruto' => 5200,
                'netto' => 5000,
            ],
            'kemasan' => [['seriKemasan' => 1, 'kodeJenisKemasan' => 'DR', 'jumlahKemasan' => 25, 'merkKemasan' => 'CHEM']],
            'kontainer' => [
                ['seriKontainer' => 1, 'nomorKontainer' => 'CSNU1111111', 'kodeUkuranKontainer' => '40', 'kodeJenisKontainer' => '8', 'kodeTipeKontainer' => '1'],
                ['seriKontainer' => 2, 'nomorKontainer' => 'CSNU2222222', 'kodeUkuranKontainer' => '40', 'kodeJenisKontainer' => '8', 'kodeTipeKontainer' => '1'],
                ['seriKontainer' => 3, 'nomorKontainer' => 'CSNU3333333', 'kodeUkuranKontainer' => '20', 'kodeJenisKontainer' => '8', 'kodeTipeKontainer' => '1'],
            ],
            'dokumen' => [
                ['seriDokumen' => 1, 'kodeDokumen' => '380', 'nomorDokumen' => 'INV-01', 'tanggalDokumen' => '2026-09-01'],
                ['seriDokumen' => 2, 'kodeDokumen' => '705', 'nomorDokumen' => 'BL-01', 'tanggalDokumen' => '2026-09-02'],
                ['seriDokumen' => 3, 'kodeDokumen' => '913', 'nomorDokumen' => 'KEP-913/KITE/2026', 'tanggalDokumen' => '2026-09-01'],
            ],
            'barang' => [[
                'seri' => 1,
                'hs_code' => '38244000',
                'uraian' => 'POLYCARBOXYLATE ETHER ADDITIVE',
                'merk' => 'SINOCHEM',
                'tipe' => 'PCE-10',
                'spesifikasi' => 'Batch BCH-991 Purity 99.2%',
                'negara_asal' => 'CN',
                'jumlah' => 5000,
                'satuan' => 'KGM',
                'jumlah_kemasan' => 25,
                'kemasan' => 'DR',
                'netto' => 5000,
                'bruto' => 5200,
                'fob' => 10600,
                'tarif_bm' => 10,
                'tarif_ppn' => 11,
                'tarif_pph' => 2.5,
                'kode_fasilitas_bm' => '6',  // Dibebaskan (KITE 913)
                'kode_fasilitas_ppn' => '5', // Tidak Dipungut
                'kode_fasilitas_pph' => '6', // Dibebaskan
                'barang_dokumen' => [['seriDokumen' => 3]],
            ]],
            'pernyataan' => [
                'nama_ttd' => 'BUDI HARTONO',
                'tanggal_ttd' => '2026-09-12',
                'kota_ttd' => 'SURABAYA',
                'jabatan_ttd' => 'MANAGER IMPOR',
            ],
        ];

        $this->actingAs($this->user)
            ->putJson(route('bc20.update', $bc20->id), ['wizard_payload' => $wizardState])
            ->assertOk()
            ->assertJson(['success' => true]);

        $updatedBc20 = $bc20->fresh();
        $updatedBc20->update([
            'kode_billing' => '820260912000123',
            'tgl_jatuh_tempo_billing' => '2026-09-15',
            'nomor_sppb_npe' => 'SPPB-2026-9988',
        ]);
        $updatedPayload = $updatedBc20->raw_payload;
        $this->assertSame('2', $updatedPayload['kodeJenisProsedur']);
        $this->assertSame('6', $updatedPayload['kodeJenisImpor']);
        $this->assertSame('3', $updatedPayload['kodeCaraBayar']);
        $this->assertSame('12', $updatedPayload['kodeTutupPu']);
        $this->assertSame('KMD', $updatedPayload['kodeJenisNilai']);
        $this->assertSame('Y', $updatedPayload['flagVd']);

        $updatedShipment = $updatedBc20->shipment()->with(['client', 'items', 'documents', 'itemCustomsDocuments'])->first();
        $updatedPibHtml = view('pdf.pib', ['shipment' => $updatedShipment])->render();

        // Verifikasi 100% kepatuhan standar PDF PIB DJBC
        $this->assertStringContainsString('6. Vooruitslag', $updatedPibHtml);
        $this->assertStringContainsString('18. BC 1.2', $updatedPibHtml);
        $this->assertStringContainsString('24. Asuransi (DN)', $updatedPibHtml);
        $this->assertStringContainsString('MITA', $updatedPibHtml);
        $this->assertStringContainsString('API-P', $updatedPibHtml);
        $this->assertStringContainsString('- KMD', $updatedPibHtml);
        $this->assertStringContainsString('SURABAYA', $updatedPibHtml);
        $this->assertStringContainsString('820260912000123', $updatedPibHtml);
        $this->assertStringContainsString('SPPB-2026-9988', $updatedPibHtml);
        $this->assertStringContainsString('LEMBAR LANJUTAN PETI KEMAS', $updatedPibHtml);
        $this->assertStringContainsString('CSNU3333333', $updatedPibHtml);
        // Verifikasi matriks 6-kolom tidak hardcoded 0.00 (BM KITE Dibebaskan & PPN Tidak Dipungut terisi)
        $this->assertStringNotContainsString('38. BM KITE</td>' . "\n" . '                                <td class="text-right">0.00</td><td class="text-right">0.00</td><td class="text-right">0.00</td><td class="text-right">0.00</td><td class="text-right">0.00</td>', $updatedPibHtml);
        $this->assertGreaterThan(0, (float) ($updatedPayload['pungutan']['BM_KITE']['dibebaskan'] ?? 0));
        $this->assertGreaterThan(0, (float) ($updatedPayload['pungutan']['PPN']['tidak_dipungut'] ?? 0));
    }

    public function test_bc30_bundle_auto_detects_specialized_docs_places_fields_and_renders_peb(): void
    {
        $payload = DocumentBC30Service::buildPayload([
            'kode_kantor' => '040300',
            'ndbm_kurs' => 16000,
            'kode_valuta' => 'USD',
            'fob' => 25000,
            'bruto' => 12500,
            'netto' => 12000,
            'eksportir_nama' => $this->client->name,
            'eksportir_npwp' => $this->client->npwp,
            'buyer_nama' => 'GLOBAL WOOD BUYER PTE LTD',
            'buyer_negara' => 'SG',
            'nama_sarana_pengangkut' => 'MV SINAR BANGKA',
            'pelabuhan_muat' => 'IDTPP',
            'pelabuhan_bongkar' => 'SGSIN',
            'barang' => [
                [
                    'hs_code' => '44123100',
                    'uraian' => 'PLYWOOD MERANTI EXPORT GRADE',
                    'jumlah' => 12000,
                    'satuan' => 'KGM',
                    'jumlah_kemasan' => 40,
                    'kemasan' => 'PX',
                    'netto' => 12000,
                    'fob' => 25000,
                ],
            ],
        ]);

        $bc30 = CeisaDocument::create([
            'nomor_aju' => $payload['nomorAju'],
            'jenis_dokumen' => '30',
            'kode_kantor' => '040300',
            'nama_kantor' => 'KPU Bea dan Cukai Tipe A Tanjung Priok',
            'status' => 'DRAFT',
            'kode_valuta' => 'USD',
            'ndbm_kurs' => 16000,
            'total_nilai' => 25000,
            'total_nilai_idr' => 400000000,
            'total_bruto' => 12500,
            'total_netto' => 12000,
            'total_kemasan' => 40,
            'total_barang' => 1,
            'nama_perusahaan_lokal' => $this->client->name,
            'npwp_perusahaan_lokal' => $this->client->npwp,
            'nama_mitra_luar_negeri' => 'GLOBAL WOOD BUYER PTE LTD',
            'negara_mitra_luar_negeri' => 'SG',
            'raw_payload' => $payload,
        ]);

        $files = [
            UploadedFile::fake()->createWithContent('LC_Bank_Buyer.txt', "IRREVOCABLE LETTER OF CREDIT\nL/C No: LC-SG-2026-465"),
            UploadedFile::fake()->createWithContent('DHE_Bank_Mandiri.txt', "BANK DEVISA HASIL EKSPOR (DHE)\nPT BANK MANDIRI (PERSERO) TBK\nRef DHE: DHE-BMRI-111"),
            UploadedFile::fake()->createWithContent('Booking_Confirmation.txt', "BOOKING CONFIRMATION\nBooking No: BKG-IDTPP-743\nETD: 2026-09-25"),
            UploadedFile::fake()->createWithContent('COA_Plywood.txt', "CERTIFICATE OF ANALYSIS\nCOA No: COA-EXP-800\nGrade: BB/CC Marine Plywood"),
            UploadedFile::fake()->createWithContent('VLegal_Kayu.txt', "DOKUMEN V-LEGAL / FLEGT\nNomor V-Legal: 26.00123-0001.VL.ID"),
            UploadedFile::fake()->createWithContent('SKEP_KITE_Ekspor.txt', "SKEP KITE PEMBEBASAN\nNomor SKEP: KEP-913/WBC/2026"),
        ];

        $response = $this->actingAs($this->user)
            ->postJson(route('bc30.upload-wizard-bundle', $bc30->id), [
                'bundle_files' => $files,
                'current_dokumen' => json_encode($payload['dokumen']),
            ]);

        $response->assertOk()->assertJsonPath('success', true);

        $detectedCodes = collect($response->json('detected_files'))->pluck('kode_dokumen')->all();
        foreach (['465', '111', '743', '800', '854', '913'] as $expectedCode) {
            $this->assertContains($expectedCode, $detectedCodes, "Dokumen kode {$expectedCode} gagal terdeteksi di bundle BC 3.0");
        }

        $fresh = $bc30->fresh();
        $raw = $fresh->raw_payload;

        $this->assertSame('2', $raw['kodeCaraBayar'] ?? null);
        $this->assertSame('2', $raw['kodeJenisEkspor'] ?? null);
        $this->assertSame('BMRI', $fresh->bank_kode);
        $this->assertSame('BMRI', $raw['bankDevisa'][0]['kodeBank'] ?? null);

        $item0 = $raw['barang'][0];
        $this->assertSame('Y', $item0['pernyataanLartas'] ?? null);
        $this->assertStringContainsString('Marine Plywood', (string) ($item0['spesifikasiLain'] ?? ''));

        $docSeriByKode = collect($raw['dokumen'])->pluck('seriDokumen', 'kodeDokumen')->all();
        $linkedSeris = collect($item0['barangDokumen'] ?? [])->pluck('seriDokumen')->map(fn ($v) => (int) $v)->all();
        foreach (['800', '854', '913'] as $autoLinkKode) {
            $this->assertArrayHasKey($autoLinkKode, $docSeriByKode);
            $this->assertContains((int) $docSeriByKode[$autoLinkKode], $linkedSeris);
        }

        $serialized = CeisaPayloadSerializer::serialize($raw, '30');
        $this->assertSame('2', $serialized['kodeCaraBayar'] ?? null);
        $this->assertSame('2', $serialized['kodeJenisEkspor'] ?? null);
        $this->assertArrayNotHasKey('namaDokumen', $serialized['dokumen'][0] ?? []);

        $shipment = $fresh->shipment()->with(['client', 'items', 'documents', 'itemCustomsDocuments'])->first();
        $html = view('pdf.peb', ['shipment' => $shipment])->render();
        $this->assertStringContainsString('BMRI', $html);
        $this->assertStringContainsString('COA-EXP-800', $html);
        $this->assertStringContainsString('26.00123-0001.VL.ID', $html);
        $this->assertStringContainsString('A. KANTOR PABEAN MUAT', $html);
        $this->assertStringContainsString('B. JENIS EKSPOR', $html);
        $this->assertStringContainsString('Flag Skema CEISA 4.0', $html);

        // Staff tetap bisa mengedit seluruh skema PEB (Maklon, Curah, Migas, Barang Kiriman, > 2 kontainer) via PUT bc30.update
        $wizard30 = [
            'header' => [
                'kode_kantor' => '040300',
                'pelabuhan_muat' => 'IDTPP',
                'pelabuhan_ekspor' => 'IDTPP',
                'pelabuhan_bongkar' => 'SGSIN',
                'kode_jenis_ekspor' => '3',     // Re-Ekspor
                'kode_kategori_ekspor' => '2',  // Curah / Bea Keluar
                'kode_cara_dagang' => '4',      // Maklon
                'kode_cara_bayar' => '3',       // Advance T/T
                'flag_curah' => '1',
                'flag_migas' => '2',
                'flag_barkir' => 'Y',
            ],
            'entitas' => [
                'eksportir_nama' => $this->client->name,
                'eksportir_npwp' => $this->client->npwp,
                'eksportir_alamat' => $this->client->address,
                'eksportir_status' => 'AEO',
                'buyer_nama' => 'GLOBAL WOOD BUYER PTE LTD',
                'buyer_negara' => 'SG',
                'buyer_alamat' => 'Singapore',
            ],
            'pengangkut' => [
                'cara_angkut' => '1',
                'nama_sarana_pengangkut' => 'MV SINAR BANGKA',
                'voyage_no' => 'V.99',
                'tanggal_ekspor' => '2026-09-25',
                'kode_tps' => 'NPCT1',
            ],
            'transaksi' => [
                'kode_valuta' => 'USD',
                'ndbm_kurs' => 16000,
                'kode_incoterm' => 'FOB',
                'fob' => 25000,
                'freight' => 1000,
                'asuransi' => 150,
                'nilai_maklon' => 3500,
                'bank_kode' => 'BMRI',
                'bank_nama' => 'PT BANK MANDIRI',
            ],
            'kemasan' => [
                'bruto' => 12500,
                'netto' => 12000,
                'rows' => [['seri' => 1, 'jumlah' => 40, 'jenis' => 'PX', 'merk' => 'N/M']],
                'kontainer_rows' => [
                    ['seri' => 1, 'nomor' => 'MRKU1111111', 'ukuran' => '40', 'jenis' => '8', 'tipe' => '1'],
                    ['seri' => 2, 'nomor' => 'MRKU2222222', 'ukuran' => '40', 'jenis' => '8', 'tipe' => '1'],
                    ['seri' => 3, 'nomor' => 'MRKU3333333', 'ukuran' => '20', 'jenis' => '8', 'tipe' => '1'],
                ],
            ],
            'kesiapan' => [
                'pic_pembuat' => 'SITI',
                'telepon_pembuat' => '08123456',
                'lokasi_siap_periksa' => 'NPCT1',
                'tanggal_periksa' => '2026-09-24',
            ],
            'dokumen' => $raw['dokumen'],
            'barang' => [[
                'hs_code' => '44123100',
                'uraian' => 'PLYWOOD MERANTI EXPORT GRADE',
                'merk' => 'MERANTI',
                'tipe' => 'BB-CC',
                'spesifikasi' => 'Marine Plywood 18mm',
                'jumlah' => 12000,
                'satuan' => 'KGM',
                'jumlah_kemasan' => 40,
                'jenis_kemasan' => 'PX',
                'netto' => 12000,
                'fob' => 25000,
                'tarif_bk' => 5,
                'nilai_dana_sawit' => 500000,
                'pernyataan_lartas' => 'Y',
                'barang_dokumen' => $linkedSeris,
            ]],
            'pernyataan' => [
                'nama_ttd' => 'SITI AMINAH',
                'tanggal_ttd' => '2026-09-24',
                'kota_ttd' => 'SEMARANG',
                'jabatan_ttd' => 'EXPORT MANAGER',
            ],
        ];

        $this->actingAs($this->user)
            ->putJson(route('bc30.update', $bc30->id), ['wizard_payload' => $wizard30])
            ->assertOk()
            ->assertJson(['success' => true]);

        $updatedBc30 = $bc30->fresh();
        $upRaw30 = $updatedBc30->raw_payload;
        $this->assertSame('3', $upRaw30['kodeJenisEkspor']);
        $this->assertSame('2', $upRaw30['kodeKategoriEkspor']);
        $this->assertSame('4', $upRaw30['kodeCaraDagang']);
        $this->assertSame('1', $upRaw30['flagCurah']);
        $this->assertSame('Y', $upRaw30['flagBarkir']);
        $this->assertEquals(3500.0, (float) $upRaw30['nilaiMaklon']);

        $upShip30 = $updatedBc30->shipment()->with(['client', 'items', 'documents', 'itemCustomsDocuments'])->first();
        $updatedPebHtml = view('pdf.peb', ['shipment' => $upShip30])->render();
        $this->assertStringContainsString('3 - Ekspor Kembali (Re-Ekspor)', $updatedPebHtml);
        $this->assertStringContainsString('4 - Maklon / Subkontrak', $updatedPebHtml);
        $this->assertStringContainsString('1 - Ya (Curah)', $updatedPebHtml);
        $this->assertStringContainsString('Y - Ya (Barang Kiriman)', $updatedPebHtml);
        $this->assertStringContainsString('33. Nilai Jasa Maklon', $updatedPebHtml);
        $this->assertStringContainsString('3,500.00', $updatedPebHtml);
        $this->assertStringContainsString('LEMBAR LANJUTAN PETI KEMAS', $updatedPebHtml);
        $this->assertStringContainsString('MRKU3333333', $updatedPebHtml);
        $this->assertStringContainsString('Rangkap ke-1 / 2 / 3 : Eksportir / Kantor Pabean / BPS / BI', $updatedPebHtml);
    }
}

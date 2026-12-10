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
        foreach (['704', '707', '800', '801', '430', '861', '814'] as $expectedCode) {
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
        foreach (['800', '801', '861', '814'] as $autoLinkKode) {
            $this->assertArrayHasKey($autoLinkKode, $docSeriByKode);
            $this->assertContains((int) $docSeriByKode[$autoLinkKode], $linkedSeris);
        }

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
    }
}

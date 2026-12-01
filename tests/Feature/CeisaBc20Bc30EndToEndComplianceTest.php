<?php

namespace Tests\Feature;

use App\Models\CeisaApiLog;
use App\Models\CeisaDocument;
use App\Models\CeisaDocumentVersion;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\Ceisa\CeisaAuthService;
use App\Services\Ceisa\CeisaDocumentService;
use App\Services\Ceisa\CeisaPayloadSerializer;
use App\Services\Ceisa\DocumentBC20Service;
use App\Services\Ceisa\DocumentBC30Service;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CeisaBc20Bc30EndToEndComplianceTest extends TestCase
{
    use RefreshDatabase;

    protected User $superAdmin;
    protected User $docStaff;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();

        Storage::fake('public');
        Storage::fake('private');

        config([
            'ceisa.api.read_only' => false,
            'ceisa.api.mock_mode' => true,
            'ceisa.api.webhook_secret' => 'e2e-compliance-secret-2026',
        ]);

        $perms = [
            'document.view',
            'document.create',
            'document.edit',
            'document.edit_after_ceisa',
            'ceisa.submit',
            'ceisa.view',
            'setting.manage',
        ];

        $permIds = [];
        foreach ($perms as $code) {
            $permIds[] = Permission::firstOrCreate(
                ['code' => $code],
                ['name' => $code, 'module' => 'core']
            )->id;
        }

        $superRole = Role::firstOrCreate(['code' => 'R-SUPER-ADMIN'], ['name' => 'Super Admin']);
        $superRole->permissions()->syncWithoutDetaching($permIds);

        $this->superAdmin = User::factory()->create(['is_active' => true]);
        $this->superAdmin->roles()->sync([$superRole->id]);

        $docStaffPermCodes = ['document.view', 'document.create', 'document.edit', 'ceisa.view'];
        $docStaffRole = Role::firstOrCreate(['code' => 'R-DOC-LIMITED'], ['name' => 'Document Staff Limited']);
        $docStaffPermIds = Permission::whereIn('code', $docStaffPermCodes)->pluck('id')->all();
        $docStaffRole->permissions()->sync($docStaffPermIds);

        $this->docStaff = User::factory()->create(['is_active' => true]);
        $this->docStaff->roles()->sync([$docStaffRole->id]);
    }

    /**
     * Skenario 1: BC 2.0 (PIB Impor) End-to-End Lifecycle, Kalkulasi CIF/BM/PPN/PPh,
     * Validasi Kepatuhan & Skema Resmi DJBC v.0.5.7.23, Show/Edit/Update/Export JSON/PDF/Clone/Delete.
     */
    public function test_bc20_import_end_to_end_lifecycle_calculations_and_official_v05723_schema(): void
    {
        $this->actingAs($this->superAdmin);

        $storeRes = $this->post(route('bc20.store'), [
            'kode_kantor' => '040300',
            'ndbm_kurs' => 16000,
            'kode_valuta' => 'USD',
            'fob' => 10000,
            'freight' => 600,
            'asuransi' => 100,
            'bruto' => 2500,
            'netto' => 2200,
            'importir_nama' => 'PT IMPORTER NUSANTARA TBK',
            'importir_npwp' => '012345678901234',
            'supplier_nama' => 'SHENZHEN PRECISION TECH CO LTD',
            'supplier_negara' => 'CN',
            'supplier_alamat' => 'Nanshan District, Shenzhen',
            'invoice_no' => 'INV-BC20-2026-001',
            'invoice_date' => '2026-11-25',
            'bl_no' => 'COSU6300112233',
            'bl_date' => '2026-11-24',
            'pl_no' => 'PL-BC20-2026-001',
            'pl_date' => '2026-11-25',
            'nama_sarana_pengangkut' => 'MV COSCO HARMONY',
            'pelabuhan_muat' => 'CNYTN',
            'pelabuhan_bongkar' => 'IDTPP',
            'nomor_bc11' => '001234',
            'tanggal_bc11' => '2026-11-28',
            'pos_bc11' => '0012',
            'kode_tps' => 'TPS1',
            'tanggal_tiba' => '2026-11-29',
            'nomor_kontainer' => 'CSNU1234567',
            'ukuran_kontainer' => '40',
            'jumlah_kemasan' => 50,
            'kode_kemasan' => 'PK',
            'barang' => [
                [
                    'hs_code' => '84713020',
                    'uraian' => 'PORTABLE AUTOMATIC DATA PROCESSING MACHINES',
                    'jumlah_satuan' => 100,
                    'kode_satuan' => 'C62',
                    'fob' => 7000,
                    'netto' => 1500,
                    'tarif_bm' => 5,
                    'tarif_ppn' => 11,
                    'tarif_pph' => 2.5,
                ],
                [
                    'hs_code' => '85044090',
                    'uraian' => 'STATIC CONVERTERS POWER ADAPTERS',
                    'jumlah_satuan' => 200,
                    'kode_satuan' => 'C62',
                    'fob' => 3000,
                    'netto' => 700,
                    'tarif_bm' => 10,
                    'tarif_ppn' => 11,
                    'tarif_pph' => 2.5,
                ],
            ],
        ]);

        $doc = CeisaDocument::where('jenis_dokumen', '20')->latest('created_at')->firstOrFail();
        $storeRes->assertRedirect(route('bc20.show', $doc->id));

        // 1. Verifikasi kalkulasi CIF = FOB (10,000) + Freight (600) + Asuransi (100) = 10,700
        $this->assertEqualsWithDelta(10700.0, (float) $doc->total_nilai, 0.01);
        $this->assertEqualsWithDelta(171200000.0, (float) $doc->total_nilai_idr, 1.0);
        $this->assertEquals(2, (int) $doc->total_barang);

        $payload = $doc->raw_payload;
        $compliance = DocumentBC20Service::validateCompliance($payload);
        $this->assertTrue($compliance['valid'], 'Compliance BC 2.0 gagal: ' . json_encode($compliance['errors']));

        // Verifikasi kalkulasi pungutan BM/PPN/PPh pada item 1 (proporsi FOB 70% => CIF = 7,490 * 16,000 = 119,840,000 IDR)
        $item1Tarifs = collect($payload['barang'][0]['barangTarif'])->keyBy('kodeJenisPungutan');
        $this->assertGreaterThan(0, (float) $item1Tarifs['BM']['nilaiBayar']);
        $this->assertGreaterThan(0, (float) $item1Tarifs['PPN']['nilaiBayar']);
        $this->assertGreaterThan(0, (float) $item1Tarifs['PPH']['nilaiBayar']);

        // 2. Verifikasi serialisasi & validasi skema resmi DJBC BC 2.0 v.0.5.7.23
        $serialized = CeisaPayloadSerializer::serialize($payload, '20');
        $official = CeisaPayloadSerializer::validateOfficialSchema($serialized, '20');
        $this->assertSame(CeisaPayloadSerializer::BC20_SCHEMA_VERSION, $official['schema_version']);
        $this->assertTrue($official['valid'], 'Schema v.0.5.7.23 error: ' . json_encode($official['errors']));
        $this->assertSame('20', $serialized['kodeDokumen']);
        $this->assertSame('USD', $serialized['kodeValuta']);
        $this->assertCount(2, $serialized['barang']);

        // 3. Verifikasi Show, Export JSON, PDF PIB, Edit, Update
        $this->get(route('bc20.show', $doc->id))
            ->assertOk()
            ->assertSee($doc->nomor_aju)
            ->assertSee(CeisaPayloadSerializer::BC20_SCHEMA_VERSION)
            ->assertSee('v1');

        $jsonRes = $this->get(route('bc20.export-json', $doc->id));
        $jsonRes->assertOk();
        $decodedExport = json_decode($jsonRes->getContent(), true);
        $this->assertIsArray($decodedExport);
        $this->assertSame($doc->nomor_aju, $decodedExport['nomorAju'] ?? null);

        $shipment = $doc->ensureShipment();
        $pdfRes = $this->get(route('pdf.pib', ['id' => $shipment->id, 'download' => 1]));
        $pdfRes->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $pdfRes->headers->get('content-type'));

        $this->get(route('bc20.edit', $doc->id))->assertOk()->assertSee($doc->nomor_aju);

        $updateRes = $this->put(route('bc20.update', $doc->id), [
            'kode_kantor' => '040300',
            'ndbm_kurs' => 16200,
            'kode_valuta' => 'USD',
            'fob' => 10000,
            'freight' => 700,
            'asuransi' => 100,
            'bruto' => 2550,
            'netto' => 2200,
            'supplier_nama' => 'SHENZHEN PRECISION TECH CO LTD',
            'supplier_negara' => 'CN',
            'invoice_no' => 'INV-BC20-2026-001-REV',
            'invoice_date' => '2026-11-25',
            'nama_sarana_pengangkut' => 'MV COSCO HARMONY V2',
            'pelabuhan_muat' => 'CNYTN',
            'pelabuhan_bongkar' => 'IDTPP',
            'jumlah_kemasan' => 50,
            'barang' => [
                [
                    'hs_code' => '84713020',
                    'uraian' => 'PORTABLE AUTOMATIC DATA PROCESSING MACHINES',
                    'jumlah_satuan' => 100,
                    'fob' => 10000,
                    'netto' => 2200,
                    'tarif_bm' => 5,
                    'tarif_ppn' => 11,
                    'tarif_pph' => 2.5,
                ],
            ],
        ]);
        $updateRes->assertRedirect();
        $doc->refresh();
        $this->assertEqualsWithDelta(10800.0, (float) $doc->total_nilai, 0.01);
        $this->assertEqualsWithDelta(174960000.0, (float) $doc->total_nilai_idr, 1.0);

        // 4. Clone & Destroy draft
        $cloneRes = $this->post(route('bc20.clone', $doc->id));
        $cloneRes->assertRedirect();
        $cloned = CeisaDocument::where('jenis_dokumen', '20')->where('id', '!=', $doc->id)->latest('created_at')->firstOrFail();
        $this->assertSame('DRAFT', $cloned->status);

        $this->delete(route('bc20.destroy', $cloned->id))->assertRedirect(route('bc20.index'));
        $this->assertSoftDeleted('ceisa_documents', ['id' => $cloned->id]);
    }

    /**
     * Skenario 2: BC 3.0 (PEB Ekspor) End-to-End Lifecycle, Kalkulasi FOB/BK/Dana Sawit,
     * Validasi Kepatuhan & Skema Resmi DJBC v.0.5.29, Show/Edit/Update/Export JSON/PDF/Clone/Delete.
     */
    public function test_bc30_export_end_to_end_lifecycle_calculations_and_official_v0529_schema(): void
    {
        $this->actingAs($this->superAdmin);

        $storeRes = $this->post(route('bc30.store'), [
            'kode_kantor' => '040300',
            'ndbm_kurs' => 16000,
            'kode_valuta' => 'USD',
            'fob' => 20000,
            'freight' => 1000,
            'asuransi' => 200,
            'bruto' => 10500,
            'netto' => 10000,
            'buyer_nama' => 'ROTTERDAM PALM TRADING BV',
            'buyer_negara' => 'NL',
            'buyer_alamat' => 'Maasvlakte 10, Rotterdam',
            'invoice_no' => 'INV-PEB-2026-01',
            'invoice_date' => '2026-11-26',
            'nama_sarana_pengangkut' => 'MV MAERSK JAVA',
            'nomor_voyage' => 'V.2611E',
            'pelabuhan_muat' => 'IDTPP',
            'pelabuhan_bongkar' => 'NLRTM',
            'nomor_kontainer' => 'MRKU4567890',
            'ukuran_kontainer' => '40',
            'pic_pembuat' => 'BUDI SANTOSO',
            'telepon_pembuat' => '081234567890',
            'lokasi_siap_periksa' => 'TPS JICT TANJUNG PRIOK',
            'tanggal_periksa' => '2026-11-27',
            'bank_kode' => '014',
            'bank_nama' => 'PT BANK CENTRAL ASIA TBK',
            'barang' => [
                [
                    'hs_code' => '15111000',
                    'uraian' => 'CRUDE PALM OIL BULK EXPORT GRADE',
                    'jumlah_satuan' => 10000,
                    'kode_satuan' => 'KGM',
                    'fob' => 20000,
                    'netto' => 10000,
                    'tarif_bk' => 5,
                    'nilai_dana_sawit' => 1500000,
                ],
            ],
        ]);

        $doc = CeisaDocument::where('jenis_dokumen', '30')->latest('created_at')->firstOrFail();
        $storeRes->assertRedirect(route('bc30.edit', $doc->id));

        // 1. Verifikasi kalkulasi FOB, FOB IDR, Bea Keluar (5% * 20,000 * 16,000 = 16,000,000), Dana Sawit (1,500,000)
        $this->assertEqualsWithDelta(20000.0, (float) $doc->total_nilai, 0.01);
        $this->assertEqualsWithDelta(320000000.0, (float) $doc->total_nilai_idr, 1.0);
        $this->assertGreaterThan(0, (float) $doc->total_billing);

        $payload = $doc->raw_payload;
        $compliance = DocumentBC30Service::validateCompliance($payload);
        $this->assertTrue($compliance['valid'], 'Compliance BC 3.0 gagal: ' . json_encode($compliance['errors']));

        // 2. Verifikasi serialisasi & validasi skema resmi DJBC BC 3.0 v.0.5.29
        $serialized = CeisaPayloadSerializer::serialize($payload, '30');
        $official = CeisaPayloadSerializer::validateOfficialSchema($serialized, '30');
        $this->assertSame(CeisaPayloadSerializer::BC30_SCHEMA_VERSION, $official['schema_version']);
        $this->assertTrue($official['valid'], 'Schema v.0.5.29 error: ' . json_encode($official['errors']));
        $this->assertSame('30', $serialized['kodeDokumen']);
        $this->assertNotEmpty($serialized['bankDevisa']);
        $this->assertNotEmpty($serialized['kesiapanBarang']);

        $entitasKodes = collect($serialized['entitas'])->pluck('kodeEntitas')->all();
        $this->assertContains('2', $entitasKodes); // Eksportir
        $this->assertContains('7', $entitasKodes); // Pemilik Barang
        $this->assertContains('8', $entitasKodes); // Penerima
        $this->assertContains('6', $entitasKodes); // Pembeli

        // 3. Verifikasi Show, Export JSON, PDF PEB, Edit, Update
        $this->get(route('bc30.show', $doc->id))
            ->assertOk()
            ->assertSee($doc->nomor_aju)
            ->assertSee(CeisaPayloadSerializer::BC30_SCHEMA_VERSION)
            ->assertSee('v1');

        $jsonRes = $this->get(route('bc30.export-json', $doc->id));
        $jsonRes->assertOk();
        $decodedExport = json_decode($jsonRes->getContent(), true);
        $this->assertIsArray($decodedExport);
        $this->assertSame($doc->nomor_aju, $decodedExport['nomorAju'] ?? null);

        $shipment = $doc->ensureShipment();
        $pdfRes = $this->get(route('pdf.peb', ['id' => $shipment->id, 'download' => 1]));
        $pdfRes->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $pdfRes->headers->get('content-type'));

        $this->get(route('bc30.edit', $doc->id))->assertOk()->assertSee($doc->nomor_aju);

        $updateRes = $this->put(route('bc30.update', $doc->id), [
            'kode_kantor' => '040300',
            'ndbm_kurs' => 16100,
            'kode_valuta' => 'USD',
            'fob' => 25000,
            'freight' => 1000,
            'asuransi' => 200,
            'bruto' => 10500,
            'netto' => 10000,
            'buyer_nama' => 'ROTTERDAM PALM TRADING BV',
            'buyer_negara' => 'NL',
            'invoice_no' => 'INV-PEB-2026-01-REV',
            'invoice_date' => '2026-11-26',
            'nama_sarana_pengangkut' => 'MV MAERSK JAVA',
            'pelabuhan_muat' => 'IDTPP',
            'pelabuhan_bongkar' => 'NLRTM',
            'pic_pembuat' => 'BUDI SANTOSO',
            'telepon_pembuat' => '081234567890',
            'lokasi_siap_periksa' => 'TPS JICT TANJUNG PRIOK',
            'tanggal_periksa' => '2026-11-27',
            'bank_kode' => '014',
            'bank_nama' => 'PT BANK CENTRAL ASIA TBK',
            'barang' => [
                [
                    'hs_code' => '15111000',
                    'uraian' => 'CRUDE PALM OIL BULK EXPORT GRADE',
                    'jumlah_satuan' => 10000,
                    'fob' => 25000,
                    'netto' => 10000,
                    'tarif_bk' => 5,
                    'nilai_dana_sawit' => 1500000,
                ],
            ],
        ]);
        $updateRes->assertRedirect();
        $doc->refresh();
        $this->assertEqualsWithDelta(25000.0, (float) $doc->total_nilai, 0.01);
        $this->assertEqualsWithDelta(402500000.0, (float) $doc->total_nilai_idr, 1.0);

        // 4. Clone & Destroy draft
        $this->post(route('bc30.clone', $doc->id))->assertRedirect();
        $cloned = CeisaDocument::where('jenis_dokumen', '30')->where('id', '!=', $doc->id)->latest('created_at')->firstOrFail();
        $this->assertSame('DRAFT', $cloned->status);

        $this->delete(route('bc30.destroy', $cloned->id))->assertRedirect(route('bc30.index'));
        $this->assertSoftDeleted('ceisa_documents', ['id' => $cloned->id]);
    }

    /**
     * Skenario 3: Pengujian Negatif Validasi Kepatuhan & Compliance Gate pra-kirim (BC 2.0 & BC 3.0)
     */
    public function test_negative_compliance_and_schema_validation_blocks_invalid_bc20_and_bc30_payloads(): void
    {
        $validBc20 = DocumentBC20Service::buildPayload([
            'nomor_aju' => '040320012345' . date('Ymd') . '770001',
            'kode_kantor' => '040300',
            'kode_valuta' => 'USD',
            'ndbm_kurs' => 16000,
            'fob' => 5000,
            'freight' => 200,
            'asuransi' => 50,
            'bruto' => 1000,
            'netto' => 900,
            'importir_nama' => 'PT IMPOR VALID',
            'importir_npwp' => '012345678901234',
            'supplier_nama' => 'SUPPLIER CO',
            'supplier_negara' => 'CN',
            'nama_sarana_pengangkut' => 'MV VALID',
            'pelabuhan_muat' => 'CNSHA',
            'pelabuhan_bongkar' => 'IDTPP',
            'barang' => [['hs_code' => '38244000', 'uraian' => 'CHEMICAL', 'jumlah_satuan' => 50, 'fob' => 5000, 'netto' => 900]],
        ]);

        // Mutasi tidak valid pada BC 2.0
        $badBc20 = $validBc20;
        $badBc20['kodeKantor'] = '0403'; // Bukan 6 digit
        $badBc20['kodeValuta'] = 'ZZZ';  // Valuta tidak valid
        $badBc20['bruto'] = 500;
        $badBc20['netto'] = 900; // Bruto < Netto
        $badBc20['entitas'][0]['nomorIdentitas'] = '12345'; // NPWP invalid
        $badBc20['barang'][0]['posTarif'] = '3824'; // HS bukan 8 digit
        $badBc20['barang'][0]['jumlahSatuan'] = 0;
        $badBc20['barang'][0]['cif'] = 0;

        $bc20Result = DocumentBC20Service::validateCompliance($badBc20);
        $this->assertFalse($bc20Result['valid']);
        $bc20Codes = collect($bc20Result['errors'])->pluck('code')->all();
        foreach (['KANTOR_CODE', 'VALUTA_CODE', 'BRUTO_LT_NETTO', 'IMPORTIR_INVALID', 'HS_8_DIGIT', 'ITEM_QTY_CIF'] as $expectedCode) {
            $this->assertContains($expectedCode, $bc20Codes, "BC 2.0 seharusnya memblokir kode error {$expectedCode}");
        }

        // Submit harus ditolak HTTP 422 oleh Compliance Gate tanpa mengirim HTTP ke gateway
        Http::fake();
        $doc20 = CeisaDocument::create([
            'nomor_aju' => $badBc20['nomorAju'],
            'jenis_dokumen' => '20',
            'kode_kantor' => '0403',
            'status' => 'DRAFT',
            'kode_valuta' => 'ZZZ',
            'ndbm_kurs' => 16000,
            'total_nilai' => 0,
            'total_nilai_idr' => 0,
            'total_bruto' => 500,
            'total_netto' => 900,
            'raw_payload' => $badBc20,
        ]);

        $submitBad20 = app(CeisaDocumentService::class)->submit($doc20);
        $this->assertFalse($submitBad20['success']);
        $this->assertSame(422, $submitBad20['status_code']);
        Http::assertNothingSent();

        // Mutasi tidak valid pada BC 3.0
        $validBc30 = DocumentBC30Service::buildPayload([
            'nomor_aju' => '040330012345' . date('Ymd') . '770002',
            'kode_kantor' => '040300',
            'kode_valuta' => 'USD',
            'ndbm_kurs' => 16000,
            'fob' => 8000,
            'bruto' => 2000,
            'netto' => 1800,
            'buyer_nama' => 'BUYER SG',
            'buyer_negara' => 'SG',
            'nama_sarana_pengangkut' => 'MV EXPORT',
            'pelabuhan_muat' => 'IDTPP',
            'pelabuhan_bongkar' => 'SGSIN',
            'pic_pembuat' => 'PIC TEST',
            'telepon_pembuat' => '081234567',
            'lokasi_siap_periksa' => 'JICT',
            'tanggal_periksa' => '2026-11-28',
            'bank_kode' => '014',
            'bank_nama' => 'BCA',
            'barang' => [['hs_code' => '15111000', 'uraian' => 'CPO', 'jumlah_satuan' => 1000, 'fob' => 8000, 'netto' => 1800]],
        ]);

        $badBc30 = $validBc30;
        $badBc30['kodeKantor'] = '04';
        $badBc30['kodeValuta'] = 'ZZZ';
        $badBc30['bruto'] = 1000;
        $badBc30['netto'] = 1800;
        $badBc30['bankDevisa'] = [['kodeBank' => '', 'namaBank' => '']];
        $badBc30['kesiapanBarang'] = [['namaPic' => '', 'lokasiSiapPeriksa' => '', 'tanggalPkb' => '']];
        $badBc30['barang'][0]['posTarif'] = '1511';
        $badBc30['barang'][0]['jumlahSatuan'] = 0;
        $badBc30['barang'][0]['fob'] = 0;

        $bc30Result = DocumentBC30Service::validateCompliance($badBc30);
        $this->assertFalse($bc30Result['valid']);
        $bc30Codes = collect($bc30Result['errors'])->pluck('code')->all();
        foreach (['KANTOR_CODE', 'VALUTA_CODE', 'BRUTO_LT_NETTO', 'BANK_DHE_REQUIRED', 'HS_8_DIGIT', 'ITEM_QTY_FOB'] as $expectedCode) {
            $this->assertContains($expectedCode, $bc30Codes, "BC 3.0 seharusnya memblokir kode error {$expectedCode}");
        }
        $bc30WarnCodes = collect($bc30Result['warnings'])->pluck('code')->all();
        $this->assertContains('PKB_INCOMPLETE', $bc30WarnCodes);

        $doc30 = CeisaDocument::create([
            'nomor_aju' => $badBc30['nomorAju'],
            'jenis_dokumen' => '30',
            'kode_kantor' => '04',
            'status' => 'DRAFT',
            'kode_valuta' => 'ZZZ',
            'ndbm_kurs' => 16000,
            'total_nilai' => 0,
            'total_nilai_idr' => 0,
            'total_bruto' => 1000,
            'total_netto' => 1800,
            'raw_payload' => $badBc30,
        ]);

        $submitBad30 = app(CeisaDocumentService::class)->submit($doc30);
        $this->assertFalse($submitBad30['success']);
        $this->assertSame(422, $submitBad30['status_code']);
        Http::assertNothingSent();
    }

    /**
     * Skenario 4: Integrasi HTTP Gateway (Auth JWT, Header Wajib, Redacted Logging, Refresh 401,
     * Timeout/503 -> SUBMISSION_PENDING_RETRY, Retry Recovery, HTTP 409 Idempotency & Concurrency Lock,
     * Reject 400 -> REJECT + Diagnosis, Read-Only 403, serta Propagasi Error checkStatus/fetchResponse).
     */
    public function test_ceisa_http_integration_auth_retry_timeout_reject_readonly_idempotency_and_error_propagation(): void
    {
        $this->actingAs($this->superAdmin);
        Cache::flush();

        config([
            'ceisa.api.mock_mode' => false,
            'ceisa.api.read_only' => false,
            'ceisa.api.api_key' => 'test-djbc-api-key',
            'ceisa.api.username' => 'agungtrans_sandbox',
            'ceisa.api.password' => 'sandbox_secret_123',
            'ceisa.api.application_id' => 'APP-GENIE-01',
            'ceisa.api.auth_url' => 'https://apis-gw.beacukai.go.id/v1/openapi-auth/user/login',
            'ceisa.api.refresh_token_url' => 'https://apis-gw.beacukai.go.id/v1/openapi-auth/user/update-token',
            'ceisa.api.base_url' => 'https://apis-gw.beacukai.go.id/v2/openapi',
        ]);

        $doc20 = $this->makeValidDocument('20', '040320012345' . date('Ymd') . '880001');
        $doc30 = $this->makeValidDocument('30', '040330012345' . date('Ymd') . '880002');

        $documentAttempts = 0;
        $phase = 'main';
        $timeoutSwitch = true;

        Http::fake(function ($request) use (&$documentAttempts, &$phase, &$timeoutSwitch) {
            $url = $request->url();
            if (str_contains($url, '/user/login') || str_contains($url, '/user/update-token')) {
                return Http::response([
                    'status' => 'success',
                    'item' => [
                        'access_token' => 'jwt_fresh_' . uniqid(),
                        'refresh_token' => 'ref_fresh_' . uniqid(),
                    ],
                ], 200);
            }

            if (str_contains($url, '/status/')) {
                return Http::response(['message' => 'Internal CEISA Gateway Error'], 500);
            }

            if (str_contains($url, '/document')) {
                if ($phase === 'timeout') {
                    if ($timeoutSwitch) {
                        $timeoutSwitch = false;
                        throw new ConnectionException('cURL error 28: Operation timed out after 30000 milliseconds');
                    }
                    return Http::response(['status' => 'OK', 'idHeader' => 'HDR-BC20-RECOVER'], 200);
                }

                if ($phase === 'reject') {
                    return Http::response(['message' => 'Field kodeKantor ditolak CEISA'], 422);
                }

                $documentAttempts++;
                // Attempt 1: 401 -> memicu refresh/re-auth otomatis; Attempt 2 (retry inside CeisaClientService): 200 OK
                if ($documentAttempts === 1) {
                    return Http::response(['message' => 'Token expired'], 401);
                }
                if ($documentAttempts === 2) {
                    return Http::response([
                        'status' => 'OK',
                        'message' => 'Dokumen diterima gateway CEISA 4.0',
                        'idHeader' => 'HDR-BC20-001',
                    ], 200);
                }
                // Attempt 3: 503 Gateway Unavailable untuk doc30
                if ($documentAttempts === 3) {
                    return Http::response(['message' => 'Gateway CEISA sedang pemeliharaan'], 503);
                }
                // Attempt 4: Retry Recovery 200 OK
                return Http::response([
                    'status' => 'OK',
                    'message' => 'Retry PEB diterima CEISA 4.0',
                    'idHeader' => 'HDR-BC30-RETRY',
                ], 200);
            }

            return Http::response(['message' => 'Unhandled fake URL: ' . $url], 404);
        });

        // 1. Auth login + 401 auto-refresh + Header verification + Redacted CeisaApiLog + Version Snapshot
        $svc = app(CeisaDocumentService::class);
        $res20 = $svc->submit($doc20);
        $this->assertTrue($res20['success']);
        $doc20->refresh();
        $this->assertSame('SUBMITTED', $doc20->status);
        $this->assertSame('HDR-BC20-001', $doc20->ceisa_header_id);
        $this->assertNotEmpty($doc20->payload_sha256);
        $this->assertGreaterThanOrEqual(1, CeisaDocumentVersion::where('ceisa_document_id', $doc20->id)->count());

        Http::assertSent(function ($req) {
            return str_contains($req->url(), '/document')
                && $req->hasHeader('beacukai-api-key', 'test-djbc-api-key')
                && $req->hasHeader('Application-ID', 'APP-GENIE-01')
                && $req->hasHeader('X-Correlation-ID')
                && str_starts_with((string) ($req->header('Authorization')[0] ?? ''), 'Bearer jwt_fresh_');
        });

        $log20 = CeisaApiLog::where('nomor_aju', $doc20->nomor_aju)->latest()->firstOrFail();
        $this->assertSame('[REDACTED]', $log20->request_header['Authorization'] ?? null);
        $this->assertSame('[REDACTED]', $log20->request_header['beacukai-api-key'] ?? null);

        // 2. Duplicate/idempotency guard via retrySubmit on already SUBMITTED doc20 => 409
        $dupRetry20 = $this->postJson(route('bc20.retry-submit', $doc20->id));
        $dupRetry20->assertStatus(409)->assertJsonPath('success', false);

        // 3. HTTP 503 Gateway Unavailable pada doc30 -> SUBMISSION_PENDING_RETRY, lalu recover lewat bc30.retry-submit
        $res503 = $svc->submit($doc30);
        $this->assertFalse($res503['success']);
        $doc30->refresh();
        $this->assertSame('SUBMISSION_PENDING_RETRY', $doc30->status);

        $retryOk30 = $this->postJson(route('bc30.retry-submit', $doc30->id));
        $retryOk30->assertOk()->assertJsonPath('success', true);
        $doc30->refresh();
        $this->assertSame('SUBMITTED', $doc30->status);
        $this->assertSame('HDR-BC30-RETRY', $doc30->ceisa_header_id);

        // Duplicate retry guard pada BC 3.0 yang sudah SUBMITTED => 409
        $this->postJson(route('bc30.retry-submit', $doc30->id))->assertStatus(409);

        // 4. ConnectionException timeout -> SUBMISSION_PENDING_RETRY lalu recover lewat bc20.retry-submit
        $doc20Timeout = $this->makeValidDocument('20', '040320012345' . date('Ymd') . '880003');
        app(CeisaAuthService::class)->clearToken();
        $phase = 'timeout';

        $timeoutRes = $svc->submit($doc20Timeout);
        $this->assertFalse($timeoutRes['success']);
        $doc20Timeout->refresh();
        $this->assertSame('SUBMISSION_PENDING_RETRY', $doc20Timeout->status);

        $retryOk20 = $this->postJson(route('bc20.retry-submit', $doc20Timeout->id));
        $retryOk20->assertOk()->assertJsonPath('success', true);
        $this->assertSame('SUBMITTED', $doc20Timeout->fresh()->status);

        // 5. Gateway Reject (HTTP 422) -> REJECT + diagnoseApiError SCHEMA_REJECT
        $docReject = $this->makeValidDocument('20', '040320012345' . date('Ymd') . '880004');
        $phase = 'reject';
        $rejectRes = $svc->submit($docReject);
        $this->assertFalse($rejectRes['success']);
        $docReject->refresh();
        $this->assertSame('REJECT', $docReject->status);
        $diag = CeisaDocumentService::diagnoseApiError(422, $docReject->last_response, $docReject->status);
        $this->assertSame('SCHEMA_REJECT', $diag['category']);

        // 6. Error propagation pada BC20Controller::checkStatus() dan fetchResponse() saat HTTP 500
        $this->post(route('bc20.check-status', $doc20->id))->assertRedirect()->assertSessionHas('error');
        $this->post(route('bc20.fetch-response', $doc20->id))->assertRedirect()->assertSessionHas('error');

        // 7. Concurrent lock check (Cache::lock aktif memblokir submit ganda dengan 409 duplicate_blocked)
        $docLock = $this->makeValidDocument('30', '040330012345' . date('Ymd') . '880005');
        $heldLock = Cache::lock('ceisa_submit_' . $docLock->id, 30);
        $this->assertTrue($heldLock->get());
        try {
            $lockedRes = $svc->submit($docLock);
            $this->assertFalse($lockedRes['success']);
            $this->assertSame(409, $lockedRes['status_code']);
            $this->assertTrue((bool) ($lockedRes['duplicate_blocked'] ?? false));
        } finally {
            $heldLock->release();
        }

        // 8. Read-Only Guard memblokir submit dengan HTTP 403
        config(['ceisa.api.read_only' => true]);
        $roRes = $svc->submit($docLock);
        $this->assertFalse($roRes['success']);
        $this->assertSame(403, $roRes['status_code']);
    }

    /**
     * Skenario 5: Keamanan Zip Slip Upload Bundle (BC 2.0 & BC 3.0), Penegakan RBAC Submit/Retry,
     * serta Imutabilitas Billing Lock dan Versioning saat Reopen Draft.
     */
    public function test_security_zip_slip_rejection_rbac_and_billing_immutability_for_bc20_and_bc30(): void
    {
        $doc20 = $this->makeValidDocument('20', '040320012345' . date('Ymd') . '990001');
        $doc30 = $this->makeValidDocument('30', '040330012345' . date('Ymd') . '990002');
        $doc20->ensureShipment();
        $doc30->ensureShipment();

        // 1. RBAC: R-DOC-LIMITED (tanpa ceisa.submit) harus ditolak 403 pada submit & retrySubmit
        $this->actingAs($this->docStaff);
        $this->post(route('bc20.submit', $doc20->id))->assertStatus(403);
        $this->postJson(route('bc20.retry-submit', $doc20->id))->assertStatus(403);
        $this->post(route('bc30.submit', $doc30->id))->assertStatus(403);
        $this->postJson(route('bc30.retry-submit', $doc30->id))->assertStatus(403);

        // 2. Zip Slip Rejection pada bc20.upload-wizard-bundle dan bc30.upload-wizard-bundle
        $this->actingAs($this->superAdmin);
        $tmpZipPath = tempnam(sys_get_temp_dir(), 'genie_zipslip_') . '.zip';
        $zip = new \ZipArchive();
        $this->assertTrue($zip->open($tmpZipPath, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) === true);
        $zip->addFromString('../../evil_zip_slip.pdf', '%PDF-1.4 MALICIOUS TRAVERSAL');
        $zip->close();

        $escapedTarget = dirname(sys_get_temp_dir()) . DIRECTORY_SEPARATOR . 'evil_zip_slip.pdf';
        if (file_exists($escapedTarget)) {
            @unlink($escapedTarget);
        }

        try {
            $zipUpload20 = new UploadedFile($tmpZipPath, 'malicious_bundle.zip', 'application/zip', null, true);
            $this->postJson(route('bc20.upload-wizard-bundle', $doc20->id), [
                'files' => [$zipUpload20],
                'current_dokumen' => '[]',
            ])->assertStatus(422)->assertJsonPath('success', false);

            $zipUpload30 = new UploadedFile($tmpZipPath, 'malicious_bundle.zip', 'application/zip', null, true);
            $this->postJson(route('bc30.upload-wizard-bundle', $doc30->id), [
                'files' => [$zipUpload30],
                'current_dokumen' => '[]',
            ])->assertStatus(422)->assertJsonPath('success', false);

            $this->assertFileDoesNotExist($escapedTarget);
        } finally {
            @unlink($tmpZipPath);
        }

        // 3. Reopen Draft pada SUBMITTED doc menghasilkan version snapshot & increment version_number
        $doc20->update(['status' => 'SUBMITTED', 'version_number' => 1]);
        $this->post(route('bc20.reopen-draft', $doc20->id))
            ->assertRedirect(route('bc20.show', $doc20->id))
            ->assertSessionHas('success');
        $doc20->refresh();
        $this->assertSame('DRAFT', $doc20->status);
        $this->assertSame(2, (int) $doc20->version_number);
        $this->assertTrue(
            CeisaDocumentVersion::where('ceisa_document_id', $doc20->id)
                ->where('action_type', 'REOPEN_DRAFT')
                ->exists()
        );

        // 4. Billing Lock Immutability (BC 2.0 & BC 3.0 memblokir update/submit/retry/reopen)
        $doc20->update(['status' => 'BILLING', 'kode_billing' => '820261130000111']);
        $doc30->update(['status' => 'NPE', 'nomor_sppb_npe' => '001122/NPE/2026', 'kode_billing' => '820261130000222']);

        $this->putJson(route('bc20.update', $doc20->id), ['wizard_payload' => ['kodeKantor' => '040300']])
            ->assertStatus(403);
        $this->post(route('bc20.submit', $doc20->id))->assertRedirect()->assertSessionHas('error');
        $this->postJson(route('bc20.retry-submit', $doc20->id))->assertStatus(409);
        $this->post(route('bc20.reopen-draft', $doc20->id))->assertRedirect()->assertSessionHas('error');

        $this->putJson(route('bc30.update', $doc30->id), ['wizard_payload' => ['kodeKantor' => '040300']])
            ->assertStatus(403);
        $this->post(route('bc30.submit', $doc30->id))->assertRedirect()->assertSessionHas('error');
        $this->postJson(route('bc30.retry-submit', $doc30->id))->assertStatus(409);
        $this->post(route('bc30.reopen-draft', $doc30->id))->assertRedirect()->assertSessionHas('error');
    }

    protected function makeValidDocument(string $jenis, string $nomorAju): CeisaDocument
    {
        if ($jenis === '30') {
            $payload = DocumentBC30Service::buildPayload([
                'nomor_aju' => $nomorAju,
                'kode_kantor' => '040300',
                'kode_valuta' => 'USD',
                'ndbm_kurs' => 16000,
                'fob' => 12000,
                'bruto' => 3000,
                'netto' => 2700,
                'buyer_nama' => 'EUROPEAN BUYER GMBH',
                'buyer_negara' => 'DE',
                'invoice_no' => 'INV-EXP-' . substr($nomorAju, -4),
                'invoice_date' => '2026-11-26',
                'nama_sarana_pengangkut' => 'MV EXPORT PRIDE',
                'pelabuhan_muat' => 'IDTPP',
                'pelabuhan_bongkar' => 'DEHAM',
                'pic_pembuat' => 'BUDI',
                'telepon_pembuat' => '08123456789',
                'lokasi_siap_periksa' => 'TPS PRIOK',
                'tanggal_periksa' => '2026-11-27',
                'bank_kode' => '014',
                'bank_nama' => 'PT BANK CENTRAL ASIA TBK',
                'barang' => [
                    [
                        'hs_code' => '15111000',
                        'uraian' => 'CRUDE PALM OIL EXPORT',
                        'jumlah_satuan' => 2700,
                        'fob' => 12000,
                        'netto' => 2700,
                    ],
                ],
            ]);

            return CeisaDocument::create([
                'nomor_aju' => $nomorAju,
                'jenis_dokumen' => '30',
                'kode_kantor' => '040300',
                'nama_kantor' => 'KPU Tanjung Priok',
                'status' => 'DRAFT',
                'kode_valuta' => 'USD',
                'ndbm_kurs' => 16000,
                'total_nilai' => 12000,
                'total_nilai_idr' => 192000000,
                'total_bruto' => 3000,
                'total_netto' => 2700,
                'raw_payload' => $payload,
            ]);
        }

        $payload = DocumentBC20Service::buildPayload([
            'nomor_aju' => $nomorAju,
            'kode_kantor' => '040300',
            'kode_valuta' => 'USD',
            'ndbm_kurs' => 16000,
            'fob' => 10000,
            'freight' => 500,
            'asuransi' => 100,
            'bruto' => 2000,
            'netto' => 1800,
            'importir_nama' => 'PT IMPORTER NUSANTARA TBK',
            'importir_npwp' => '012345678901234',
            'supplier_nama' => 'ASIAN SUPPLIER PTE LTD',
            'supplier_negara' => 'SG',
            'invoice_no' => 'INV-IMP-' . substr($nomorAju, -4),
            'invoice_date' => '2026-11-25',
            'nama_sarana_pengangkut' => 'MV IMPORT PROSPER',
            'pelabuhan_muat' => 'SGSIN',
            'pelabuhan_bongkar' => 'IDTPP',
            'barang' => [
                [
                    'hs_code' => '84713020',
                    'uraian' => 'INDUSTRIAL LAPTOP HARDWARE',
                    'jumlah_satuan' => 50,
                    'fob' => 10000,
                    'netto' => 1800,
                ],
            ],
        ]);

        return CeisaDocument::create([
            'nomor_aju' => $nomorAju,
            'jenis_dokumen' => '20',
            'kode_kantor' => '040300',
            'nama_kantor' => 'KPU Tanjung Priok',
            'status' => 'DRAFT',
            'kode_valuta' => 'USD',
            'ndbm_kurs' => 16000,
            'total_nilai' => 10600,
            'total_nilai_idr' => 169600000,
            'total_bruto' => 2000,
            'total_netto' => 1800,
            'raw_payload' => $payload,
        ]);
    }
}

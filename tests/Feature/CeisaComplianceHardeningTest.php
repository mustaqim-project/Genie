<?php

namespace Tests\Feature;

use App\Models\CeisaApiLog;
use App\Models\CeisaDocument;
use App\Models\CeisaDocumentVersion;
use App\Models\CeisaExchangeRate;
use App\Models\CeisaReference;
use App\Models\Permission;
use App\Models\Role;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\Ceisa\CeisaDocumentService;
use App\Services\Ceisa\CeisaDocumentSyncService;
use App\Services\Ceisa\CeisaExportImportService;
use App\Services\Ceisa\CeisaKursService;
use App\Services\Ceisa\CeisaPayloadSerializer;
use App\Services\Ceisa\DocumentBC20Service;
use App\Services\Ceisa\DocumentBC30Service;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CeisaComplianceHardeningTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();

        config([
            'ceisa.api.read_only' => false,
            'ceisa.api.mock_mode' => true,
            'ceisa.api.webhook_secret' => 'hardening-secret-2026',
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
            $permIds[] = Permission::firstOrCreate(['code' => $code], ['name' => $code, 'module' => 'core'])->id;
        }
        $role = Role::firstOrCreate(['code' => 'R-SUPER-ADMIN'], ['name' => 'Super Admin']);
        $role->permissions()->syncWithoutDetaching($permIds);

        $this->user = User::factory()->create(['is_active' => true]);
        $this->user->roles()->sync([$role->id]);
    }

    public function test_f01_webhook_headers_are_redacted_and_query_token_blocked_when_disabled(): void
    {
        config(['ceisa.api.webhook_allow_query_token' => false]);

        // Query token must be rejected (401) when disabled
        $this->postJson('/api/v1/ceisa/webhook?token=hardening-secret-2026', [
            'nomorAju' => '04032001234520261130000101',
            'status' => 'SPPB',
        ])->assertStatus(401);

        // Authorized header call must succeed (200) and redact secret header in log
        $this->postJson('/api/v1/ceisa/webhook', [
            'nomorAju' => '04032001234520261130000101',
            'status' => 'SPPB',
        ], [
            'X-CEISA-Webhook-Secret' => 'hardening-secret-2026',
            'Authorization' => 'Bearer top-secret-bearer',
        ])->assertOk();

        $logs = CeisaApiLog::where('endpoint', '/api/v1/ceisa/webhook')->get();
        $this->assertGreaterThanOrEqual(2, $logs->count());
        foreach ($logs as $log) {
            $hdr = $log->request_header ?? [];
            if (isset($hdr['x-ceisa-webhook-secret'])) {
                $this->assertSame(['[REDACTED]'], $hdr['x-ceisa-webhook-secret']);
            }
            if (isset($hdr['authorization'])) {
                $this->assertSame(['[REDACTED]'], $hdr['authorization']);
            }
        }
    }

    public function test_f02_system_setting_encrypts_ceisa_secrets_at_rest_and_decrypts_transparently(): void
    {
        SystemSetting::set('ceisa_password', 'SangatRahasia!2026', 'ceisa', 'Password CEISA');
        SystemSetting::set('ceisa_api_key', 'api-key-rahasia-xyz', 'ceisa', 'API Key CEISA');
        SystemSetting::set('ceisa_webhook_secret', 'wh-secret-abc', 'ceisa', 'Webhook Secret');

        $rawPasswordRow = DB::table('system_settings')->where('key', 'ceisa_password')->value('value');
        $this->assertStringNotContainsString('SangatRahasia!2026', (string) $rawPasswordRow);
        $this->assertStringContainsString('enc::', (string) $rawPasswordRow);

        $this->assertSame('SangatRahasia!2026', SystemSetting::get('ceisa_password'));
        $this->assertSame('api-key-rahasia-xyz', SystemSetting::get('ceisa_api_key'));
        $this->assertSame('wh-secret-abc', SystemSetting::get('ceisa_webhook_secret'));

        $grouped = SystemSetting::getAllGrouped();
        $this->assertSame('SangatRahasia!2026', $grouped['ceisa_password']);
    }

    public function test_f03_payload_serializer_strips_internal_keys_and_matches_official_djbc_schema(): void
    {
        $rawBc20 = DocumentBC20Service::buildPayload([
            'kode_kantor' => '040300',
            'importir_npwp' => '012345678901000', // 15 digits -> kodeJenisIdentitas must be '5'
            'ndbm_kurs' => 16100,
            'kode_valuta' => 'USD',
            'fob' => 10000,
            'freight' => 500,
            'asuransi' => 50,
            'bruto' => 2000,
            'netto' => 1800,
            'supplier_nama' => 'SHANGHAI CHEM CO',
            'supplier_negara' => 'CN',
            'invoice_no' => 'INV-2026-01',
            'invoice_date' => '2026-11-20',
            'bl_no' => 'BL-2026-01',
            'nama_sarana_pengangkut' => 'MV OCEAN',
            'pelabuhan_muat' => 'CNSHA',
            'pelabuhan_bongkar' => 'IDTPP',
            'nomor_bc11' => '001122',
            'tanggal_bc11' => '2026-11-25',
            'pos_bc11' => '0001',
            'barang' => [
                ['hs_code' => '38244000', 'uraian' => 'PCE ADMIXTURE', 'fob' => 10000, 'netto' => 1800],
            ],
        ]);

        $serialized20 = CeisaPayloadSerializer::serialize($rawBc20, '20');
        $this->assertArrayNotHasKey('header', $serialized20);
        $this->assertArrayNotHasKey('noaDocumentId', $serialized20);
        $this->assertArrayNotHasKey('freightDocumentId', $serialized20);
        $this->assertArrayNotHasKey('pungutan', $serialized20);
        $this->assertArrayNotHasKey('lartasLabel', $serialized20['barang'][0]);
        $this->assertArrayNotHasKey('groupBarang', $serialized20['barang'][0]);
        $this->assertSame('5', $serialized20['entitas'][0]['kodeJenisIdentitas']);
        $this->assertSame('1', $serialized20['entitas'][0]['kodeEntitas']);

        $schemaCheck20 = CeisaPayloadSerializer::validateOfficialSchema($serialized20, '20');
        $this->assertTrue($schemaCheck20['valid'], json_encode($schemaCheck20['errors']));
        $this->assertSame(CeisaPayloadSerializer::BC20_SCHEMA_VERSION, $schemaCheck20['schema_version']);

        // Export JSON endpoint returns serialized DJBC schema + schema headers
        $doc20 = CeisaDocument::create([
            'nomor_aju' => $rawBc20['nomorAju'],
            'jenis_dokumen' => '20',
            'kode_kantor' => '040300',
            'status' => 'DRAFT',
            'raw_payload' => $rawBc20,
        ]);
        $this->actingAs($this->user)
            ->get(route('bc20.export-json', $doc20->id))
            ->assertOk()
            ->assertHeader('X-CEISA-Schema-Version', CeisaPayloadSerializer::BC20_SCHEMA_VERSION)
            ->assertHeader('X-CEISA-Schema-Valid', 'true')
            ->assertJsonMissingPath('header')
            ->assertJsonMissingPath('pungutan');
    }

    public function test_f04_f05_bc20_submit_blocks_invalid_country_and_empty_uraian_and_checks_references(): void
    {
        $this->assertTrue(CeisaReference::isValidCode('negara', 'CN'));
        $this->assertFalse(CeisaReference::isValidCode('negara', 'ZZ'));
        $this->assertSame('PENERIMA', CeisaReference::options('entitas')['8'] ?? null);
        $this->assertSame('EKSPORTIR', CeisaReference::options('entitas')['2'] ?? null);

        $badPayload = DocumentBC20Service::buildPayload([
            'kode_kantor' => '040300',
            'ndbm_kurs' => 16000,
            'fob' => 1000,
            'freight' => 100,
            'asuransi' => 10,
            'bruto' => 100,
            'netto' => 90,
            'supplier_nama' => 'BAD ORIGIN LTD',
            'supplier_negara' => 'ZZ', // Invalid ISO country
            'nama_sarana_pengangkut' => 'MV TEST',
            'pelabuhan_muat' => 'CNSHA',
            'pelabuhan_bongkar' => 'IDTPP',
            'barang' => [['hs_code' => '38244000', 'uraian' => '', 'fob' => 1000, 'netto' => 90]],
        ]);

        $doc = CeisaDocument::create([
            'nomor_aju' => $badPayload['nomorAju'],
            'jenis_dokumen' => '20',
            'kode_kantor' => '040300',
            'status' => 'DRAFT',
            'raw_payload' => $badPayload,
        ]);

        $submitRes = app(CeisaDocumentService::class)->submit($doc);
        $this->assertFalse($submitRes['success']);
        $this->assertSame(422, $submitRes['status_code']);
        $this->assertStringContainsString('Validasi pra-kirim BC 2.0 gagal', $submitRes['message']);
        $this->assertSame('DRAFT', $doc->fresh()->status);
    }

    public function test_f06_kurs_fallback_is_not_persisted_and_import_valid_from_bug_is_fixed(): void
    {
        CeisaExchangeRate::query()->delete();
        config(['ceisa.api.mock_mode' => false, 'ceisa.api.api_key' => '', 'ceisa.api.password' => '']);

        $kurs = app(CeisaKursService::class)->getActiveKurs('CHF', '2026-11-30', true);
        $this->assertTrue($kurs['success']);
        $this->assertTrue((bool) ($kurs['is_fallback'] ?? false));
        $this->assertSame(0, CeisaExchangeRate::where('kode_valuta', 'CHF')->count());

        // Seed valid exchange rate and verify import JSON without ndbm_kurs uses tanggal_mulai cleanly
        CeisaExchangeRate::create([
            'kode_valuta' => 'USD',
            'nilai_kurs' => 16250,
            'tanggal_mulai' => '2026-11-25',
            'tanggal_selesai' => '2026-12-02',
            'nomor_kmk' => 'KMK-TEST-01',
            'sumber' => 'CEISA_OPENAPI',
        ]);

        $jsonContent = json_encode([
            'nomorAju' => '04033001234520261130000555',
            'kodeDokumen' => '30',
            'kodeKantor' => '040300',
            'kodeValuta' => 'USD',
            'fob' => 5000,
            'bruto' => 1000,
            'netto' => 900,
            'entitas' => [
                ['kodeEntitas' => '2', 'namaEntitas' => 'PT EKSPOR TEST', 'nomorIdentitas' => '012345678901000'],
                ['kodeEntitas' => '8', 'namaEntitas' => 'BUYER SG', 'kodeNegara' => 'SG'],
            ],
            'barang' => [
                ['seriBarang' => 1, 'posTarif' => '15111000', 'uraian' => 'PALM OIL', 'fob' => 5000, 'netto' => 900],
            ],
        ]);
        $file = UploadedFile::fake()->createWithContent('ceisa_no_kurs.json', $jsonContent);
        $importRes = app(CeisaExportImportService::class)->importFromUploadedFile($file, null, false);
        $this->assertTrue($importRes['success'], $importRes['message'] ?? '');
        $this->assertEquals(16250, (float) $importRes['document']->ndbm_kurs);
    }

    public function test_f08_atomic_nomor_aju_versioning_immutable_logs_and_dokap_upload(): void
    {
        $aju1 = DocumentBC20Service::generateNomorAju('040300');
        $aju2 = DocumentBC20Service::generateNomorAju('040300');
        $this->assertNotSame($aju1, $aju2);
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9]{26}$/', $aju2);

        $raw = DocumentBC30Service::buildPayload([
            'kode_kantor' => '040300',
            'ndbm_kurs' => 16000,
            'fob' => 15000,
            'bruto' => 2000,
            'netto' => 1800,
            'eksportir_npwp' => '0123456789012345', // 16 digit -> '6'
            'eksportir_nama' => 'PT EKSPOR VERSI',
            'buyer_nama' => 'TOKYO TRADING',
            'buyer_negara' => 'JP',
            'nama_sarana_pengangkut' => 'MV SAKURA',
            'pelabuhan_muat' => 'IDTPP',
            'pelabuhan_bongkar' => 'JPTYO',
            'pic_pembuat' => 'Siti',
            'telepon_pembuat' => '0812345678',
            'lokasi_siap_periksa' => 'TPS Koja',
            'tanggal_periksa' => '2026-11-30',
            'dokumen' => [
                ['kodeDokumen' => '380', 'nomorDokumen' => 'INV-30-01', 'tanggalDokumen' => '2026-11-28'],
                ['kodeDokumen' => '217', 'nomorDokumen' => 'PL-30-01', 'tanggalDokumen' => '2026-11-28'],
            ],
            'barang' => [
                ['posTarif' => '15111000', 'uraian' => 'CRUDE PALM OIL', 'fob' => 15000, 'netto' => 1800],
            ],
        ]);

        $doc = CeisaDocument::create([
            'nomor_aju' => $raw['nomorAju'],
            'jenis_dokumen' => '30',
            'kode_kantor' => '040300',
            'npwp_perusahaan_lokal' => '0123456789012345',
            'status' => 'DRAFT',
            'raw_payload' => $raw,
        ]);

        $docService = app(CeisaDocumentService::class);
        $submitRes = $docService->submit($doc);
        $this->assertTrue($submitRes['success']);

        $doc->refresh();
        $this->assertNotEmpty($doc->payload_sha256);
        $this->assertNotEmpty($doc->submitted_at);
        $this->assertNotEmpty($doc->last_correlation_id);
        $this->assertSame(1, CeisaDocumentVersion::where('ceisa_document_id', $doc->id)->where('action_type', 'PRE_SUBMIT')->count());

        // Reopen draft increments version & stores REOPEN_DRAFT snapshot
        $this->actingAs($this->user)->post(route('bc30.reopen-draft', $doc->id))->assertRedirect();
        $this->assertSame(2, $doc->fresh()->version_number);
        $this->assertSame(1, CeisaDocumentVersion::where('ceisa_document_id', $doc->id)->where('action_type', 'REOPEN_DRAFT')->count());

        // Upload Dokap PDF via official endpoint (/file/dokumen)
        $tmpPdf = tempnam(sys_get_temp_dir(), 'dokap') . '.pdf';
        file_put_contents($tmpPdf, "%PDF-1.4\n%%EOF");
        $uploadRes = $docService->uploadSupportingDocument($doc, 1, $tmpPdf);
        @unlink($tmpPdf);
        $this->assertTrue($uploadRes['success']);

        // Immutable log check: delete() must throw LogicException
        $log = CeisaApiLog::where('nomor_aju', $doc->nomor_aju)->firstOrFail();
        $this->expectException(\LogicException::class);
        $log->delete();
    }

    public function test_nitku_22_digit_normalization_prevents_16_digit_with_kode_6_mismatch(): void
    {
        // 16-digit NPWP with kodeJenisIdentitas = '6' must automatically pad with '000000' -> 22-digit NITKU
        $rawBc20 = DocumentBC20Service::buildPayload([
            'kode_kantor' => '040300',
            'importir_jenis_identitas' => '6',
            'importir_npwp' => '1000000009696535', // 16 digits
            'ppjk_npwp' => '012345678012000', // 15 digits -> must resolve to type '5' (15 digits)
            'ndbm_kurs' => 16100,
            'kode_valuta' => 'USD',
            'fob' => 10000,
            'freight' => 500,
            'asuransi' => 50,
            'bruto' => 2000,
            'netto' => 1800,
            'supplier_nama' => 'SHANGHAI CHEM CO',
            'supplier_negara' => 'CN',
            'invoice_no' => 'INV-NITKU-01',
            'invoice_date' => '2026-12-15',
            'bl_no' => 'BL-NITKU-01',
            'nama_sarana_pengangkut' => 'MV OCEAN',
            'pelabuhan_muat' => 'CNSHA',
            'pelabuhan_bongkar' => 'IDTPP',
            'nomor_bc11' => '001122',
            'tanggal_bc11' => '2026-12-15',
            'pos_bc11' => '0001',
            'barang' => [
                ['hs_code' => '38244000', 'uraian' => 'PCE ADMIXTURE', 'fob' => 10000, 'netto' => 1800],
            ],
        ]);

        $serialized = CeisaPayloadSerializer::serialize($rawBc20, '20');
        $entByKode = collect($serialized['entitas'])->keyBy('kodeEntitas');

        $this->assertSame('6', $entByKode->get('1')['kodeJenisIdentitas']);
        $this->assertSame('1000000009696535000000', $entByKode->get('1')['nomorIdentitas']);
        $this->assertSame(22, strlen($entByKode->get('1')['nomorIdentitas']));

        // PPJK 15 digits must stay type '5' (never wrongly '6')
        $this->assertSame('5', $entByKode->get('4')['kodeJenisIdentitas']);
        $this->assertSame('012345678012000', $entByKode->get('4')['nomorIdentitas']);

        $schemaCheck = CeisaPayloadSerializer::validateOfficialSchema($serialized, '20');
        $this->assertTrue($schemaCheck['valid'], json_encode($schemaCheck['errors']));

        // Validate catches tampered non-22-digit NITKU ('6')
        $tampered = $serialized;
        $tampered['entitas'][0]['kodeJenisIdentitas'] = '6';
        $tampered['entitas'][0]['nomorIdentitas'] = '12345678901234'; // 14 digits
        $badCheck = CeisaPayloadSerializer::validateOfficialSchema($tampered, '20');
        $this->assertFalse($badCheck['valid']);
        $this->assertNotEmpty(array_filter($badCheck['errors'], fn ($e) => str_contains($e['message'], '22 digit')));
    }

    public function test_empty_strings_and_snake_case_items_serialize_cleanly_for_bc20_and_bc30(): void
    {
        config([
            'ceisa.company.name' => 'PT AGUNG TRANS SOLUSINDO',
            'ceisa.company.address' => 'JL. PELABUHAN NUSANTARA NO. 12 JAKARTA',
            'ceisa.company.npwp' => '012345678012000',
        ]);

        // Raw BC 2.0 payload with empty-string "" entity fields, blank nomorPengangkut,
        // zero header FOB/CIF, blank kodeJenisNilai, and snake_case item keys.
        $rawBc20 = [
            'nomorAju' => '040320012345' . date('Ymd') . '910001',
            'kodeKantor' => '040300',
            'kodeValuta' => 'USD',
            'ndpbm' => 16200,
            'fob' => 0,
            'cif' => 0,
            'freight' => 150,
            'asuransi' => 50,
            'bruto' => 0,
            'netto' => 0,
            'kodeJenisNilai' => '',
            'kodePelMuat' => 'CNSHA',
            'kodePelTujuan' => 'IDTPP',
            'namaTtd' => 'JOHANA MEGAWATI',
            'entitas' => [
                ['kodeEntitas' => '1', 'namaEntitas' => '', 'alamatEntitas' => '', 'nomorIdentitas' => ''],
                ['kodeEntitas' => '7', 'namaEntitas' => '', 'alamatEntitas' => ''],
                ['kodeEntitas' => '9', 'namaEntitas' => 'SHANGHAI OVERSEAS LTD', 'alamatEntitas' => '88 PUDONG RD', 'kodeNegara' => 'CN'],
                ['kodeEntitas' => '11', 'namaEntitas' => '', 'alamatEntitas' => ''],
                ['kodeEntitas' => '4', 'namaEntitas' => '', 'alamatEntitas' => '', 'nomorIdentitas' => '012345678012000'],
            ],
            'pengangkut' => [
                ['kodeCaraAngkut' => '1', 'namaPengangkut' => 'MV COSCO HARMONY', 'nomorPengangkut' => ''],
            ],
            'kemasan' => [
                ['kodeJenisKemasan' => 'PK', 'jumlahKemasan' => 10, 'merkKemasan' => 'CS'],
            ],
            'dokumen' => [
                ['seriDokumen' => 1, 'kodeDokumen' => '380', 'nomorDokumen' => 'INV-910001', 'tanggalDokumen' => '2026-12-16'],
            ],
            'barang' => [
                [
                    'hs_code' => '3824.40.00',
                    'uraian_barang' => 'WATER REDUCER ADMIXTURE',
                    'jumlah_satuan' => 200,
                    'kode_satuan' => 'KGM',
                    'nilai_fob' => 4800,
                    'netto' => 500,
                ],
            ],
        ];

        $ser20 = CeisaPayloadSerializer::serialize($rawBc20, '20');
        $ent20 = collect($ser20['entitas'])->keyBy('kodeEntitas');
        $this->assertSame('PT AGUNG TRANS SOLUSINDO', $ent20['1']['namaEntitas']);
        $this->assertSame('JL. PELABUHAN NUSANTARA NO. 12 JAKARTA', $ent20['1']['alamatEntitas']);
        $this->assertSame('PT AGUNG TRANS SOLUSINDO', $ent20['7']['namaEntitas']);
        $this->assertSame('PT AGUNG TRANS SOLUSINDO', $ent20['11']['namaEntitas']);
        $this->assertSame('PT AGUNG TRANS SOLUSINDO', $ent20['4']['namaEntitas']);
        $this->assertSame('-', $ser20['pengangkut'][0]['nomorPengangkut']);
        $this->assertSame('NTR', $ser20['kodeJenisNilai']);
        $this->assertEquals(4800.0, $ser20['fob']);
        $this->assertEquals(5000.0, $ser20['cif']);
        $this->assertEquals(81000000.0, $ser20['hargaPenyerahan']);
        $this->assertSame('38244000', $ser20['barang'][0]['posTarif']);
        $this->assertSame('WATER REDUCER ADMIXTURE', $ser20['barang'][0]['uraian']);
        $this->assertEquals(4800.0, $ser20['barang'][0]['cif']);
        $this->assertEquals(4800.0, $ser20['barang'][0]['fob']);
        $this->assertEquals(24.0, $ser20['barang'][0]['hargaSatuan']);

        $schema20 = CeisaPayloadSerializer::validateOfficialSchema($ser20, '20');
        $this->assertTrue($schema20['valid'], json_encode($schema20['errors']));

        // Raw BC 3.0 payload with empty-string "" entity fields and snake_case item keys
        $rawBc30 = [
            'nomorAju' => '040330012345' . date('Ymd') . '910002',
            'kodeKantor' => '040300',
            'kodeValuta' => 'USD',
            'ndpbm' => 16200,
            'fob' => 0,
            'bruto' => 0,
            'netto' => 0,
            'kodePelMuat' => 'IDTPP',
            'kodePelTujuan' => 'SGSIN',
            'namaTtd' => 'EKO EKSPORTIR',
            'entitas' => [
                ['kodeEntitas' => '2', 'namaEntitas' => '', 'alamatEntitas' => '', 'nomorIdentitas' => ''],
                ['kodeEntitas' => '7', 'namaEntitas' => '', 'alamatEntitas' => ''],
                ['kodeEntitas' => '8', 'namaEntitas' => 'SINGAPORE BUYER PTE LTD', 'alamatEntitas' => '10 MARINA BLVD', 'kodeNegara' => 'SG'],
            ],
            'pengangkut' => [
                ['kodeCaraAngkut' => '1', 'namaPengangkut' => 'MV EXPORT STAR', 'nomorPengangkut' => ''],
            ],
            'kemasan' => [
                ['kodeJenisKemasan' => 'PK', 'jumlahKemasan' => 5, 'merkKemasan' => 'SG'],
            ],
            'dokumen' => [
                ['seriDokumen' => 1, 'kodeDokumen' => '380', 'nomorDokumen' => 'INV-EXP-910002', 'tanggalDokumen' => '2026-12-16'],
            ],
            'bankDevisa' => [
                ['kodeBank' => '014', 'namaBank' => 'BCA'],
            ],
            'kesiapanBarang' => [
                ['namaPic' => 'EKO EKSPORTIR', 'alamat' => 'TPS PRIOK', 'nomorTelpPic' => '08123456789', 'lokasiSiapPeriksa' => 'TPS PRIOK', 'tanggalPkb' => '2026-12-16'],
            ],
            'barang' => [
                [
                    'hs_code' => '1511.10.00',
                    'uraian_barang' => 'CRUDE PALM OIL',
                    'jumlah_satuan' => 1000,
                    'kode_satuan' => 'KGM',
                    'nilai_fob' => 7500,
                    'netto' => 1000,
                ],
            ],
        ];

        $ser30 = CeisaPayloadSerializer::serialize($rawBc30, '30');
        $ent30 = collect($ser30['entitas'])->keyBy('kodeEntitas');
        $this->assertSame('PT AGUNG TRANS SOLUSINDO', $ent30['2']['namaEntitas']);
        $this->assertSame('PT AGUNG TRANS SOLUSINDO', $ent30['7']['namaEntitas']);
        $this->assertSame('-', $ser30['pengangkut'][0]['nomorPengangkut']);
        $this->assertEquals(7500.0, $ser30['fob']);
        $this->assertSame('15111000', $ser30['barang'][0]['posTarif']);
        $this->assertEquals(7500.0, $ser30['barang'][0]['fob']);

        $schema30 = CeisaPayloadSerializer::validateOfficialSchema($ser30, '30');
        $this->assertTrue($schema30['valid'], json_encode($schema30['errors']));
    }

    public function test_submit_and_check_schema_block_incomplete_entitas_pengangkut_transaksi_or_barang_before_http(): void
    {
        Http::fake();
        $docService = app(CeisaDocumentService::class);

        $incompleteDoc = CeisaDocument::create([
            'nomor_aju' => '040320012345' . date('Ymd') . '910003',
            'jenis_dokumen' => '20',
            'kode_kantor' => '040300',
            'status' => 'DRAFT',
            'kode_valuta' => 'USD',
            'ndbm_kurs' => 16000,
            'total_nilai' => 0,
            'total_nilai_idr' => 0,
            'total_bruto' => 100,
            'total_netto' => 90,
            'raw_payload' => [
                'nomorAju' => '040320012345' . date('Ymd') . '910003',
                'kodeKantor' => '040300',
                'kodeValuta' => 'USD',
                'ndpbm' => 16000,
                'cif' => 0,
                'fob' => 0,
                'bruto' => 100,
                'netto' => 90,
                'kodePelMuat' => 'CNSHA',
                'kodePelTujuan' => 'IDTPP',
                'namaTtd' => 'JOHANA MEGAWATI',
                'entitas' => [
                    ['kodeEntitas' => '1', 'namaEntitas' => 'PT VALID', 'alamatEntitas' => 'JAKARTA', 'nomorIdentitas' => '012345678012000'],
                    ['kodeEntitas' => '9', 'namaEntitas' => '', 'alamatEntitas' => '', 'kodeNegara' => 'CN'],
                ],
                'pengangkut' => [
                    ['kodeCaraAngkut' => '1', 'namaPengangkut' => '', 'nomorPengangkut' => ''],
                ],
                'kemasan' => [
                    ['kodeJenisKemasan' => 'PK', 'jumlahKemasan' => 1, 'merkKemasan' => 'NM'],
                ],
                'dokumen' => [
                    ['seriDokumen' => 1, 'kodeDokumen' => '380', 'nomorDokumen' => 'INV-1', 'tanggalDokumen' => '2026-12-16'],
                ],
                'barang' => [
                    ['uraian' => 'BARANG TANPA HS DAN NILAI', 'posTarif' => '', 'cif' => 0, 'fob' => 0, 'jumlahSatuan' => 1],
                ],
            ],
        ]);

        $schemaCheck = $docService->checkSchema($incompleteDoc);
        $this->assertFalse($schemaCheck['success']);
        $this->assertSame(422, $schemaCheck['status_code']);

        $submitRes = $docService->submit($incompleteDoc);
        $this->assertFalse($submitRes['success']);
        $this->assertSame(422, $submitRes['status_code']);
        Http::assertNothingSent();
    }

    public function test_bc20_wizard_update_and_stub_status_sync_preserve_entities_carrier_and_transaction_totals(): void
    {
        $doc = CeisaDocument::create([
            'nomor_aju' => '040320012345' . date('Ymd') . '910004',
            'jenis_dokumen' => '20',
            'kode_kantor' => '040300',
            'status' => 'DRAFT',
            'kode_valuta' => 'USD',
            'ndbm_kurs' => 16000,
            'total_nilai' => 4200,
            'total_nilai_idr' => 67200000,
            'total_bruto' => 1100,
            'total_netto' => 1000,
            'nama_perusahaan_lokal' => 'PT IMPORTIR UTAMA',
            'npwp_perusahaan_lokal' => '012345678012000',
            'nama_mitra_luar_negeri' => 'SHENZHEN SUPPLIER CO',
            'negara_mitra_luar_negeri' => 'CN',
        ]);

        $wizardPayload = [
            'header' => [
                'kode_kantor' => '040300',
                'pelabuhan_muat' => 'CNSHA',
                'pelabuhan_bongkar' => 'IDTPP',
            ],
            'entitas' => [
                'importir_nama' => '',
                'importir_alamat' => '',
                'supplier_nama' => 'SHENZHEN SUPPLIER CO',
                'supplier_negara' => 'CN',
                'supplier_alamat' => '',
            ],
            'dokumen' => [
                ['seriDokumen' => 1, 'kodeDokumen' => '380', 'nomorDokumen' => 'INV-910004', 'tanggalDokumen' => '2026-12-16'],
            ],
            'pengangkut' => [
                'cara_angkut' => '1',
                'nama_sarana_pengangkut' => 'MV HARMONY',
                'nomor_voyage' => 'V.101',
                'bendera_kapal' => 'SG',
                'tanggal_tiba' => '2026-12-20',
                'kode_tps' => 'TPS1',
            ],
            'kemasan' => [
                ['seriKemasan' => 1, 'jumlahKemasan' => 5, 'kodeJenisKemasan' => 'PK', 'merkKemasan' => 'SZ'],
            ],
            'kontainer' => [],
            'transaksi' => [
                'kode_valuta' => 'USD',
                'ndbm_kurs' => 16000,
                'fob' => 0,
                'freight' => 200,
                'asuransi' => 50,
                'bruto' => 1100,
                'netto' => 1000,
            ],
            'barang' => [
                [
                    'hs_code' => '85044090',
                    'uraian' => 'POWER INVERTER UNIT',
                    'jumlah' => 10,
                    'satuan' => 'NMB',
                    'netto' => 1000,
                    'fob' => 4200,
                ],
            ],
            'pernyataan' => [
                'nama_ttd' => 'JOHANA MEGAWATI',
                'tanggal_ttd' => '2026-12-16',
                'kota_ttd' => 'JAKARTA',
                'jabatan_ttd' => 'DIREKTUR',
            ],
        ];

        $this->actingAs($this->user)
            ->putJson(route('bc20.update', $doc->id), ['wizard_payload' => $wizardPayload])
            ->assertOk()
            ->assertJsonPath('success', true);

        $doc->refresh();
        $saved = $doc->raw_payload;
        $this->assertNotEmpty($saved['entitas'][0]['namaEntitas']);
        $this->assertNotEmpty($saved['entitas'][0]['alamatEntitas']);
        $this->assertSame('MV HARMONY', $saved['pengangkut'][0]['namaPengangkut']);
        $this->assertEquals(4200.0, (float) $saved['fob']);
        $this->assertEquals(4450.0, (float) $saved['cif']);

        // Stub /status sync containing empty arrays & zeroed totals must NOT clobber rich payload
        $syncService = app(CeisaDocumentSyncService::class);
        $mergeMethod = new \ReflectionMethod(CeisaDocumentSyncService::class, 'mergeCeisaPayload');
        $mergeMethod->setAccessible(true);
        $merged = $mergeMethod->invoke($syncService, $saved, [
            'cif' => 0,
            'fob' => 0,
            'entitas' => [
                ['kodeEntitas' => '1', 'namaEntitas' => '', 'alamatEntitas' => ''],
            ],
            'pengangkut' => [
                ['kodeCaraAngkut' => '1', 'namaPengangkut' => '', 'nomorPengangkut' => ''],
            ],
            'barang' => [
                ['seriBarang' => 1, 'posTarif' => '', 'uraian' => '', 'cif' => 0],
            ],
        ], ['nomor_daftar' => '123456', 'tanggal_daftar' => '2026-12-16'], $doc->nomor_aju);

        $this->assertEquals(4450.0, (float) $merged['cif']);
        $this->assertEquals(4200.0, (float) $merged['fob']);
        $this->assertSame($saved['entitas'][0]['namaEntitas'], $merged['entitas'][0]['namaEntitas']);
        $this->assertSame('MV HARMONY', $merged['pengangkut'][0]['namaPengangkut']);
        $this->assertSame('85044090', $merged['barang'][0]['posTarif']);
        $this->assertSame('123456', $merged['nomorDaftar']);
    }
}

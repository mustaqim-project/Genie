<?php

namespace Tests\Feature;

use App\Models\CeisaDocument;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\Ceisa\CeisaDocumentService;
use App\Services\Ceisa\DocumentBC20Service;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Bc20EnhancementsTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'ceisa.api.read_only' => false,
            'ceisa.api.mock_mode' => true,
        ]);

        $perms = [
            'document.view',
            'document.create',
            'document.edit',
            'document.edit_after_ceisa',
            'ceisa.submit',
        ];
        $permIds = [];
        foreach ($perms as $code) {
            $permIds[] = Permission::firstOrCreate(['code' => $code], ['name' => $code, 'module' => 'core'])->id;
        }

        $role = Role::firstOrCreate(['code' => 'R-BC20-ENH'], ['name' => 'BC 2.0 Specialist']);
        $role->permissions()->syncWithoutDetaching($permIds);

        $this->user = User::factory()->create();
        $this->user->roles()->attach($role->id);
    }

    public function test_build_payload_prorates_item_cif_proportionally_against_header_cif(): void
    {
        $payload = DocumentBC20Service::buildPayload([
            'kode_kantor' => '040300',
            'ndbm_kurs' => 16000,
            'kode_valuta' => 'USD',
            'fob' => 10000,
            'freight' => 1000,
            'asuransi' => 100,
            'bruto' => 1200,
            'netto' => 1000,
            'barang' => [
                ['hs_code' => '84713020', 'uraian' => 'LAPTOP A', 'fob' => 6000, 'netto' => 600, 'tarif_bm' => 0],
                ['hs_code' => '84713020', 'uraian' => 'LAPTOP B', 'fob' => 4000, 'netto' => 400, 'tarif_bm' => 0],
            ],
        ]);

        // Header CIF = 10000 + 1000 + 100 = 11100
        $this->assertEqualsWithDelta(11100.0, $payload['header']['cif'], 0.01);
        $this->assertEqualsWithDelta(6660.0, $payload['barang'][0]['cif'], 0.01);
        $this->assertEqualsWithDelta(4440.0, $payload['barang'][1]['cif'], 0.01);

        $sumBarangCif = array_sum(array_column($payload['barang'], 'cif'));
        $this->assertEqualsWithDelta($payload['header']['cif'], $sumBarangCif, 0.01);
    }

    public function test_compliance_validator_catches_blocking_errors_and_accepts_valid_payload(): void
    {
        $validPayload = DocumentBC20Service::buildPayload([
            'kode_kantor' => '040300',
            'ndbm_kurs' => 16000,
            'kode_valuta' => 'USD',
            'fob' => 5000,
            'freight' => 300,
            'asuransi' => 25,
            'bruto' => 550,
            'netto' => 500,
            'importir_nama' => 'PT MAKMUR ABADI',
            'importir_npwp' => '012345678901000',
            'supplier_nama' => 'SHANGHAI TECH CO LTD',
            'supplier_negara' => 'CN',
            'nama_sarana_pengangkut' => 'EVER GIVEN',
            'pelabuhan_muat' => 'CNSHA',
            'pelabuhan_bongkar' => 'IDTPP',
            'nomor_bc11' => '001234',
            'pos_bc11' => '0001',
            'barang' => [
                ['hs_code' => '38244000', 'uraian' => 'ADMIXTURE PCE', 'fob' => 5000, 'netto' => 500, 'jumlah_kemasan' => 10],
            ],
            'kemasan' => [
                ['seriKemasan' => 1, 'jumlahKemasan' => 10, 'kodeJenisKemasan' => 'DR', 'merkKemasan' => 'N/M'],
            ],
        ]);

        $validReport = DocumentBC20Service::validateCompliance($validPayload);
        $this->assertTrue($validReport['valid']);
        $this->assertEmpty($validReport['errors']);
        $this->assertSame(100, $validReport['score']);

        // Corrupt weight (netto > bruto) and HS code
        $brokenPayload = $validPayload;
        $brokenPayload['netto'] = 900;
        $brokenPayload['bruto'] = 500;
        $brokenPayload['barang'][0]['posTarif'] = '8471';

        $brokenReport = DocumentBC20Service::validateCompliance($brokenPayload);
        $this->assertFalse($brokenReport['valid']);
        $errorCodes = array_column($brokenReport['errors'], 'code');
        $this->assertContains('BRUTO_LT_NETTO', $errorCodes);
        $this->assertContains('HS_8_DIGIT', $errorCodes);
    }

    public function test_store_enforces_bruto_gte_netto_and_stores_accurate_container_and_billing_counts(): void
    {
        // Reject netto > bruto
        $badRes = $this->actingAs($this->user)->post(route('bc20.store'), [
            'kode_kantor' => '040300',
            'ndbm_kurs' => 16000,
            'kode_valuta' => 'USD',
            'fob' => 1000,
            'freight' => 100,
            'asuransi' => 10,
            'bruto' => 100,
            'netto' => 250,
            'supplier_nama' => 'ACME SUPPLIER',
            'supplier_negara' => 'CN',
            'invoice_no' => 'INV-ERR-01',
            'invoice_date' => '2026-11-01',
            'nama_sarana_pengangkut' => 'VESSEL TEST',
            'pelabuhan_muat' => 'CNSHA',
            'pelabuhan_bongkar' => 'IDTPP',
            'barang' => [
                ['hs_code' => '38244000', 'uraian' => 'CHEMICAL', 'fob' => 1000, 'tarif_bm' => 5, 'tarif_ppn' => 11, 'tarif_pph' => 2.5],
            ],
        ]);
        $badRes->assertSessionHasErrors('bruto');

        // Store with 0 containers (e.g., Air freight / LCL) -> total_kontainer should be 0, NOT hardcoded 1
        $okRes = $this->actingAs($this->user)->post(route('bc20.store'), [
            'kode_kantor' => '040300',
            'ndbm_kurs' => 16000,
            'kode_valuta' => 'USD',
            'fob' => 2000,
            'freight' => 200,
            'asuransi' => 20,
            'bruto' => 320,
            'netto' => 300,
            'supplier_nama' => 'ACME AIR SUPPLIER',
            'supplier_negara' => 'CN',
            'invoice_no' => 'INV-AIR-01',
            'invoice_date' => '2026-11-01',
            'bl_no' => 'AWB-881122',
            'nama_sarana_pengangkut' => 'CARGO FLIGHT GA891',
            'pelabuhan_muat' => 'CNSHA',
            'pelabuhan_bongkar' => 'IDCGK',
            'jumlah_kemasan' => 15,
            'barang' => [
                ['hs_code' => '38244000', 'uraian' => 'ELECTRONIC PARTS', 'fob' => 2000, 'tarif_bm' => 5, 'tarif_ppn' => 11, 'tarif_pph' => 2.5],
            ],
        ]);
        $okRes->assertRedirect();

        $doc = CeisaDocument::where('jenis_dokumen', '20')->latest('created_at')->firstOrFail();
        $this->assertSame(0, (int) $doc->total_kontainer);
        $this->assertSame(15, (int) $doc->total_kemasan);
        $this->assertGreaterThan(0, (float) $doc->total_billing);
    }

    public function test_export_json_clone_draft_compliance_check_and_bc20_type_guard(): void
    {
        $payload = DocumentBC20Service::buildPayload([
            'kode_kantor' => '040300',
            'ndbm_kurs' => 16000,
            'kode_valuta' => 'USD',
            'fob' => 4000,
            'freight' => 250,
            'asuransi' => 20,
            'bruto' => 900,
            'netto' => 850,
            'supplier_nama' => 'GLOBAL EXPORT LTD',
            'supplier_negara' => 'SG',
            'nama_sarana_pengangkut' => 'MV SINGAPORE EXPRESS',
            'pelabuhan_muat' => 'SGSIN',
            'pelabuhan_bongkar' => 'IDTPP',
            'barang' => [
                ['hs_code' => '38244000', 'uraian' => 'RESIN ADDITIVE', 'fob' => 4000, 'netto' => 850],
            ],
        ]);

        $bc20 = CeisaDocument::create([
            'nomor_aju' => $payload['nomorAju'],
            'jenis_dokumen' => '20',
            'kode_kantor' => '040300',
            'nama_kantor' => 'KPU Tanjung Priok',
            'status' => 'SPPB',
            'jalur' => 'HIJAU',
            'kode_valuta' => 'USD',
            'ndbm_kurs' => 16000,
            'total_nilai' => 4270,
            'total_nilai_idr' => 68320000,
            'total_bruto' => 900,
            'total_netto' => 850,
            'total_kemasan' => 10,
            'total_kontainer' => 1,
            'total_barang' => 1,
            'raw_payload' => $payload,
        ]);

        // 1. Export JSON download
        $jsonRes = $this->actingAs($this->user)->get(route('bc20.export-json', $bc20->id));
        $jsonRes->assertOk()
            ->assertHeader('Content-Type', 'application/json; charset=utf-8');
        $this->assertStringContainsString($bc20->nomor_aju, $jsonRes->getContent());

        // 2. Clone draft creates fresh DRAFT BC 2.0
        $cloneRes = $this->actingAs($this->user)->post(route('bc20.clone', $bc20->id));
        $cloneRes->assertRedirect();
        $cloned = CeisaDocument::where('id', '!=', $bc20->id)->where('jenis_dokumen', '20')->firstOrFail();
        $this->assertSame('DRAFT', $cloned->status);
        $this->assertNotSame($bc20->nomor_aju, $cloned->nomor_aju);

        // 3. Compliance check endpoint returns score & reconciliation
        $compRes = $this->actingAs($this->user)->postJson(route('bc20.compliance-check', $cloned->id));
        $compRes->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('compliance.valid', true);

        // 4. Filter index by jalur + default pagination (with linked shipment) + search
        \App\Models\Client::firstOrCreate(
            ['code' => 'CL-ENH-TEST'],
            ['name' => 'PT MAKMUR ABADI', 'npwp' => '012345678901000', 'nib' => '9120001234567', 'address' => 'Jakarta']
        );
        $bc20->ensureShipment();
        $this->actingAs($this->user)->get(route('bc20.index'))->assertOk()->assertSee($bc20->nomor_aju);

        $idxRes = $this->actingAs($this->user)->get(route('bc20.index', ['jalur' => 'HIJAU']));
        $idxRes->assertOk()
            ->assertSee($bc20->nomor_aju)
            ->assertDontSee($cloned->nomor_aju);

        // 5. BC 3.0 document accessed through /bc-20/{id} returns 404
        $bc30 = CeisaDocument::create([
            'nomor_aju' => '04033001234520261130000001',
            'jenis_dokumen' => '30',
            'kode_kantor' => '040300',
            'status' => 'DRAFT',
            'kode_valuta' => 'USD',
            'ndbm_kurs' => 16000,
        ]);

        $this->actingAs($this->user)->get(route('bc20.show', $bc30->id))->assertNotFound();
        $this->actingAs($this->user)->get(route('bc20.export-json', $bc30->id))->assertNotFound();
    }

    public function test_check_schema_blocks_invalid_local_payload_before_gateway_call(): void
    {
        $broken = CeisaDocument::create([
            'nomor_aju' => '04032001234520261130000099',
            'jenis_dokumen' => '20',
            'kode_kantor' => '040300',
            'status' => 'DRAFT',
            'kode_valuta' => 'USD',
            'ndbm_kurs' => 16000,
            'total_bruto' => 100,
            'total_netto' => 200,
            'raw_payload' => [
                'nomorAju' => '04032001234520261130000099',
                'kodeKantor' => '040300',
                'ndpbm' => 16000,
                'cif' => 1000,
                'bruto' => 100,
                'netto' => 200,
                'barang' => [
                    ['posTarif' => '3824', 'uraian' => 'BAD HS'],
                ],
            ],
        ]);

        $res = app(CeisaDocumentService::class)->checkSchema($broken);
        $this->assertFalse($res['success']);
        $this->assertSame(422, $res['status_code']);
        $this->assertStringContainsString('Pre-Check Lokal Gagal', $res['message']);
    }
}

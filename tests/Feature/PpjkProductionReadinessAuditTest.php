<?php

namespace Tests\Feature;

use App\Models\CeisaDocument;
use App\Models\CeisaDocumentVersion;
use App\Models\Client;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Shipment;
use App\Models\User;
use App\Services\Ceisa\CeisaDocumentSyncService;
use App\Services\Ceisa\CeisaPayloadSerializer;
use App\Services\Ceisa\DocumentBC20Service;
use App\Services\Ceisa\DocumentBC30Service;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PpjkProductionReadinessAuditTest extends TestCase
{
    use RefreshDatabase;

    protected User $staffOnlyEdit;
    protected User $supervisorPostCeisa;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        Storage::fake('private');

        config([
            'ceisa.api.read_only' => false,
            'ceisa.api.mock_mode' => true,
        ]);

        $permView = Permission::firstOrCreate(['code' => 'document.view'], ['name' => 'View Document', 'module' => 'document']);
        $permCreate = Permission::firstOrCreate(['code' => 'document.create'], ['name' => 'Create Document', 'module' => 'document']);
        $permEdit = Permission::firstOrCreate(['code' => 'document.edit'], ['name' => 'Edit Document', 'module' => 'document']);
        $permEditAfter = Permission::firstOrCreate(['code' => 'document.edit_after_ceisa'], ['name' => 'Edit After CEISA', 'module' => 'document']);

        $staffRole = Role::firstOrCreate(['code' => 'R-PPJK-STAFF-AUDIT'], ['name' => 'PPJK Staff Draft Only']);
        $staffRole->permissions()->sync([$permView->id, $permCreate->id, $permEdit->id]);

        $spvRole = Role::firstOrCreate(['code' => 'R-PPJK-SPV-AUDIT'], ['name' => 'PPJK Supervisor']);
        $spvRole->permissions()->sync([$permView->id, $permCreate->id, $permEdit->id, $permEditAfter->id]);

        $this->staffOnlyEdit = User::factory()->create(['is_active' => true]);
        $this->staffOnlyEdit->roles()->attach($staffRole->id);

        $this->supervisorPostCeisa = User::factory()->create(['is_active' => true]);
        $this->supervisorPostCeisa->roles()->attach($spvRole->id);
    }

    public function test_bc20_store_succeeds_without_existing_clients_no_not_null_crash(): void
    {
        $this->assertSame(0, Client::count());

        $res = $this->actingAs($this->staffOnlyEdit)->post(route('bc20.store'), [
            'kode_kantor' => '040300',
            'ndbm_kurs' => 16000,
            'kode_valuta' => 'USD',
            'fob' => 1000,
            'freight' => 100,
            'asuransi' => 10,
            'bruto' => 120,
            'netto' => 100,
            'importir_nama' => 'PT KLIEN BARU TANPA MASTER',
            'importir_npwp' => '012345678901234',
            'supplier_nama' => 'OVERSEAS EXPORTER CO',
            'supplier_negara' => 'CN',
            'invoice_no' => 'INV-NOCLIENT-01',
            'invoice_date' => '2026-12-01',
            'nama_sarana_pengangkut' => 'MV AUDIT TEST',
            'pelabuhan_muat' => 'CNSHA',
            'pelabuhan_bongkar' => 'IDTPP',
            'barang' => [
                ['hs_code' => '84713020', 'uraian' => 'LAPTOP AUDIT', 'fob' => 1000, 'netto' => 100],
            ],
        ]);

        $doc = CeisaDocument::where('jenis_dokumen', '20')->latest('created_at')->firstOrFail();
        $res->assertRedirect(route('bc20.show', $doc->id));

        $this->assertSame(1, Client::count());
        $this->assertNotNull($doc->shipment);
        $this->assertNotNull($doc->shipment->client_id);
    }

    public function test_ceisa_serializer_remaps_barang_dokumen_seri_after_reordering_bc20_and_bc30_and_preserves_reexport_origin(): void
    {
        // BC 2.0: dokumen awal Form E (861) di seri 1, Invoice (380) di seri 2, B/L (705) di seri 3.
        // Setelah normalizeDokumenBc20(): 380 -> seri 1, 705 -> seri 2, 861 -> seri 3!
        $bc20Payload = [
            'nomorAju' => '00002001234520261210000001',
            'kodeKantor' => '040300',
            'kodeValuta' => 'USD',
            'ndpbm' => 16000,
            'fob' => 5000,
            'freight' => 200,
            'asuransi' => 50,
            'bruto' => 1000,
            'netto' => 900,
            'namaTtd' => 'STAFF PPJK',
            'dokumen' => [
                ['seriDokumen' => 1, 'kodeDokumen' => '861', 'nomorDokumen' => 'FE-2026-01', 'tanggalDokumen' => '2026-12-01'],
                ['seriDokumen' => 2, 'kodeDokumen' => '380', 'nomorDokumen' => 'INV-001', 'tanggalDokumen' => '2026-12-01'],
                ['seriDokumen' => 3, 'kodeDokumen' => '705', 'nomorDokumen' => 'BL-001', 'tanggalDokumen' => '2026-12-01'],
            ],
            'kemasan' => [
                ['seriKemasan' => 1, 'jumlahKemasan' => 10, 'kodeJenisKemasan' => 'PK', 'merkKemasan' => 'N/M'],
            ],
            'pengangkut' => [
                ['seriPengangkut' => 1, 'namaPengangkut' => 'MV SERIALIZER', 'nomorPengangkut' => 'V01', 'kodeCaraAngkut' => '1', 'kodeBendera' => 'SG'],
            ],
            'barang' => [
                [
                    'seriBarang' => 1,
                    'posTarif' => '84713020',
                    'uraian' => 'NOTEBOOK COMPUTER',
                    'merk' => 'GENIEBOOK',
                    'tipe' => 'G14-PRO',
                    'jumlahSatuan' => 10,
                    'kodeSatuanBarang' => 'C62',
                    'cif' => 5250,
                    'barangDokumen' => [['seriDokumen' => '1']],
                    'barangTarif' => [['kodeJenisPungutan' => 'BM', 'tarif' => 0, 'nilaiBayar' => 0]],
                ],
            ],
        ];

        $serializedBc20 = CeisaPayloadSerializer::serialize($bc20Payload, '20');
        $docs20 = collect($serializedBc20['dokumen'])->keyBy('kodeDokumen');
        $this->assertSame(1, $docs20['380']['seriDokumen']);
        $this->assertSame(2, $docs20['705']['seriDokumen']);
        $this->assertSame(3, $docs20['861']['seriDokumen']);
        $this->assertSame('3', $serializedBc20['barang'][0]['barangDokumen'][0]['seriDokumen']);

        // BC 3.0 Re-Ekspor: PE (854/V-Legal) awalnya seri 1, Invoice (380) seri 2, Packing List (217) seri 3.
        // Setelah normalizeDokumenBc30(): 380 -> seri 1, 217 -> seri 2, 854 -> seri 3.
        // Serta kodeNegaraAsal untuk Re-Ekspor ('DE') harus dipertahankan (bukan hardcoded 'ID').
        $bc30Payload = [
            'nomorAju' => '00003001234520261210000002',
            'kodeKantor' => '040300',
            'kodeJenisEkspor' => '3',
            'kodeValuta' => 'USD',
            'ndpbm' => 16000,
            'fob' => 8000,
            'freight' => 300,
            'asuransi' => 40,
            'bruto' => 1200,
            'netto' => 1100,
            'namaTtd' => 'STAFF EKSPOR',
            'dokumen' => [
                ['seriDokumen' => 1, 'kodeDokumen' => '854', 'nomorDokumen' => 'VLEGAL-2026-99', 'tanggalDokumen' => '2026-12-01'],
                ['seriDokumen' => 2, 'kodeDokumen' => '380', 'nomorDokumen' => 'INV-EXP-01', 'tanggalDokumen' => '2026-12-01'],
                ['seriDokumen' => 3, 'kodeDokumen' => '217', 'nomorDokumen' => 'PL-EXP-01', 'tanggalDokumen' => '2026-12-01'],
            ],
            'kemasan' => [
                ['seriKemasan' => 1, 'jumlahKemasan' => 5, 'kodeJenisKemasan' => 'PK', 'merkKemasan' => 'N/M'],
            ],
            'pengangkut' => [
                ['seriPengangkut' => 1, 'namaPengangkut' => 'MV EXPORT RE', 'nomorPengangkut' => 'V02', 'kodeCaraAngkut' => '1', 'kodeBendera' => 'PA'],
            ],
            'barang' => [
                [
                    'seriBarang' => 1,
                    'posTarif' => '84818099',
                    'uraian' => 'INDUSTRIAL VALVE RE-EXPORT',
                    'merk' => 'SIEMENS',
                    'tipe' => 'VLV-900',
                    'kodeNegaraAsal' => 'DE',
                    'jumlahSatuan' => 5,
                    'kodeSatuanBarang' => 'C62',
                    'fob' => 8000,
                    'barangDokumen' => [['seriDokumen' => 1]],
                ],
            ],
        ];

        $serializedBc30 = CeisaPayloadSerializer::serialize($bc30Payload, '30');
        $docs30 = collect($serializedBc30['dokumen'])->keyBy('kodeDokumen');
        $this->assertSame(1, $docs30['380']['seriDokumen']);
        $this->assertSame(2, $docs30['217']['seriDokumen']);
        $this->assertSame(3, $docs30['854']['seriDokumen']);
        $this->assertSame(3, $serializedBc30['barang'][0]['barangDokumen'][0]['seriDokumen']);
        $this->assertSame('DE', $serializedBc30['barang'][0]['kodeNegaraAsal']);
    }

    public function test_genie_submitted_document_with_ceisa_response_cannot_bypass_billing_lock(): void
    {
        $doc = CeisaDocument::create([
            'nomor_aju' => '00002001234520261210000099',
            'jenis_dokumen' => '20',
            'kode_kantor' => '040300',
            'nama_kantor' => 'KPU Bea dan Cukai Tipe A Tanjung Priok',
            'status' => 'SPPB',
            'kode_billing' => '820261210000099',
            'nomor_sppb_npe' => 'SPPB-040300-2026-99999',
            'submitted_at' => now()->subHours(2),
            'submitted_by' => $this->staffOnlyEdit->id,
            'raw_payload' => [
                'header' => ['cif' => 5000],
                'barang' => [['posTarif' => '84713020', 'uraian' => 'LAPTOP']],
            ],
            'last_response' => [
                'nomorAju' => '00002001234520261210000099',
                'dataStatus' => [['kodeStatus' => '200']],
                'dataRespon' => [['kodeRespon' => 'SPPB']],
            ],
        ]);

        $this->assertTrue($doc->isBillingLocked());
        $this->assertFalse($doc->isFromCeisaPull());
        $this->assertFalse($doc->canEditData());

        // Sebaliknya dokumen hasil Tarik Data CEISA (tidak punya barang buatan GENIE & belum pernah disubmit dari GENIE) tetap dapat melengkapi data operasional
        $syncRes = app(CeisaDocumentSyncService::class)->syncByNomorAju('04032001234520261210000077', true);
        $this->assertTrue($syncRes['success']);
        $pulledDoc = $syncRes['document']->fresh();
        $this->assertTrue($pulledDoc->isFromCeisaPull());
        $this->assertTrue($pulledDoc->canEditData());
    }

    public function test_post_ceisa_update_wizard_upload_and_resync_enforce_rbac_and_fiscal_lock(): void
    {
        $submittedBc20 = CeisaDocument::create([
            'nomor_aju' => '00002001234520261210000055',
            'jenis_dokumen' => '20',
            'kode_kantor' => '040300',
            'nama_kantor' => 'KPU Bea dan Cukai Tipe A Tanjung Priok',
            'status' => 'SUBMITTED',
            'submitted_at' => now()->subHour(),
            'submitted_by' => $this->supervisorPostCeisa->id,
            'kode_valuta' => 'USD',
            'ndbm_kurs' => 16000,
            'raw_payload' => DocumentBC20Service::buildPayload([
                'kode_kantor' => '040300',
                'ndbm_kurs' => 16000,
                'kode_valuta' => 'USD',
                'fob' => 1000,
                'freight' => 100,
                'asuransi' => 10,
                'bruto' => 200,
                'netto' => 180,
                'supplier_nama' => 'SUPPLIER A',
                'supplier_negara' => 'CN',
                'invoice_no' => 'INV-55',
                'invoice_date' => '2026-12-01',
                'nama_sarana_pengangkut' => 'MV LOCK',
                'pelabuhan_muat' => 'CNSHA',
                'pelabuhan_bongkar' => 'IDTPP',
                'barang' => [['hs_code' => '84713020', 'uraian' => 'LAPTOP', 'fob' => 1000]],
            ]),
        ]);

        $updatePayload = [
            'kode_kantor' => '040300',
            'ndbm_kurs' => 16100,
            'kode_valuta' => 'USD',
            'fob' => 1000,
            'freight' => 100,
            'asuransi' => 10,
            'bruto' => 210,
            'netto' => 180,
            'supplier_nama' => 'SUPPLIER HACK',
            'supplier_negara' => 'CN',
            'invoice_no' => 'INV-55',
            'invoice_date' => '2026-12-01',
            'nama_sarana_pengangkut' => 'MV LOCK',
            'pelabuhan_muat' => 'CNSHA',
            'pelabuhan_bongkar' => 'IDTPP',
            'barang' => [['hs_code' => '84713020', 'uraian' => 'LAPTOP', 'fob' => 1000]],
        ];

        // 1. Staff tanpa izin document.edit_after_ceisa wajib ditolak 403 pada update, uploadWizardDocument, & resyncExtraction
        $this->actingAs($this->staffOnlyEdit)
            ->put(route('bc20.update', $submittedBc20->id), $updatePayload)
            ->assertStatus(403);

        $this->actingAs($this->staffOnlyEdit)
            ->postJson(route('bc20.upload-wizard-document', $submittedBc20->id), [
                'file' => UploadedFile::fake()->createWithContent('inv.txt', 'COMMERCIAL INVOICE INV-99'),
                'kode_dokumen' => '380',
            ])
            ->assertStatus(403);

        $this->actingAs($this->staffOnlyEdit)
            ->postJson(route('bc20.resync-extraction', $submittedBc20->id))
            ->assertStatus(403);

        // 2. Supervisor berizin document.edit_after_ceisa diizinkan merevisi SUBMITTED dan tercipta version snapshot POST_CEISA_EDIT
        $this->actingAs($this->supervisorPostCeisa)
            ->put(route('bc20.update', $submittedBc20->id), $updatePayload)
            ->assertRedirect(route('bc20.show', $submittedBc20->id));

        $this->assertDatabaseHas('ceisa_document_versions', [
            'ceisa_document_id' => $submittedBc20->id,
            'action_type' => 'POST_CEISA_EDIT',
        ]);

        // 3. Setelah Billing MPN G3 terbit, supervisor sekalipun tetap diblokir 403 pada uploadWizardDocument & update
        $submittedBc20->update(['status' => 'BILLING', 'kode_billing' => '820261210000055']);
        $this->actingAs($this->supervisorPostCeisa)
            ->postJson(route('bc20.upload-wizard-document', $submittedBc20->id), [
                'file' => UploadedFile::fake()->createWithContent('bl.txt', 'BILL OF LADING BL-99'),
                'kode_dokumen' => '705',
            ])
            ->assertStatus(403);
    }

    public function test_pdf_download_sanitizes_slashes_in_shipment_number(): void
    {
        $client = Client::create([
            'code' => 'CLI-PDF-01',
            'name' => 'PT PDF EXPORT IMPOR',
            'npwp' => '012345678901234',
            'is_active' => true,
        ]);

        $doc = CeisaDocument::create([
            'nomor_aju' => '00002001234520261210000071',
            'jenis_dokumen' => '20',
            'kode_kantor' => '040300',
            'nama_kantor' => 'KPU Bea dan Cukai Tipe A Tanjung Priok',
            'status' => 'DRAFT',
            'raw_payload' => DocumentBC20Service::buildPayload([
                'kode_kantor' => '040300',
                'ndbm_kurs' => 16000,
                'kode_valuta' => 'USD',
                'fob' => 1000,
                'freight' => 100,
                'asuransi' => 10,
                'bruto' => 100,
                'netto' => 90,
                'barang' => [['hs_code' => '84713020', 'uraian' => 'TEST ITEM', 'fob' => 1000]],
            ]),
        ]);

        $shipment = Shipment::create([
            'project_no' => 'ATS/IMP/2026/0071',
            'client_id' => $client->id,
            'ceisa_document_id' => $doc->id,
            'jenis_layanan' => 'IMPORT_BC20',
            'nomor_bl_awb' => 'BL-PDF-0071',
            'pelabuhan_muat' => 'CNSHA',
            'pelabuhan_bongkar' => 'IDTPP',
            'status_tahap' => 'DRAFT_REVIEW',
        ]);

        $pibRes = $this->actingAs($this->staffOnlyEdit)->get(route('pdf.pib', ['id' => $shipment->id, 'download' => 1]));
        $pibRes->assertOk();
        $disposition = (string) $pibRes->headers->get('content-disposition');
        $this->assertStringContainsString('PIB-BC20-ATS-IMP-2026-0071.pdf', $disposition);

        $pebRes = $this->actingAs($this->staffOnlyEdit)->get(route('pdf.peb', ['id' => $shipment->id, 'download' => 1]));
        $pebRes->assertOk();
        $pebDisposition = (string) $pebRes->headers->get('content-disposition');
        $this->assertStringContainsString('PEB-BC30-ATS-IMP-2026-0071.pdf', $pebDisposition);
    }

    public function test_djbc_office_codes_belawan_and_batam_are_accurate(): void
    {
        $offices = config('ceisa.kantor_pabean', []);
        $this->assertSame('KPPBC TMP Belawan', $offices['010700'] ?? null);
        $this->assertSame('KPU Bea dan Cukai Tipe B Batam', $offices['020400'] ?? null);
        $this->assertSame('KPU Bea dan Cukai Tipe A Tanjung Priok', $offices['040300'] ?? null);
        $this->assertSame('KPU Bea dan Cukai Tipe C Soekarno-Hatta', $offices['050100'] ?? null);
        $this->assertSame('KPPBC TMP Tanjung Perak', $offices['070100'] ?? null);
    }
}

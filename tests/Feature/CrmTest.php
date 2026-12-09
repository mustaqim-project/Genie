<?php

namespace Tests\Feature;

use App\Models\CeisaDocument;
use App\Models\Client;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CrmTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_crm_index_loads_with_ceisa_documents_successfully(): void
    {
        $admin = User::where('email', 'admin@agungtrans.co.id')->first();
        $this->actingAs($admin);

        // Buat dummy CeisaDocument
        CeisaDocument::create([
            'nomor_aju' => '04030012345620261020000001',
            'jenis_dokumen' => '20',
            'status' => 'BILLING',
            'status_description' => 'Billing Terbit',
            'nama_mitra_luar_negeri' => 'Shanghai Electric Co',
            'negara_mitra_luar_negeri' => 'CN',
        ]);

        $response = $this->get(route('crm.index'));
        $response->assertStatus(200);
        $response->assertSee('04030012345620261020000001');
        $response->assertSee('Shanghai Electric Co');
        $response->assertSee('Billing Terbit');
    }

    public function test_can_store_client_via_form(): void
    {
        $admin = User::where('email', 'admin@agungtrans.co.id')->first();
        $this->actingAs($admin);

        $postData = [
            'name' => 'PT. INDONESIA MAJU LOGISTIK',
            'npwp' => '01.234.567.8-012.000',
            'nib' => '9120001234567',
            'pic_name' => 'Bpk. Budi Santoso',
            'phone' => '081298765432',
            'email' => 'import@indonesiamaju.co.id',
            'address' => 'Kawasan Industri MM2100, Cikarang',
        ];

        $response = $this->post(route('crm.clients.store'), $postData);
        $response->assertStatus(302);

        $this->assertDatabaseHas('clients', [
            'name' => 'PT. INDONESIA MAJU LOGISTIK',
            'npwp' => '01.234.567.8-012.000',
            'pic_name' => 'Bpk. Budi Santoso',
        ]);
    }

    public function test_can_store_client_via_ajax_json(): void
    {
        $admin = User::where('email', 'admin@agungtrans.co.id')->first();
        $this->actingAs($admin);

        $postData = [
            'name' => 'PT. JINDI MATERIAL INDONESIA',
            'npwp' => '75.296.714.1-041.000',
            'pic_name' => 'Hendra Setiawan',
            'phone' => '081198765432',
        ];

        $response = $this->postJson(route('crm.clients.store'), $postData);
        $response->assertStatus(200);
        $response->assertJson([
            'status' => 'success',
            'data' => [
                'name' => 'PT. JINDI MATERIAL INDONESIA',
                'npwp' => '75.296.714.1-041.000',
            ],
        ]);

        $this->assertDatabaseHas('clients', [
            'name' => 'PT. JINDI MATERIAL INDONESIA',
            'npwp' => '75.296.714.1-041.000',
        ]);
    }

    public function test_can_upload_multiple_legal_files_on_create_edit_and_detail_endpoints(): void
    {
        Storage::fake('private');

        $admin = User::where('email', 'admin@agungtrans.co.id')->firstOrFail();
        $this->actingAs($admin);

        // 1. Create client sekaligus upload NIB, NPWP, KTP, Surat Kuasa, + 2 extra_legal_files[]
        $skDate = now()->addMonths(10)->format('Y-m-d');
        $resCreate = $this->post(route('crm.clients.store'), [
            'name' => 'PT. MULTI LEGALITAS UTAMA',
            'client_type' => 'IMPORTIR_EKSPORTIR',
            'npwp' => '09.876.543.2-111.000',
            'nib' => '9120088776655',
            'pic_name' => 'Budi Legal',
            'phone' => '081255556666',
            'email' => 'legal@multilegal.co.id',
            'city' => 'Bekasi',
            'payment_terms_days' => 30,
            'credit_limit_idr' => 250000000,
            'surat_kuasa_expired_at' => $skDate,
            'address' => 'Kawasan Jababeka II',
            'notes' => 'Prioritas jalur hijau',
            'nib_file' => UploadedFile::fake()->create('nib_utama.pdf', 50, 'application/pdf'),
            'npwp_file' => UploadedFile::fake()->create('npwp_utama.pdf', 50, 'application/pdf'),
            'ktp_file' => UploadedFile::fake()->create('ktp_direktur.jpg', 50, 'image/jpeg'),
            'surat_kuasa_file' => UploadedFile::fake()->create('sk_ppjk.pdf', 50, 'application/pdf'),
            'extra_legal_files' => [
                UploadedFile::fake()->create('Domisili_Usaha.pdf', 40, 'application/pdf'),
                UploadedFile::fake()->create('SPPKP_Pajak.png', 40, 'image/png'),
            ],
        ]);
        $resCreate->assertRedirect()->assertSessionHas('success');

        $client = Client::where('name', 'PT. MULTI LEGALITAS UTAMA')->firstOrFail();
        $this->assertEquals('COMPLETE', $client->kyc_status);
        $this->assertEquals(250000000.0, (float) $client->credit_limit_idr);
        $this->assertCount(6, Storage::disk('private')->files("clients/{$client->id}"));

        // Show detail JSON mengembalikan doc_type, legal_completeness, & surat_kuasa_expired_at_input
        $resShow = $this->getJson(route('crm.clients.show', $client->id));
        $resShow->assertStatus(200)
            ->assertJsonPath('data.kyc_status', 'COMPLETE')
            ->assertJsonPath('data.legal_completeness.score_pct', 100)
            ->assertJsonPath('data.surat_kuasa_expired_at_input', $skDate);
        $this->assertCount(6, $resShow->json('data.legal_files'));
        $docTypes = collect($resShow->json('data.legal_files'))->pluck('doc_type')->all();
        $this->assertContains('NIB', $docTypes);
        $this->assertContains('NPWP', $docTypes);
        $this->assertContains('KTP', $docTypes);
        $this->assertContains('SURAT_KUASA', $docTypes);
        $this->assertContains('LAINNYA', $docTypes);

        // 2. Update/Edit client sekaligus upload Akta/SK, API, + 1 extra file
        $resUpdate = $this->put(route('crm.clients.update', $client->id), [
            'name' => 'PT. MULTI LEGALITAS UTAMA',
            'client_type' => 'IMPORTIR_EKSPORTIR',
            'npwp' => '09.876.543.2-111.000',
            'nib' => '9120088776655',
            'pic_name' => 'Budi Legal',
            'phone' => '081255556666',
            'email' => 'legal@multilegal.co.id',
            'city' => 'Bekasi',
            'payment_terms_days' => 45,
            'credit_limit_idr' => 500000000,
            'surat_kuasa_expired_at' => $skDate,
            'address' => 'Kawasan Jababeka II Blok C',
            'notes' => 'Limit kredit dinaikkan & legal lengkap',
            'akta_sk_file' => UploadedFile::fake()->create('akta_sk.pdf', 60, 'application/pdf'),
            'api_file' => UploadedFile::fake()->create('api_u.pdf', 60, 'application/pdf'),
            'extra_legal_files' => [
                UploadedFile::fake()->create('Surat_Pernyataan_Impor.pdf', 40, 'application/pdf'),
            ],
        ]);
        $resUpdate->assertRedirect()->assertSessionHas('success');

        $client->refresh();
        $this->assertEquals(45, $client->payment_terms_days);
        $this->assertEquals(500000000.0, (float) $client->credit_limit_idr);
        $this->assertCount(9, Storage::disk('private')->files("clients/{$client->id}"));

        // 3. Upload multiple legal files di endpoint detail upload-legal (named slots + extra + files[])
        $this->post(route('crm.clients.upload-legal', $client->id), [
            'nib_file' => UploadedFile::fake()->create('nib_revisi.pdf', 30, 'application/pdf'),
            'extra_legal_files' => [
                UploadedFile::fake()->create('BPOM_Izin_Edar.pdf', 30, 'application/pdf'),
            ],
        ])->assertRedirect()->assertSessionHas('success');
        $this->assertCount(11, Storage::disk('private')->files("clients/{$client->id}"));

        $this->postJson(route('crm.clients.upload-legal', $client->id), [
            'doc_type' => 'API',
            'files' => [
                UploadedFile::fake()->create('api_lampiran_1.pdf', 30, 'application/pdf'),
                UploadedFile::fake()->create('api_lampiran_2.pdf', 30, 'application/pdf'),
            ],
        ])->assertStatus(200)
            ->assertJsonPath('uploaded_count', 2)
            ->assertJsonCount(13, 'legal_files');

        // Reject file berbahaya & submit kosong
        $this->postJson(route('crm.clients.upload-legal', $client->id), [
            'extra_legal_files' => [
                UploadedFile::fake()->create('exploit.php', 10, 'application/x-php'),
            ],
        ])->assertStatus(422);

        $this->postJson(route('crm.clients.upload-legal', $client->id), [])->assertStatus(422);
    }

    public function test_crm_create_edit_and_detail_modals_share_consistent_form_fields_and_multi_legal_upload(): void
    {
        $admin = User::where('email', 'admin@agungtrans.co.id')->firstOrFail();

        $res = $this->actingAs($admin)->get(route('crm.index'));
        $res->assertStatus(200);

        $html = $res->getContent();

        // Ketiga form modal (Create, Edit, Detail Legal) mendukung multipart/form-data
        $this->assertMatchesRegularExpression('/id="form-create-client"[^>]*enctype="multipart\/form-data"/', $html);
        $this->assertMatchesRegularExpression('/id="form-edit-client"[^>]*enctype="multipart\/form-data"/', $html);
        $this->assertMatchesRegularExpression('/id="form-detail-legal-upload"[^>]*enctype="multipart\/form-data"/', $html);

        // Semua field terstandarisasi dan slot multi-legalitas muncul merata
        $this->assertSame(2, substr_count($html, 'name="credit_limit_idr"'));
        $this->assertSame(2, substr_count($html, 'name="notes"'));
        $this->assertSame(3, substr_count($html, 'name="nib_file"'));
        $this->assertSame(3, substr_count($html, 'name="npwp_file"'));
        $this->assertSame(3, substr_count($html, 'name="ktp_file"'));
        $this->assertSame(3, substr_count($html, 'name="surat_kuasa_file"'));
        $this->assertSame(3, substr_count($html, 'name="akta_sk_file"'));
        $this->assertSame(3, substr_count($html, 'name="api_file"'));
        $this->assertSame(3, substr_count($html, 'name="extra_legal_files[]"'));
    }
}

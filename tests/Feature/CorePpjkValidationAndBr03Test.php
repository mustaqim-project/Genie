<?php

namespace Tests\Feature;

use App\Jobs\Import\ExtractBatchZipJob;
use App\Models\Client;
use App\Models\HsCode;
use App\Models\ImportBatch;
use App\Models\ImportDocument;
use App\Models\ImportField;
use App\Models\ImportFile;
use App\Models\ImportItem;
use App\Models\ImportValidation;
use App\Models\Permission;
use App\Models\ProjectJumpRequest;
use App\Models\Quotation;
use App\Models\Role;
use App\Models\SalesOrder;
use App\Models\Shipment;
use App\Models\ShipmentStageEntry;
use App\Models\User;
use App\Services\Shipment\CrossDocumentValidationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
use ZipArchive;

class CorePpjkValidationAndBr03Test extends TestCase
{
    use RefreshDatabase;

    protected User $docStaff;
    protected User $docSpv;
    protected User $adminUser;
    protected string $tempDir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->seed(\Database\Seeders\StagePrerequisiteSeeder::class);

        Storage::fake('private');
        Storage::fake('public');

        $this->docStaff = User::where('email', 'doc.staff@agungtrans.co.id')->firstOrFail();
        $this->docSpv = User::where('email', 'spv.doc@agungtrans.co.id')->firstOrFail();
        $this->adminUser = User::where('email', 'admin@agungtrans.co.id')->firstOrFail();

        $this->tempDir = storage_path('framework/testing/core_ppjk_test_' . uniqid());
        File::makeDirectory($this->tempDir, 0755, true);
    }

    protected function tearDown(): void
    {
        if (File::exists($this->tempDir)) {
            File::deleteDirectory($this->tempDir);
        }

        parent::tearDown();
    }

    protected function makeZipUploadedFile(string $filename, array $entries): UploadedFile
    {
        $zipPath = $this->tempDir . DIRECTORY_SEPARATOR . uniqid() . '_' . $filename;
        $zip = new ZipArchive();
        $zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        foreach ($entries as $entryName => $content) {
            $zip->addFromString($entryName, $content);
        }
        $zip->close();

        return new UploadedFile($zipPath, $filename, 'application/zip', null, true);
    }

    protected function makeValidClient(string $codeSuffix, int $daysRemaining = 60, bool $active = true): Client
    {
        return Client::create([
            'code' => 'CLI-TEST-' . $codeSuffix,
            'name' => 'PT Uji PPJK ' . $codeSuffix,
            'npwp' => '0123456789012345',
            'nib' => '8120001234567',
            'address' => 'Jakarta Utara',
            'surat_kuasa_expired_at' => now()->addDays($daysRemaining)->toDateString(),
            'is_active' => $active,
        ]);
    }

    // =========================================================================
    // R2.4: HTTP ZIP Dispatch, Zip Bomb HTTP Rejections, Mixed Upload, F16 Jump
    // =========================================================================

    public function test_http_zip_upload_dispatches_extract_batch_zip_job(): void
    {
        $client = $this->makeValidClient('ZIP01');
        $zipFile = $this->makeZipUploadedFile('bundle.zip', [
            'invoice.pdf' => "%PDF-1.4\nINVOICE INV-2026-001 BL COSU123456\n%%EOF",
            'packing_list.pdf' => "%PDF-1.4\nPACKING LIST PL-2026-001 BL COSU123456\n%%EOF",
        ]);

        Queue::fake([ExtractBatchZipJob::class]);

        $response = $this->actingAs($this->docStaff)->postJson(route('core.import.store'), [
            'files' => [$zipFile],
            'client_id' => $client->id,
            'type' => 'IMPORT',
            'notes' => 'Test ZIP dispatch',
        ]);

        $response->assertOk()->assertJsonPath('status', 'success');
        Queue::assertPushed(ExtractBatchZipJob::class, 1);

        $batch = ImportBatch::latest()->firstOrFail();
        $this->assertEquals('PROCESSING', $batch->status);
    }

    public function test_zip_bomb_http_rejections_for_traversal_depth_and_nested_zip(): void
    {
        $client = $this->makeValidClient('BOMB');

        // 1. Path traversal (../)
        $traversalZip = $this->makeZipUploadedFile('traversal.zip', [
            '../../evil.pdf' => '%PDF-1.4 evil',
        ]);
        $this->actingAs($this->docStaff)->postJson(route('core.import.store'), [
            'files' => [$traversalZip],
            'client_id' => $client->id,
            'type' => 'IMPORT',
        ])->assertStatus(422)
            ->assertJsonPath('status', 'error');

        // 2. Depth > 2 (a/b/c/file.pdf => 3 nested dirs)
        $deepZip = $this->makeZipUploadedFile('deep.zip', [
            'dir1/dir2/dir3/deep.pdf' => '%PDF-1.4 deep',
        ]);
        $this->actingAs($this->docStaff)->postJson(route('core.import.store'), [
            'files' => [$deepZip],
            'client_id' => $client->id,
            'type' => 'IMPORT',
        ])->assertStatus(422)
            ->assertJsonPath('status', 'error');

        // 3. Nested .zip inside .zip
        $nestedZip = $this->makeZipUploadedFile('nested.zip', [
            'inner.zip' => 'PKfakezip',
        ]);
        $this->actingAs($this->docStaff)->postJson(route('core.import.store'), [
            'files' => [$nestedZip],
            'client_id' => $client->id,
            'type' => 'IMPORT',
        ])->assertStatus(422)
            ->assertJsonPath('status', 'error');
    }

    public function test_mixed_upload_zip_and_standalone_pdf_preserves_total_files(): void
    {
        $client = $this->makeValidClient('MIXED');

        $standalonePdf = UploadedFile::fake()->createWithContent(
            'BL_STANDALONE.pdf',
            "%PDF-1.4\nBILL OF LADING NO: MAEU998877\n%%EOF"
        );
        $zipFile = $this->makeZipUploadedFile('extra_docs.zip', [
            'INVOICE_INNER.pdf' => "%PDF-1.4\nCOMMERCIAL INVOICE NO: INV-9988\n%%EOF",
            'PACKING_INNER.pdf' => "%PDF-1.4\nPACKING LIST NO: PL-9988\n%%EOF",
        ]);

        $response = $this->actingAs($this->docStaff)->postJson(route('core.import.store'), [
            'files' => [$standalonePdf, $zipFile],
            'client_id' => $client->id,
            'type' => 'IMPORT',
        ]);

        $response->assertOk()->assertJsonPath('status', 'success');

        $batch = ImportBatch::latest()->firstOrFail();
        $this->assertEquals(3, $batch->total_files);
        $this->assertEquals(3, $batch->processed_files);
        $this->assertEquals(3, $batch->success_count);
        $this->assertEquals('READY', $batch->status);
        $this->assertEquals(3, ImportFile::where('batch_id', $batch->id)->count());
    }

    public function test_mixed_upload_zip_first_then_standalone_pdf_preserves_total_files_and_validates_all(): void
    {
        $client = $this->makeValidClient('MIXZIP1');

        $zipFile = $this->makeZipUploadedFile('first_bundle.zip', [
            'INVOICE_INNER.pdf' => "%PDF-1.4\nCOMMERCIAL INVOICE NO: INV-ZFIRST-01\nBL NO: BL-ZFIRST-01\n%%EOF",
            'PACKING_INNER.pdf' => "%PDF-1.4\nPACKING LIST NO: PL-ZFIRST-01\nBL NO: BL-ZFIRST-01\n%%EOF",
        ]);
        $standalonePdf = UploadedFile::fake()->createWithContent(
            'BL_LAST.pdf',
            "%PDF-1.4\nBILL OF LADING NO: BL-ZFIRST-01\n%%EOF"
        );

        $response = $this->actingAs($this->docStaff)->postJson(route('core.import.store'), [
            'files' => [$zipFile, $standalonePdf],
            'client_id' => $client->id,
            'type' => 'IMPORT',
        ]);

        $response->assertOk()->assertJsonPath('status', 'success');

        $batch = ImportBatch::latest()->firstOrFail();
        $this->assertSame(3, (int) $batch->total_files);
        $this->assertSame(3, (int) $batch->processed_files);
        $this->assertSame(3, (int) $batch->success_count);
        $this->assertSame('READY', $batch->status);
        $this->assertSame(3, ImportFile::where('batch_id', $batch->id)->count());

        $standaloneDoc = ImportDocument::where('batch_id', $batch->id)
            ->whereHas('file', fn ($q) => $q->where('original_name', 'BL_LAST.pdf'))
            ->firstOrFail();
        $this->assertGreaterThan(
            0,
            ImportValidation::where('document_id', $standaloneDoc->id)->count(),
            'RunCrossValidationJob must run after all standalone and extracted files complete.'
        );
    }

    public function test_batch_import_apply_to_shipment_enforces_br03_and_blocks_null_client(): void
    {
        // Pastikan ada client valid di DB agar jika ada fallback Client::first() pasti terdeteksi
        $validClient = $this->makeValidClient('APPLYOK', 60);
        $shortSkClient = $this->makeValidClient('APPLY29', 29);

        $initialShipmentCount = Shipment::count();

        // 1. Batch tanpa client_id (null) harus ditolak 422 JSON & flash error web, 0 Shipment tercipta
        $nullClientBatch = ImportBatch::create([
            'batch_no' => 'BAT-NULL-CLI',
            'uploaded_by_id' => $this->docStaff->id,
            'client_id' => null,
            'type' => 'IMPORT',
            'status' => 'READY',
        ]);
        $nullDoc = $this->makeImportDocumentWithFields($nullClientBatch, [
            'nomor_bl_awb' => 'BL-APPLY-NULL-01',
            'total_nilai_valuta' => '5000',
        ], 'INVOICE');

        $this->actingAs($this->docStaff)
            ->postJson(route('core.import.apply', $nullDoc->id))
            ->assertStatus(422)
            ->assertJsonPath('status', 'error');

        $this->actingAs($this->docStaff)
            ->post(route('core.import.apply', $nullDoc->id))
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertSame($initialShipmentCount, Shipment::count());

        // 2. Batch dengan klien Surat Kuasa < 30 hari harus ditolak 422 JSON & flash error web, 0 Shipment tercipta
        $shortBatch = ImportBatch::create([
            'batch_no' => 'BAT-SHORT-SK',
            'uploaded_by_id' => $this->docStaff->id,
            'client_id' => $shortSkClient->id,
            'type' => 'IMPORT',
            'status' => 'READY',
        ]);
        $shortDoc = $this->makeImportDocumentWithFields($shortBatch, [
            'nomor_bl_awb' => 'BL-APPLY-29D-01',
            'total_nilai_valuta' => '5000',
        ], 'INVOICE');

        $this->actingAs($this->docStaff)
            ->postJson(route('core.import.apply', $shortDoc->id))
            ->assertStatus(422)
            ->assertJsonPath('status', 'error');

        $this->actingAs($this->docStaff)
            ->post(route('core.import.apply', $shortDoc->id))
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertSame($initialShipmentCount, Shipment::count());

        // 3. Batch dengan klien valid (>= 30 hari) berhasil membuat Shipment
        $validBatch = ImportBatch::create([
            'batch_no' => 'BAT-VALID-SK',
            'uploaded_by_id' => $this->docStaff->id,
            'client_id' => $validClient->id,
            'type' => 'IMPORT',
            'status' => 'READY',
        ]);
        $validDoc = $this->makeImportDocumentWithFields($validBatch, [
            'nomor_bl_awb' => 'BL-APPLY-VALID-01',
            'total_nilai_valuta' => '5000',
        ], 'INVOICE');

        $this->actingAs($this->docStaff)
            ->post(route('core.import.apply', $validDoc->id))
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertDatabaseHas('shipments', [
            'nomor_bl_awb' => 'BL-APPLY-VALID-01',
            'client_id' => $validClient->id,
        ]);
    }

    public function test_document_extraction_expand_and_classify_bundle_rejects_zip_bomb_and_traversal(): void
    {
        $client = $this->makeValidClient('EXTRZIP');

        // 1. Path traversal via parse-documents (expandAndClassifyBundle)
        $traversalZip = $this->makeZipUploadedFile('bundle_traversal.zip', [
            '../../evil.pdf' => '%PDF-1.4 evil',
        ]);
        $this->actingAs($this->docStaff)
            ->postJson(route('core.document.parse-documents'), [
                'bundle_files' => [$traversalZip],
                'client_id' => $client->id,
                'type' => 'IMPORT',
                'use_ai' => false,
            ])
            ->assertStatus(422)
            ->assertJsonPath('status', 'error');

        // 2. Nested .zip via parse-documents
        $nestedZip = $this->makeZipUploadedFile('bundle_nested.zip', [
            'inner.zip' => 'PKfakezip',
        ]);
        $this->actingAs($this->docStaff)
            ->postJson(route('core.document.parse-documents'), [
                'bundle_files' => [$nestedZip],
                'client_id' => $client->id,
                'type' => 'IMPORT',
                'use_ai' => false,
            ])
            ->assertStatus(422)
            ->assertJsonPath('status', 'error');

        // 3. Extreme depth > 10 levels via parse-documents (masih ditolak; folder normal <= 10 tingkat diizinkan)
        $deepZip = $this->makeZipUploadedFile('bundle_deep.zip', [
            'd1/d2/d3/d4/d5/d6/d7/d8/d9/d10/d11/deep.pdf' => '%PDF-1.4 deep',
        ]);
        $this->actingAs($this->docStaff)
            ->postJson(route('core.document.parse-documents'), [
                'bundle_files' => [$deepZip],
                'client_id' => $client->id,
                'type' => 'IMPORT',
                'use_ai' => false,
            ])
            ->assertStatus(422)
            ->assertJsonPath('status', 'error');

        // 4. Compression ratio > 100:1 bomb via parse-documents
        $bombZip = $this->makeZipUploadedFile('bundle_bomb.zip', [
            'bomb1.txt' => str_repeat('0', 500000),
            'bomb2.txt' => str_repeat('0', 500000),
        ]);
        $compressedSize = filesize($bombZip->getRealPath()) ?: 1;
        if ((1000000 / $compressedSize) > 100) {
            $this->actingAs($this->docStaff)
                ->postJson(route('core.document.parse-documents'), [
                    'bundle_files' => [$bombZip],
                    'client_id' => $client->id,
                    'type' => 'IMPORT',
                    'use_ai' => false,
                ])
                ->assertStatus(422)
                ->assertJsonPath('status', 'error');
        }
    }

    public function test_split_review_guards_new_and_jump_approval_workflow_enforces_rbac(): void
    {
        $client = $this->makeValidClient('JUMP');

        $batch = ImportBatch::create([
            'batch_no' => 'BAT-JUMP-01',
            'uploaded_by_id' => $this->docStaff->id,
            'client_id' => $client->id,
            'type' => 'IMPORT',
            'status' => 'READY',
            'total_files' => 1,
            'processed_files' => 1,
            'success_count' => 1,
        ]);

        $importFile = ImportFile::create([
            'batch_id' => $batch->id,
            'original_name' => 'INV_JUMP.pdf',
            'file_path' => 'import_batches/test/inv.pdf',
            'file_size_kb' => 10,
            'file_hash' => hash('sha256', 'inv-jump-content'),
            'mime_type' => 'application/pdf',
            'status' => 'READY',
        ]);

        $unlinkedDoc = ImportDocument::create([
            'file_id' => $importFile->id,
            'batch_id' => $batch->id,
            'shipment_id' => null,
            'document_type' => 'INVOICE',
            'review_status' => 'PENDING',
        ]);

        // Unlinked document must never render /core/import/jump/new
        $reviewRes = $this->actingAs($this->docStaff)->get(route('core.import.review', $unlinkedDoc->id));
        $reviewRes->assertOk()
            ->assertDontSee('/core/import/jump/new');

        // Link to a shipment satisfying DRAFT_REVIEW prerequisites
        $shipment = Shipment::create([
            'project_no' => 'PRJ-JUMP-01',
            'client_id' => $client->id,
            'jenis_layanan' => 'IMPORT_BC20',
            'nomor_bl_awb' => 'BL-JUMP-001',
            'total_nilai_valuta' => 15000,
            'status_tahap' => 'DOC_COLLECTING',
        ]);
        foreach (['INVOICE', 'PACKING_LIST', 'BL_AWB'] as $docType) {
            $shipment->documents()->create([
                'jenis_dokumen' => $docType,
                'nama_file' => strtolower($docType) . '.pdf',
                'file_path' => "shipment_docs/{$shipment->id}/" . strtolower($docType) . '.pdf',
                'file_size_kb' => 10,
                'status' => 'VERIFIED',
                'is_current' => true,
                'version' => 1,
            ]);
        }
        $unlinkedDoc->update(['shipment_id' => $shipment->id]);

        $this->actingAs($this->docStaff)
            ->get(route('core.import.review', $unlinkedDoc->id))
            ->assertOk()
            ->assertSee(route('core.import.jump', $shipment->id));

        // R-DOC requests jump to DRAFT_REVIEW (requires R-DOC-SPV approval)
        $jumpRes = $this->actingAs($this->docStaff)->postJson(route('core.import.jump', $shipment->id), [
            'target_stage' => 'DRAFT_REVIEW',
            'reason' => 'Dokumen historis siap review PIB',
            'financial_treatment' => 'OPENING_BALANCE',
        ]);
        $jumpRes->assertOk()->assertJsonPath('jump_request.status', 'PENDING');

        $jumpReq = ProjectJumpRequest::where('shipment_id', $shipment->id)->firstOrFail();

        // R-DOC cannot approve
        $this->actingAs($this->docStaff)
            ->postJson(route('core.import.jump-requests.approve', $jumpReq->id))
            ->assertStatus(403);

        // R-DOC-SPV approves -> stage advances & ShipmentStageEntry rows are created
        $this->actingAs($this->docSpv)
            ->postJson(route('core.import.jump-requests.approve', $jumpReq->id))
            ->assertOk()
            ->assertJsonPath('jump_request.status', 'APPROVED');

        $this->assertEquals('DRAFT_REVIEW', $shipment->fresh()->status_tahap);
        $this->assertEquals('IMPORTED', ShipmentStageEntry::where('shipment_id', $shipment->id)->where('stage_number', 1)->value('entry_mode'));
        $this->assertEquals('IMPORTED', ShipmentStageEntry::where('shipment_id', $shipment->id)->where('stage_number', 2)->value('entry_mode'));
        $this->assertEquals('NATIVE', ShipmentStageEntry::where('shipment_id', $shipment->id)->where('stage_number', 3)->value('entry_mode'));

        // Rejection path on another pending request
        $jumpReq2 = ProjectJumpRequest::create([
            'shipment_id' => $shipment->id,
            'from_stage' => 'DRAFT_REVIEW',
            'to_stage' => 'BILLING_ISSUED',
            'reason' => 'Permintaan ditolak untuk pengujian',
            'financial_treatment' => 'OPENING_BALANCE',
            'status' => 'PENDING',
            'requested_by_id' => $this->docStaff->id,
        ]);

        $this->actingAs($this->docSpv)
            ->postJson(route('core.import.jump-requests.reject', $jumpReq2->id))
            ->assertOk()
            ->assertJsonPath('jump_request.status', 'REJECTED');

        $this->assertEquals('DRAFT_REVIEW', $shipment->fresh()->status_tahap);
    }

    public function test_batch_import_controller_allows_document_edit_only_user_on_update_apply_and_jump(): void
    {
        $editOnlyRole = Role::create(['code' => 'R-DOC-EDIT-ONLY', 'name' => 'Edit Only']);
        $editPerm = Permission::where('code', 'document.edit')->firstOrFail();
        $viewPerm = Permission::where('code', 'document.view')->firstOrFail();
        $editOnlyRole->permissions()->sync([$editPerm->id, $viewPerm->id]);

        $editOnlyUser = User::factory()->create(['is_active' => true]);
        $editOnlyUser->roles()->sync([$editOnlyRole->id]);

        $client = $this->makeValidClient('EDITONLY');
        $shipment = Shipment::create([
            'project_no' => 'PRJ-EDITONLY-01',
            'client_id' => $client->id,
            'jenis_layanan' => 'IMPORT_BC20',
            'nomor_bl_awb' => 'BL-EDITONLY-01',
            'eta_date' => now()->toDateString(),
            'status_tahap' => 'P01_INTAKE',
        ]);

        $batch = ImportBatch::create([
            'batch_no' => 'BAT-EDITONLY-01',
            'uploaded_by_id' => $this->docStaff->id,
            'client_id' => $client->id,
            'type' => 'IMPORT',
            'status' => 'READY',
        ]);

        $file = ImportFile::create([
            'batch_id' => $batch->id,
            'original_name' => 'inv.pdf',
            'file_path' => 'import_batches/test/editonly.pdf',
            'file_size_kb' => 10,
            'file_hash' => hash('sha256', 'editonly'),
            'mime_type' => 'application/pdf',
            'status' => 'READY',
        ]);

        $doc = ImportDocument::create([
            'file_id' => $file->id,
            'batch_id' => $batch->id,
            'shipment_id' => $shipment->id,
            'document_type' => 'INVOICE',
            'review_status' => 'PENDING',
        ]);

        $field = ImportField::create([
            'document_id' => $doc->id,
            'field_key' => 'nomor_bl_awb',
            'field_label' => 'Nomor B/L',
            'original_value' => 'BL-OLD',
            'confidence_score' => 95,
            'status' => 'DETECTED',
        ]);

        // 1. updateField works with document.edit only (no 403)
        $this->actingAs($editOnlyUser)
            ->postJson(route('core.import.fields.update', $field->id), [
                'corrected_value' => 'BL-EDITONLY-01',
            ])
            ->assertOk()
            ->assertJsonPath('status', 'success');

        // 2. applyToShipment works with document.edit only
        $this->actingAs($editOnlyUser)
            ->post(route('core.import.apply', $doc->id), [
                'shipment_id' => $shipment->id,
            ])
            ->assertRedirect(route('core.document.show', $shipment->id));

        // 3. jumpStage works with document.edit only (DOC_COLLECTING requires no approval)
        $this->actingAs($editOnlyUser)
            ->postJson(route('core.import.jump', $shipment->id), [
                'target_stage' => 'DOC_COLLECTING',
                'reason' => 'Test permission alignment',
                'financial_treatment' => 'OPENING_BALANCE',
            ])
            ->assertOk()
            ->assertJsonPath('status', 'success');
    }

    // =========================================================================
    // R2.5: CrossDocumentValidationService (V01-V10 + ISO 6346 + hs_code)
    // =========================================================================

    protected function makeImportDocumentWithFields(ImportBatch $batch, array $fields, string $docType = 'INVOICE'): ImportDocument
    {
        $file = ImportFile::create([
            'batch_id' => $batch->id,
            'original_name' => $docType . '_' . uniqid() . '.pdf',
            'file_path' => 'import_batches/test/' . uniqid() . '.pdf',
            'file_size_kb' => 10,
            'file_hash' => hash('sha256', uniqid('', true)),
            'mime_type' => 'application/pdf',
            'status' => 'READY',
        ]);

        $doc = ImportDocument::create([
            'file_id' => $file->id,
            'batch_id' => $batch->id,
            'document_type' => $docType,
            'review_status' => 'PENDING',
        ]);

        foreach ($fields as $key => $val) {
            ImportField::create([
                'document_id' => $doc->id,
                'field_key' => $key,
                'field_label' => $key,
                'original_value' => (string) $val,
                'confidence_score' => 95,
                'status' => 'DETECTED',
            ]);
        }

        return $doc;
    }

    public function test_cross_document_validation_v01_to_v10_passes_when_all_valid(): void
    {
        $client = $this->makeValidClient('VPASS');
        $batch = ImportBatch::create([
            'batch_no' => 'BAT-VAL-PASS',
            'uploaded_by_id' => $this->docStaff->id,
            'client_id' => $client->id,
            'type' => 'IMPORT',
            'status' => 'PROCESSING',
        ]);

        $commonFields = [
            'nomor_bl_awb' => 'COSU639102830',
            'gross_weight' => '1500',
            'net_weight' => '1400',
            'total_amount' => '12000',
            'container_number' => 'CSQU3054383',
            'currency' => 'USD',
            'importer_npwp' => '0123456789012345',
            'importer_nib' => '8120001234567',
            'port_of_loading' => 'CNSHA',
            'port_of_discharge' => 'IDTPP',
        ];

        $doc1 = $this->makeImportDocumentWithFields($batch, $commonFields, 'INVOICE');
        $this->makeImportDocumentWithFields($batch, $commonFields, 'BL_AWB');

        ImportItem::create([
            'document_id' => $doc1->id,
            'item_no' => 1,
            'description' => 'NON LARTAS MACHINE PART',
            'hs_code' => '38244000',
            'quantity' => 10,
            'unit' => 'CTN',
            'unit_price' => 1200,
            'total_price' => 12000,
        ]);

        $results = app(CrossDocumentValidationService::class)->validateDocument($doc1);
        $byCode = collect($results)->keyBy('rule_code');

        for ($i = 1; $i <= 10; $i++) {
            $code = 'V' . str_pad((string) $i, 2, '0', STR_PAD_LEFT);
            $this->assertEquals('PASSED', $byCode[$code]['status'], "Rule {$code} should pass: " . ($byCode[$code]['message'] ?? ''));
            $this->assertTrue(
                ImportValidation::where('document_id', $doc1->id)->where('rule_code', $code)->value('is_passed')
            );
        }
    }

    public function test_cross_document_validation_v04_iso_6346_checksum_cases(): void
    {
        $client = $this->makeValidClient('ISO6346');
        $batch = ImportBatch::create([
            'batch_no' => 'BAT-ISO-01',
            'uploaded_by_id' => $this->docStaff->id,
            'client_id' => $client->id,
            'type' => 'IMPORT',
            'status' => 'PROCESSING',
        ]);

        $svc = app(CrossDocumentValidationService::class);

        // 1. Valid standard ISO 6346: CSQU3054383
        $docValid = $this->makeImportDocumentWithFields($batch, ['container_number' => 'CSQU3054383']);
        $res1 = collect($svc->validateDocument($docValid))->keyBy('rule_code');
        $this->assertEquals('PASSED', $res1['V04']['status']);

        // 2. Valid mod-11 == 10 -> 0 edge case: MSKU9070350
        $docEdge = $this->makeImportDocumentWithFields($batch, ['container_number' => 'MSKU9070350']);
        $res2 = collect($svc->validateDocument($docEdge))->keyBy('rule_code');
        $this->assertEquals('PASSED', $res2['V04']['status']);

        // 3. Invalid check digit: MSKU9070329
        $docBadDigit = $this->makeImportDocumentWithFields($batch, ['container_number' => 'MSKU9070329']);
        $res3 = collect($svc->validateDocument($docBadDigit))->keyBy('rule_code');
        $this->assertEquals('FAILED', $res3['V04']['status']);

        // 4. Invalid format: BAD123
        $docBadFormat = $this->makeImportDocumentWithFields($batch, ['container_number' => 'BAD123']);
        $res4 = collect($svc->validateDocument($docBadFormat))->keyBy('rule_code');
        $this->assertEquals('FAILED', $res4['V04']['status']);
    }

    public function test_cross_document_validation_failures_for_v01_v02_v03_v05_v06_v07_v08_v09_v10(): void
    {
        $client = $this->makeValidClient('VFAIL');
        $batch = ImportBatch::create([
            'batch_no' => 'BAT-VAL-FAIL',
            'uploaded_by_id' => $this->docStaff->id,
            'client_id' => $client->id,
            'type' => 'IMPORT',
            'status' => 'PROCESSING',
        ]);

        HsCode::create([
            'code' => '84522900',
            'description' => 'Industrial Sewing Machine (Lartas)',
            'duty_bm' => 5.0,
            'duty_ppn' => 11.0,
            'duty_pph' => 2.5,
            'has_lartas' => true,
            'lartas_desc' => 'Wajib Persetujuan Impor (PI)',
        ]);

        // Sibling document with different BL & different POL/POD
        $this->makeImportDocumentWithFields($batch, [
            'nomor_bl_awb' => 'BL-OTHER-999',
            'port_of_loading' => 'SGSIN',
            'port_of_discharge' => 'IDSUB',
        ], 'BL_AWB');

        $doc = $this->makeImportDocumentWithFields($batch, [
            'nomor_bl_awb' => 'BL-MAIN-111',
            'gross_weight' => '500',
            'net_weight' => '650', // V02 fail (net > gross)
            'total_amount' => '5000', // V03 fail (items sum = 1000)
            'currency' => 'ZZZ', // V06 fail
            'importer_npwp' => '12345', // V07 fail
            'port_of_loading' => 'CNSHA', // V09 fail vs SGSIN
            'port_of_discharge' => 'IDTPP',
        ], 'INVOICE');

        // V05 fail (6-digit HS) + V08 fail (8-digit Lartas HS without permit)
        ImportItem::create([
            'document_id' => $doc->id,
            'item_no' => 1,
            'description' => 'Item Bad HS',
            'hs_code' => '845229',
            'quantity' => 1,
            'unit' => 'UNIT',
            'unit_price' => 500,
            'total_price' => 500,
        ]);
        ImportItem::create([
            'document_id' => $doc->id,
            'item_no' => 2,
            'description' => 'Item Lartas HS',
            'hs_code' => '84522900',
            'quantity' => 1,
            'unit' => 'UNIT',
            'unit_price' => 500,
            'total_price' => 500,
        ]);

        $svc = app(CrossDocumentValidationService::class);
        $res = collect($svc->validateDocument($doc))->keyBy('rule_code');

        $this->assertEquals('FAILED', $res['V01']['status']);
        $this->assertEquals('FAILED', $res['V02']['status']);
        $this->assertEquals('FAILED', $res['V03']['status']);
        $this->assertEquals('FAILED', $res['V05']['status']);
        $this->assertEquals('FAILED', $res['V06']['status']);
        $this->assertEquals('FAILED', $res['V07']['status']);
        $this->assertEquals('FAILED', $res['V08']['status']);
        $this->assertEquals('FAILED', $res['V09']['status']);
        $this->assertEquals('PASSED', $res['V10']['status']);

        // Supplying Lartas permit resolves V08
        ImportField::create([
            'document_id' => $doc->id,
            'field_key' => 'lartas_permit_no',
            'field_label' => 'No Izin Lartas',
            'original_value' => 'PI-KEMENDAG-2026-001',
            'confidence_score' => 95,
            'status' => 'DETECTED',
        ]);
        $resAfterPermit = collect($svc->validateDocument($doc))->keyBy('rule_code');
        $this->assertEquals('PASSED', $resAfterPermit['V08']['status']);

        // V10 fails when client is inactive or missing NIB/NPWP
        $client->update(['is_active' => false]);
        $resInactive = collect($svc->validateDocument($doc->fresh()))->keyBy('rule_code');
        $this->assertEquals('FAILED', $resInactive['V10']['status']);

        $client->update(['is_active' => true, 'nib' => null, 'npwp' => null]);
        $doc->fields()->whereIn('field_key', ['importer_npwp', 'importer_nib'])->delete();
        $resMissingEntity = collect($svc->validateDocument($doc->fresh()))->keyBy('rule_code');
        $this->assertEquals('FAILED', $resMissingEntity['V10']['status']);
    }

    // =========================================================================
    // R2.6: BR-03 Surat Kuasa < 30 Hari Across Quotation & Shipment Entry Points
    // =========================================================================

    public function test_br03_surat_kuasa_boundaries_enforced_across_quotations_and_shipments(): void
    {
        $client29 = Client::create([
            'code' => 'CLI-SK-29',
            'name' => 'PT Kuasa 29 Hari',
            'surat_kuasa_expired_at' => now()->addDays(29)->toDateString(),
            'is_active' => true,
        ]);
        $client30 = Client::create([
            'code' => 'CLI-SK-30',
            'name' => 'PT Kuasa 30 Hari',
            'surat_kuasa_expired_at' => now()->addDays(30)->toDateString(),
            'is_active' => true,
        ]);
        $clientNull = Client::create([
            'code' => 'CLI-SK-NULL',
            'name' => 'PT Kuasa Null',
            'surat_kuasa_expired_at' => null,
            'is_active' => true,
        ]);
        $clientExpired = Client::create([
            'code' => 'CLI-SK-EXP',
            'name' => 'PT Kuasa Expired',
            'surat_kuasa_expired_at' => now()->subDay()->toDateString(),
            'is_active' => true,
        ]);
        $clientInactive = Client::create([
            'code' => 'CLI-SK-INACT',
            'name' => 'PT Kuasa NonAktif',
            'surat_kuasa_expired_at' => now()->addDays(90)->toDateString(),
            'is_active' => false,
        ]);

        // 1. crm.quotations.store rejects 29d, null, expired, inactive; allows 30d
        foreach ([$client29, $clientNull, $clientExpired, $clientInactive] as $badClient) {
            $this->actingAs($this->adminUser)->postJson(route('crm.quotations.store'), [
                'client_id' => $badClient->id,
                'origin_port' => 'CNSHA',
                'destination_port' => 'IDTPP',
                'total_estimate' => 10000000,
            ])->assertStatus(422);
        }

        $this->actingAs($this->adminUser)->post(route('crm.quotations.store'), [
            'client_id' => $client30->id,
            'origin_port' => 'CNSHA',
            'destination_port' => 'IDTPP',
            'total_estimate' => 10000000,
        ])->assertRedirect(route('crm.quotations.index'))
            ->assertSessionHas('success');

        // 2. crm.quotations.convert-to-project rejects client whose SK drops to 29d, allows 30d
        $quoBad = Quotation::create([
            'quotation_no' => 'QUO-BR03-BAD',
            'client_id' => $client29->id,
            'tanggal' => now()->toDateString(),
            'valid_until' => now()->addDays(14)->toDateString(),
            'pelabuhan_asal' => 'CNSHA',
            'pelabuhan_tujuan' => 'IDTPP',
            'rincian_biaya' => [],
            'subtotal_idr' => 10000000,
            'ppn_idr' => 110000,
            'total_idr' => 10110000,
            'status' => 'SENT',
        ]);
        $this->actingAs($this->adminUser)->postJson(route('crm.quotations.convert-to-project', $quoBad->id), [
            'nomor_bl_awb' => 'BL-BR03-BAD-QUO',
            'eta_date' => now()->addDays(5)->toDateString(),
        ])->assertStatus(422);

        $quoGood = Quotation::create([
            'quotation_no' => 'QUO-BR03-OK',
            'client_id' => $client30->id,
            'tanggal' => now()->toDateString(),
            'valid_until' => now()->addDays(14)->toDateString(),
            'pelabuhan_asal' => 'CNSHA',
            'pelabuhan_tujuan' => 'IDTPP',
            'rincian_biaya' => [],
            'subtotal_idr' => 10000000,
            'ppn_idr' => 110000,
            'total_idr' => 10110000,
            'status' => 'SENT',
        ]);
        $this->actingAs($this->adminUser)->post(route('crm.quotations.convert-to-project', $quoGood->id), [
            'nomor_bl_awb' => 'BL-BR03-OK-QUO',
            'eta_date' => now()->addDays(5)->toDateString(),
        ])->assertRedirect();
        $this->assertDatabaseHas('shipments', ['nomor_bl_awb' => 'BL-BR03-OK-QUO']);

        // 3. core.document.store rejects 29d, null, expired, inactive; allows 30d
        foreach ([$client29, $clientNull, $clientExpired, $clientInactive] as $idx => $badClient) {
            $this->actingAs($this->docStaff)->postJson(route('core.document.store'), [
                'client_id' => $badClient->id,
                'type' => 'IMPORT',
                'bl_number' => 'BL-BR03-DOC-BAD-' . $idx,
                'total_cif' => 10000,
            ])->assertStatus(422);
        }

        $this->actingAs($this->docStaff)->post(route('core.document.store'), [
            'client_id' => $client30->id,
            'type' => 'IMPORT',
            'bl_number' => 'BL-BR03-DOC-OK',
            'total_cif' => 10000,
        ])->assertRedirect();
        $this->assertDatabaseHas('shipments', ['nomor_bl_awb' => 'BL-BR03-DOC-OK']);

        // 4. core.document.create-from-source enforces BR-03 across sales_order, quotation, and shipment template
        $soBad = SalesOrder::create([
            'order_number' => 'SO-BR03-BAD',
            'quotation_id' => $quoBad->id,
            'client_id' => $client29->id,
            'order_date' => now()->toDateString(),
            'total_amount_idr' => 10000000,
            'status' => 'CONFIRMED',
        ]);
        $templateBad = Shipment::create([
            'project_no' => 'PRJ-BR03-TPL-BAD',
            'client_id' => $client29->id,
            'jenis_layanan' => 'IMPORT_BC20',
            'nomor_bl_awb' => 'BL-BR03-TPL-BAD',
            'status_tahap' => 'P01_INTAKE',
        ]);

        $this->actingAs($this->docStaff)->postJson(route('core.document.create-from-source'), [
            'source_type' => 'sales_order',
            'source_id' => $soBad->id,
            'bl_number' => 'BL-SRC-BAD-SO',
            'type' => 'IMPORT',
        ])->assertStatus(422);

        $this->actingAs($this->docStaff)->postJson(route('core.document.create-from-source'), [
            'source_type' => 'quotation',
            'source_id' => $quoBad->id,
            'bl_number' => 'BL-SRC-BAD-QUO',
            'type' => 'IMPORT',
        ])->assertStatus(422);

        $this->actingAs($this->docStaff)->postJson(route('core.document.create-from-source'), [
            'source_type' => 'shipment',
            'source_id' => $templateBad->id,
            'bl_number' => 'BL-SRC-BAD-SHP',
            'type' => 'IMPORT',
        ])->assertStatus(422);

        // Allowed when client has 30 days valid Surat Kuasa
        $this->actingAs($this->docStaff)->post(route('core.document.create-from-source'), [
            'source_type' => 'quotation',
            'source_id' => $quoGood->id,
            'bl_number' => 'BL-SRC-OK-QUO',
            'type' => 'IMPORT',
        ])->assertRedirect();
        $this->assertDatabaseHas('shipments', ['nomor_bl_awb' => 'BL-SRC-OK-QUO']);
    }
}

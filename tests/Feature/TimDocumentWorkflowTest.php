<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Shipment;
use App\Models\ShippingVendor;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class TimDocumentWorkflowTest extends TestCase
{
    use RefreshDatabase;

    protected User $docStaff;
    protected User $docSupervisor;
    protected User $unauthorizedUser;
    protected Client $client;
    protected ShippingVendor $vendor;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        Storage::fake('private');
        Http::fake();
        config([
            'ceisa.api.read_only' => false,
            'ceisa.api.mock_mode' => true,
        ]);

        // Create Permissions
        $pView = Permission::firstOrCreate(['code' => 'document.view'], ['name' => 'View Document', 'module' => 'core']);
        $pCreate = Permission::firstOrCreate(['code' => 'document.create'], ['name' => 'Create Document', 'module' => 'core']);
        $pVerify = Permission::firstOrCreate(['code' => 'document.verify'], ['name' => 'Verify Document', 'module' => 'core']);
        $pSubmit = Permission::firstOrCreate(['code' => 'document.submit'], ['name' => 'Submit Document CEISA', 'module' => 'core']);
        $pDoView = Permission::firstOrCreate(['code' => 'do.view'], ['name' => 'View DO', 'module' => 'core']);

        // Roles
        $roleStaff = Role::firstOrCreate(['code' => 'R-DOC-STAFF'], ['name' => 'Staff Dokumen Pabean']);
        $roleStaff->permissions()->syncWithoutDetaching([$pView->id, $pCreate->id]);

        $roleSpv = Role::firstOrCreate(['code' => 'R-DOC-SPV'], ['name' => 'Supervisor Dokumen']);
        $roleSpv->permissions()->syncWithoutDetaching([$pView->id, $pCreate->id, $pVerify->id, $pSubmit->id, $pDoView->id]);

        $roleGuest = Role::firstOrCreate(['code' => 'R-GUEST'], ['name' => 'Guest User']);

        // Users
        $this->docStaff = User::factory()->create(['name' => 'Staff Dokumen']);
        $this->docStaff->roles()->sync([$roleStaff->id]);

        $this->docSupervisor = User::factory()->create(['name' => 'Supervisor Dokumen']);
        $this->docSupervisor->roles()->sync([$roleSpv->id]);

        $this->unauthorizedUser = User::factory()->create(['name' => 'Unauthorized User']);
        $this->unauthorizedUser->roles()->sync([$roleGuest->id]);

        // Client & Vendor
        $this->client = Client::firstOrCreate(
            ['code' => 'CLI-TEST-01'],
            [
                'name' => 'PT INDO TEXTILE MAKMUR',
                'npwp' => '01.234.567.8-012.000',
                'nib' => '9120001234567',
                'email' => 'import@indotextile.co.id',
                'surat_kuasa_expired_at' => now()->addDays(90),
            ]
        );

        $this->vendor = ShippingVendor::firstOrCreate(
            ['code' => 'MAERSK'],
            [
                'name' => 'MAERSK LINE INDONESIA',
                'pic_email' => 'import.support@maersk.com',
                'is_active' => true,
            ]
        );
    }

    public function test_document_staff_can_view_project_index()
    {
        $response = $this->actingAs($this->docStaff)->get(route('core.document.index'));
        $response->assertStatus(200);
        $response->assertSee('Tim Document');
    }

    public function test_unauthorized_user_cannot_view_document_index()
    {
        $response = $this->actingAs($this->unauthorizedUser)->get(route('core.document.index'));
        $response->assertStatus(403);
    }

    public function test_document_staff_can_create_new_project_with_nine_document_slots()
    {
        $postData = [
            'client_id' => $this->client->id,
            'shipping_vendor_id' => $this->vendor->id,
            'type' => 'IMPORT',
            'bl_number' => 'MSKU-829102910',
            'vessel_name' => 'MAERSK HANOI',
            'voyage_number' => '2411E',
            'port_of_loading' => 'CNSHA',
            'port_of_discharge' => 'IDTPP',
            'eta' => now()->addDays(4)->format('Y-m-d'),
            'total_kontainer' => 1,
            'nomor_kontainer' => 'MSKU-1928374 (1x40HC)',
            'total_kemasan' => 150,
            'jenis_kemasan' => 'CTN',
            'total_bruto' => 8500.00,
            'total_netto' => 7800.00,
            'total_cif' => 25000.00,
            'currency' => 'USD',
            'ndbm_kurs' => 16200,
        ];

        $response = $this->actingAs($this->docStaff)->post(route('core.document.store'), $postData);
        $response->assertRedirect();

        $shipment = Shipment::where('nomor_bl_awb', 'MSKU-829102910')->first();
        $this->assertNotNull($shipment);
        $this->assertEquals('IMPORT_BC20', $shipment->jenis_layanan);
        $this->assertEquals(11, $shipment->documents()->count());
    }

    public function test_uploading_packing_list_triggers_hs_code_detection_automatically()
    {
        $shipment = Shipment::create([
            'project_no' => 'SHP-TEST-0001',
            'client_id' => $this->client->id,
            'shipping_vendor_id' => $this->vendor->id,
            'jenis_layanan' => 'IMPORT_BC20',
            'nomor_bl_awb' => 'BL-TEST-PL-01',
            'total_bruto' => 8500,
            'total_netto' => 7800,
            'total_nilai_valuta' => 25000,
            'status_tahap' => 'DOC_COLLECTING',
        ]);

        $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->fromArray([
            ['NO', 'DESCRIPTION', 'QTY', 'NETTO', 'BRUTO', 'FOB'],
            [1, 'LAPTOP KOMPUTER', 10, 45, 50, 5000],
        ]);
        $tmpXlsx = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'pl_final_' . uniqid('', true) . '.xlsx';
        try {
            (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet))->save($tmpXlsx);
            $xlsxBytes = (string) file_get_contents($tmpXlsx);
        } finally {
            @unlink($tmpXlsx);
        }
        $file = UploadedFile::fake()->createWithContent('packing_list_final.xlsx', $xlsxBytes);

        $response = $this->actingAs($this->docStaff)->post(
            route('core.document.upload-document', $shipment->id),
            [
                'document_type' => 'PACKING_LIST',
                'document_file' => $file,
            ]
        );

        $response->assertRedirect();

        $shipment->refresh();
        $this->assertGreaterThan(0, $shipment->items()->count());
        $this->assertEquals('HS_DETECTED', $shipment->status_tahap);
    }

    public function test_document_staff_can_add_and_delete_cargo_item()
    {
        $shipment = Shipment::create([
            'project_no' => 'SHP-TEST-ITEM',
            'client_id' => $this->client->id,
            'jenis_layanan' => 'IMPORT_BC20',
            'nomor_bl_awb' => 'BL-ITEM-01',
        ]);

        // Add item
        $response = $this->actingAs($this->docStaff)->post(
            route('core.document.items.store', $shipment->id),
            [
                'kode_hs' => '8471.30.20',
                'uraian_barang' => 'LAPTOP KOMPUTER PORTABEL',
                'hs_legal_basis' => 'BTKI 2022 Pos 8471',
                'jumlah_kemasan' => 10,
                'jenis_kemasan' => 'BOX',
                'berat_bruto' => 50,
                'berat_netto' => 45,
                'nilai_fob' => 5000,
                'tarif_bm_persen' => 0,
                'tarif_ppn_persen' => 11,
                'tarif_pph_persen' => 2.5,
            ]
        );

        $response->assertRedirect();
        $this->assertEquals(1, $shipment->items()->count());

        $item = $shipment->items()->first();

        // Delete item
        $deleteResp = $this->actingAs($this->docStaff)->delete(
            route('core.document.items.destroy', ['id' => $shipment->id, 'itemId' => $item->id])
        );

        $deleteResp->assertRedirect();
        $this->assertEquals(0, $shipment->items()->count());
        $this->assertEquals(1, $shipment->items()->withTrashed()->count()); // Soft delete verified
    }

    public function test_supervisor_can_verify_all_documents_and_submit_to_ceisa()
    {
        $service = app(\App\Services\Shipment\ShipmentWorkflowService::class);
        $shipment = $service->createProject([
            'client_id' => $this->client->id,
            'shipping_vendor_id' => $this->vendor->id,
            'type' => 'IMPORT',
            'bl_number' => 'BL-VERIFY-001',
            'total_cif' => 25000,
        ], $this->docStaff->id);

        // Upload Packing List to generate items
        $service->detectHsCodeFromPackingList($shipment, "1 | LAPTOP KOMPUTER | 10 | 45 | 50 | 5000");

        // Bulk verify by supervisor
        $verifyResp = $this->actingAs($this->docSupervisor)->post(route('core.document.verify-all', $shipment->id));
        $verifyResp->assertRedirect();

        $shipment->refresh();
        $this->assertTrue($shipment->is_all_mandatory_documents_verified);

        // Submit to CEISA 4.0
        $submitResp = $this->actingAs($this->docSupervisor)->post(route('core.document.submit-ceisa', $shipment->id));
        $submitResp->assertRedirect();

        $shipment->refresh();
        $this->assertEquals('BILLING_ISSUED', $shipment->status_tahap);
        $this->assertNotNull($shipment->ceisaDocument);
        $this->assertNotNull($shipment->ceisaDocument->kode_billing);
    }

    public function test_pdf_pib_and_billing_can_be_printed()
    {
        $service = app(\App\Services\Shipment\ShipmentWorkflowService::class);
        $shipment = $service->createProject([
            'client_id' => $this->client->id,
            'shipping_vendor_id' => $this->vendor->id,
            'type' => 'IMPORT',
            'bl_number' => 'BL-PDF-001',
            'total_cif' => 25000,
        ]);

        $service->detectHsCodeFromPackingList($shipment, "1 | LAPTOP KOMPUTER | 10 | 45 | 50 | 5000");
        $service->verifyAllDocuments($shipment, $this->docSupervisor->id);
        $service->submitCeisaAndAdvanceToDo($shipment);

        // Print PIB
        $pibResp = $this->actingAs($this->docStaff)->get(route('pdf.pib', $shipment->id));
        $pibResp->assertStatus(200);
        $pibResp->assertSee('PEMBERITAHUAN IMPOR BARANG (PIB)');

        // Print Billing
        $billingResp = $this->actingAs($this->docStaff)->get(route('pdf.billing', $shipment->id));
        $billingResp->assertStatus(200);
        $billingResp->assertSee('SURAT SETORAN PABEAN, CUKAI, DAN PAJAK (SSPCP)');
    }

    public function test_document_parsing_endpoint_returns_detected_information()
    {
        $blFile = UploadedFile::fake()->createWithContent(
            'bill_of_lading_WHLU9182341.txt',
            "OCEAN BILL OF LADING\nB/L NO: WHLU9182341\nVESSEL: MV WAN HAI 301 V.012E\nPORT OF LOADING: CNSHA\nPORT OF DISCHARGE: IDTPP\nGROSS WEIGHT: 5000 KG\nNET WEIGHT: 4500 KG\nTOTAL PACKAGES: 10 CTN"
        );
        $invFile = UploadedFile::fake()->createWithContent(
            'commercial_invoice_usd25000.csv',
            "COMMERCIAL INVOICE\nINVOICE NO: INV-2026-01\n1 | HYDRAULIC PUMP | 10 | 4500 | 5000 | 25000\nTOTAL FOB USD 25000"
        );
        $plFile = UploadedFile::fake()->createWithContent(
            'packing_list_cartons.txt',
            "PACKING LIST\n1 | HYDRAULIC PUMP | 10 | 4500 | 5000 | 25000\nGROSS WEIGHT: 5000 KG\nNET WEIGHT: 4500 KG"
        );

        $response = $this->actingAs($this->docStaff)->postJson(route('core.document.parse-documents'), [
            'client_id' => $this->client->id,
            'type' => 'IMPORT',
            'bl_file' => $blFile,
            'invoice_file' => $invFile,
            'packing_list_file' => $plFile,
        ]);

        $response->assertStatus(200);
        $response->assertJsonPath('status', 'success');
        $response->assertJsonStructure([
            'status',
            'data' => [
                'bl_number',
                'vessel_name',
                'total_cif',
                'items',
            ]
        ]);

        $data = $response->json('data');
        $this->assertNotEmpty($data['bl_number']);
        $this->assertNotEmpty($data['items']);
    }

    public function test_project_can_be_created_purely_by_uploading_documents_with_auto_detection()
    {
        $blFile = UploadedFile::fake()->createWithContent(
            'BL_WHLU-882910.txt',
            "OCEAN BILL OF LADING\nB/L NO: WHLU882910\nVESSEL: MV EVER GLORY V.018E\nPORT OF LOADING: CNSHA\nPORT OF DISCHARGE: IDTPP\nGROSS WEIGHT: 5000 KG\nNET WEIGHT: 4500 KG\nTOTAL PACKAGES: 10 CTN"
        );
        $invFile = UploadedFile::fake()->createWithContent(
            'Commercial_Invoice_2026.csv',
            "COMMERCIAL INVOICE\nINVOICE NO: INV-2026-882\n1 | HYDRAULIC BREAKER MACHINE | 10 | 4500 | 5000 | 25000\nTOTAL FOB USD 25000"
        );
        $plFile = UploadedFile::fake()->createWithContent(
            'Packing_List_Cargo.txt',
            "PACKING LIST\n1 | HYDRAULIC BREAKER MACHINE | 10 | 4500 | 5000 | 25000\nGROSS WEIGHT: 5000 KG\nNET WEIGHT: 4500 KG"
        );

        // Note: No manual bl_number or carrier supplied by user, but type (IMPORT/EXPORT) is mandatory.
        $postData = [
            'client_id' => $this->client->id,
            'type' => 'IMPORT',
            'bl_file' => $blFile,
            'invoice_file' => $invFile,
            'packing_list_file' => $plFile,
        ];

        $response = $this->actingAs($this->docStaff)->post(route('core.document.store'), $postData);
        $response->assertRedirect();

        // Shipment must be automatically created with extracted values
        $shipment = Shipment::where('client_id', $this->client->id)->latest()->first();
        $this->assertNotNull($shipment);
        $this->assertNotEmpty($shipment->nomor_bl_awb);
        $this->assertEquals('IMPORT_BC20', $shipment->jenis_layanan);

        // Uploaded files must be mapped to their document slots
        $blDoc = $shipment->documents()->where('jenis_dokumen', 'BL_AWB')->where('status', 'UPLOADED')->first();
        $this->assertNotNull($blDoc);
        $this->assertEquals('UPLOADED', $blDoc->status);
        $this->assertNotNull($blDoc->nama_file);

        $invDoc = $shipment->documents()->where('jenis_dokumen', 'INVOICE')->where('status', 'UPLOADED')->first();
        $this->assertNotNull($invDoc);
        $this->assertEquals('UPLOADED', $invDoc->status);

        $plDoc = $shipment->documents()->where('jenis_dokumen', 'PACKING_LIST')->where('status', 'UPLOADED')->first();
        $this->assertNotNull($plDoc);
        $this->assertEquals('UPLOADED', $plDoc->status);

        // Cargo items with HS codes must be populated automatically
        $this->assertGreaterThanOrEqual(1, $shipment->items()->count());
        $firstItem = $shipment->items()->first();
        $this->assertNotNull($firstItem->kode_hs);
        $this->assertNotNull($firstItem->uraian_barang);
    }

    public function test_shipment_can_be_resynced_from_documents()
    {
        $service = app(\App\Services\Shipment\ShipmentWorkflowService::class);
        $shipment = $service->createProject([
            'client_id' => $this->client->id,
            'shipping_vendor_id' => $this->vendor->id,
            'type' => 'IMPORT',
            'bl_number' => 'BL-OLD-001',
            'total_cif' => 1000,
        ]);

        // Upload new doc
        $doc = $shipment->documents()->where('jenis_dokumen', 'BL_AWB')->first();
        $doc->update([
            'nama_file' => 'BL_WHLU-999888.pdf',
            'status' => 'UPLOADED',
        ]);

        $response = $this->actingAs($this->docStaff)->post(route('core.document.sync-from-docs', $shipment->id));
        $response->assertRedirect(route('core.document.show', $shipment->id));

        $shipment->refresh();
        $this->assertNotNull($shipment->nomor_bl_awb);
    }

    public function test_document_store_allows_zero_defaults_for_kemasan_kontainer_and_kurs()
    {
        $response = $this->actingAs($this->docStaff)->post(route('core.document.store'), [
            'client_id' => $this->client->id,
            'type' => 'IMPORT',
            'bl_number' => 'BL-ZERO-001',
            'total_kontainer' => 0,
            'total_kemasan' => 0,
            'total_bruto' => 0,
            'total_netto' => 0,
            'total_cif' => 0,
            'currency' => 'USD',
            'ndbm_kurs' => 0,
        ]);

        $response->assertSessionHasNoErrors();
        $response->assertRedirect();

        $shipment = Shipment::where('nomor_bl_awb', 'BL-ZERO-001')->first();
        $this->assertNotNull($shipment);
        $this->assertEquals(0, $shipment->total_kemasan);
        $this->assertEquals(0, $shipment->total_kontainer);
        $this->assertGreaterThan(0, (float) $shipment->ndbm_kurs);
    }

    public function test_validation_min_numeric_error_is_translated_to_indonesian()
    {
        app()->setLocale('id');

        $response = $this->actingAs($this->docStaff)->from(route('core.document.index'))->post(route('core.document.store'), [
            'client_id' => $this->client->id,
            'type' => 'IMPORT',
            'bl_number' => 'BL-NEG-001',
            'total_kemasan' => -1,
        ]);

        $response->assertRedirect(route('core.document.index'));
        $response->assertSessionHasErrors('total_kemasan');

        $errors = session('errors')->get('total_kemasan');
        $this->assertStringNotContainsString('validation.min.numeric', $errors[0]);
        $this->assertStringContainsString('minimal', $errors[0]);
    }

    public function test_shipment_item_normalizes_long_jenis_kemasan_to_fit_column()
    {
        $shipment = Shipment::create([
            'project_no' => 'SHP-TEST-KEMASAN',
            'client_id' => $this->client->id,
            'jenis_layanan' => 'IMPORT_BC20',
            'nomor_bl_awb' => 'BL-KEMASAN-01',
        ]);

        $item = $shipment->items()->create([
            'nomor_urut' => 1,
            'uraian_barang' => 'Barang Pos Tarif 95105059',
            'kode_hs' => '84713020',
            'jumlah_kemasan' => 421,
            'jenis_kemasan' => 'PKGS (Wooden Boxes, Pallets, Bags, Rolls)',
            'berat_netto' => 28563,
            'berat_bruto' => 28741.35,
            'nilai_fob' => 584,
        ]);

        $this->assertEquals('PKGS', $item->jenis_kemasan);
        $this->assertLessThanOrEqual(20, mb_strlen($item->jenis_kemasan));

        $itemLong = $shipment->items()->create([
            'nomor_urut' => 2,
            'uraian_barang' => 'Barang Lainnya',
            'kode_hs' => '84713020',
            'jumlah_kemasan' => 10,
            'jenis_kemasan' => 'VERY_LONG_PACKAGE_UNIT_DESCRIPTION_EXCEEDING_LIMIT',
            'berat_netto' => 100,
            'berat_bruto' => 110,
            'nilai_fob' => 200,
        ]);

        $this->assertEquals(20, mb_strlen($itemLong->jenis_kemasan));
    }
}

<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Shipment;
use App\Models\User;
use App\Services\Shipment\DocumentExtractionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class EnterpriseCoreExtractionTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->admin = User::where('email', 'admin@agungtrans.co.id')->firstOrFail();
    }

    public function test_document_extraction_deduplicates_containers_and_items_across_bundle(): void
    {
        $client = Client::create([
            'code' => 'CLI-CORE-01',
            'name' => 'PT Mandiri Ekspor Impor',
            'npwp' => '01.111.222.3-444.000',
            'is_active' => true,
        ]);

        // Invoice & Packing List berisi item & kontainer yang tumpang tindih
        $invText = "COMMERCIAL INVOICE\nINVOICE NO: INV-2026-889\nCONSIGNEE: PT Mandiri Ekspor Impor\n"
            . "B/L NO: MAEU99887766\nCONTAINER: MSKU1234567, MSKU1234567, INVALID12\n"
            . "1 | INDUSTRIAL CENTRIFUGAL PUMP | 8413.70.99 | 10 | 500 | 550 | 12000\n"
            . "TOTAL FOB: USD 12,000.00\n";

        $plText = "PACKING LIST\nB/L NO: MAEU99887766\nCONTAINER: MSKU1234567\n"
            . "1 | INDUSTRIAL CENTRIFUGAL PUMP | 8413.70.99 | 10 | 500 | 550 | 12000\n"
            . "2 | STAINLESS STEEL VALVE | 8481.80.99 | 20 | 200 | 220 | 3000\n";

        $invFile = UploadedFile::fake()->createWithContent('invoice.txt', $invText);
        $plFile = UploadedFile::fake()->createWithContent('packing_list.txt', $plText);

        $service = app(DocumentExtractionService::class);
        $result = $service->extractFromDocuments(
            ['invoice_file' => $invFile, 'packing_list_file' => $plFile],
            $client->id,
            null,
            false,
            'IMPORT'
        );

        // Kontainer ter-deduplikasi & hanya ISO 6346 valid yang diambil
        $this->assertEquals('MSKU1234567', $result['nomor_kontainer']);
        $this->assertContains('MSKU1234567', $result['container_validation']['valid_numbers']);

        // Item duplikat antar Invoice & PL ter-deduplikasi (tidak dihitung 2x)
        $this->assertGreaterThanOrEqual(1, $result['duplicate_items_removed']);
        $this->assertCount(2, $result['items']);
        $this->assertNull($result['duplicate_shipment']);
    }

    public function test_document_extraction_detects_duplicate_bl_in_existing_shipment(): void
    {
        $client = Client::create([
            'code' => 'CLI-CORE-02',
            'name' => 'PT Nusantara Utama',
            'is_active' => true,
        ]);

        Shipment::create([
            'project_no' => 'SHP-2026-DUP-001',
            'client_id' => $client->id,
            'jenis_layanan' => 'IMPORT_BC20',
            'nomor_bl_awb' => 'COSU77665544',
            'status_tahap' => 'P01_INTAKE',
        ]);

        $blFile = UploadedFile::fake()->createWithContent(
            'bl.txt',
            "BILL OF LADING\nB/L NO: COSU77665544\nCONSIGNEE: PT Nusantara Utama\n"
        );

        $response = $this->actingAs($this->admin)->postJson(route('core.document.parse-documents'), [
            'type' => 'IMPORT',
            'client_id' => $client->id,
            'bl_file' => $blFile,
        ]);

        $response->assertStatus(200)
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.duplicate_shipment.shipment_number', 'SHP-2026-DUP-001')
            ->assertJsonPath('data.cross_validation.is_ready', false);
    }
}

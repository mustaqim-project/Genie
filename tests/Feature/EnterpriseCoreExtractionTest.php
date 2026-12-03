<?php

namespace Tests\Feature;

use App\Models\CeisaDocument;
use App\Models\Client;
use App\Models\Shipment;
use App\Models\User;
use App\Services\Shipment\DocumentExtractionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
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

    public function test_bc20_zip_bundle_with_pdfs_populates_accurate_ceisa_pib_data(): void
    {
        Storage::fake('public');
        Storage::fake('private');

        $client = Client::create([
            'code' => 'CLI-BC20-ZIP',
            'name' => 'PT Nusantara Industri Presisi',
            'npwp' => '01.222.333.4-555.000',
            'address' => 'Jl. Raya Industri No. 10, Surabaya',
            'is_active' => true,
        ]);

        $bc20 = CeisaDocument::create([
            'nomor_aju' => '000020-010203-20261203-000001',
            'jenis_dokumen' => '20',
            'status' => 'DRAFT',
            'client_id' => $client->id,
        ]);

        $invPdf = $this->buildSimplePdf([
            'COMMERCIAL INVOICE',
            'INVOICE NO: INV-JP-2026-099',
            'INVOICE DATE: 2026-11-10',
            'EXPORTER: TOKYO PRECISION MACHINERY CO LTD',
            'MINATO-KU TOKYO JAPAN',
            'IMPORTER: PT Nusantara Industri Presisi',
            'VESSEL: EVER DIAMOND V.221N',
            'PORT OF LOADING: JPYOK',
            'PORT OF DISCHARGE: IDSUB',
            'INCOTERM: CIF',
            'CURRENCY: USD',
            'TOTAL FOB: USD 20,000.00',
            'OCEAN FREIGHT: USD 1,450.00',
            'INSURANCE: USD 120.00',
            'TOTAL CIF: USD 21,570.00',
            'SHIPPING MARK NO DETAILS',
        ]);

        $blPdf = $this->buildSimplePdf([
            'BILL OF LADING',
            'B/L NO: EGLV4455667788',
            'DATE OF ISSUE: 2026-11-12',
            'CONTAINER: MSKU7654321 40HC',
            'PORT OF LOADING: JPYOK',
            'PORT OF DISCHARGE: IDSUB',
            'ETA: 2026-11-28',
        ]);

        $plCsv = "NO,DESCRIPTION,HS CODE,QTY,NET WEIGHT,GROSS WEIGHT,TOTAL FOB\n"
            . "1,INDUSTRIAL PRECISION PUMP 84137099,8413.70.99,25,1700,1850.50,20000.00\n"
            . "TOTAL PACKAGES: 25 CT\nGROSS WEIGHT: 1850.50 KG\nNET WEIGHT: 1700.00 KG\n";

        $cooPdf = $this->buildSimplePdf([
            'CERTIFICATE OF ORIGIN FORM E',
            'COO NO: COO-JP-889911',
            'DATE: 2026-11-11',
        ]);

        $zipPath = tempnam(sys_get_temp_dir(), 'bc20_bundle_') . '.zip';
        $zip = new \ZipArchive();
        $this->assertTrue($zip->open($zipPath, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) === true);
        $zip->addFromString('commercial_invoice_099.pdf', $invPdf);
        $zip->addFromString('shipping_bill_of_lading.pdf', $blPdf);
        $zip->addFromString('packing_list_details.csv', $plCsv);
        $zip->addFromString('coo_tokyo.pdf', $cooPdf);
        $zip->close();

        try {
            $zipUpload = new UploadedFile($zipPath, 'import_bundle.zip', 'application/zip', null, true);

            $res = $this->actingAs($this->admin)->postJson(route('bc20.upload-wizard-bundle', $bc20->id), [
                'bundle_files' => [$zipUpload],
                'current_dokumen' => '[]',
            ]);

            $res->assertOk()->assertJsonPath('success', true);

            // Pastikan 4 berkas termasuk CSV dari dalam ZIP berhasil diproses dan terklasifikasi tanpa false positive PI/LS
            $this->assertSame(4, $res->json('detected_count'));
            $dokCodes = collect($res->json('dokumen'))->pluck('kodeDokumen')->all();
            $this->assertContains('380', $dokCodes);
            $this->assertContains('705', $dokCodes);
            $this->assertContains('217', $dokCodes);
            $this->assertContains('861', $dokCodes);
            $this->assertNotContains('810', $dokCodes);
            $this->assertNotContains('814', $dokCodes);

            // Pastikan sync_data PIB langsung terisi akurat tanpa hardcoded fallback CN/15850/PT DANWIN
            $res->assertJsonPath('sync_data.header.kode_kantor', '050100')
                ->assertJsonPath('sync_data.header.pelabuhan_bongkar', 'IDSUB')
                ->assertJsonPath('sync_data.entitas.supplier_negara', 'JP')
                ->assertJsonPath('sync_data.pengangkut.pelabuhan_muat', 'JPYOK')
                ->assertJsonPath('sync_data.pengangkut.pelabuhan_bongkar', 'IDSUB')
                ->assertJsonPath('sync_data.pengangkut.cara_angkut', '1')
                ->assertJsonPath('sync_data.transaksi.kode_valuta', 'USD')
                ->assertJsonPath('sync_data.transaksi.kode_incoterm', 'CIF')
                ->assertJsonPath('sync_data.kemasan.jenis_kemasan', 'CT')
                ->assertJsonPath('sync_data.dokumen_nomor.invoice', 'INV-JP-2026-099')
                ->assertJsonPath('sync_data.dokumen_nomor.bl', 'EGLV4455667788')
                ->assertJsonPath('sync_data.dokumen_nomor.tgl_bl', '2026-11-12');

            $this->assertEquals(20000.0, (float) $res->json('sync_data.transaksi.fob'));
            $this->assertEquals(1450.0, (float) $res->json('sync_data.transaksi.freight'));
            $this->assertEquals(120.0, (float) $res->json('sync_data.transaksi.asuransi'));
            $this->assertEquals(1850.5, (float) $res->json('sync_data.transaksi.bruto'));
            $this->assertEquals(1700.0, (float) $res->json('sync_data.transaksi.netto'));

            $items = $res->json('sync_data.items');
            $this->assertNotEmpty($items);
            $this->assertSame('JP', $items[0]['negara_asal']);
            $this->assertSame('CT', $items[0]['jenis_kemasan']);

            // Pastikan endpoint resync-extraction mengembalikan struktur yang konsisten
            $resync = $this->actingAs($this->admin)->postJson(route('bc20.resync-extraction', $bc20->id));
            $resync->assertOk()
                ->assertJsonPath('success', true)
                ->assertJsonPath('sync_data.header.kode_kantor', '050100')
                ->assertJsonPath('sync_data.entitas.supplier_negara', 'JP')
                ->assertJsonPath('sync_data.dokumen_nomor.invoice', 'INV-JP-2026-099');
        } finally {
            @unlink($zipPath);
        }
    }

    public function test_bc30_zip_and_pdf_bundle_upload_populates_accurate_ceisa_peb_data(): void
    {
        Storage::fake('public');
        Storage::fake('private');

        $client = Client::create([
            'code' => 'CLI-BC30-ZIP',
            'name' => 'PT Kayu Ekspor Nusantara',
            'npwp' => '02.333.444.5-666.000',
            'address' => 'Jl. Pelabuhan Nusantara No. 5, Jakarta Utara',
            'is_active' => true,
        ]);

        $bc30 = CeisaDocument::create([
            'nomor_aju' => '000030-010203-20261203-000002',
            'jenis_dokumen' => '30',
            'status' => 'DRAFT',
            'client_id' => $client->id,
        ]);

        $invPdf = $this->buildSimplePdf([
            'COMMERCIAL INVOICE',
            'INVOICE NO: EXP-2026-778',
            'INVOICE DATE: 2026-11-25',
            'CONSIGNEE: HAMBURG TIMBER HANDEL GMBH',
            'ELBCHAUSSEE 120 HAMBURG GERMANY',
            'VESSEL: MAERSK SINGAPORE V.402E',
            'ETD: 2026-12-05',
            'PORT OF LOADING: IDTPP',
            'PORT OF DISCHARGE: DEHAM',
            'INCOTERM: FOB',
            'TOTAL FOB: USD 45,000.00',
            'CONTAINER: TEMU1234567 40HC',
        ]);

        $plCsv = "NO,DESCRIPTION,HS CODE,QTY,NET WEIGHT,GROSS WEIGHT,TOTAL FOB\n"
            . "1,KILN DRIED MERANTI WOOD,4407.29.99,40,11800,12500,45000.00\n"
            . "TOTAL PACKAGES: 40 PX\nGROSS WEIGHT: 12500.00 KG\nNET WEIGHT: 11800.00 KG\n";

        $vlegalPdf = $this->buildSimplePdf([
            'V-LEGAL FLEGT LICENSE',
            'NOMOR: VL-ID-2026-554',
            'DATE: 2026-11-24',
        ]);

        $zipPath = tempnam(sys_get_temp_dir(), 'bc30_bundle_') . '.zip';
        $zip = new \ZipArchive();
        $this->assertTrue($zip->open($zipPath, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) === true);
        $zip->addFromString('export_invoice.pdf', $invPdf);
        $zip->addFromString('export_packing_list.csv', $plCsv);
        $zip->addFromString('vlegal_flegt.pdf', $vlegalPdf);
        $zip->close();

        try {
            $zipUpload = new UploadedFile($zipPath, 'export_peb_bundle.zip', 'application/zip', null, true);

            $res = $this->actingAs($this->admin)->postJson(route('bc30.upload-wizard-bundle', $bc30->id), [
                'bundle_files' => [$zipUpload],
                'current_dokumen' => '[]',
            ]);

            $res->assertOk()->assertJsonPath('success', true);
            $this->assertSame(3, $res->json('detected_count'));

            $dokCodes = collect($res->json('dokumen'))->pluck('kodeDokumen')->all();
            $this->assertContains('380', $dokCodes);
            $this->assertContains('217', $dokCodes);
            $this->assertContains('854', $dokCodes);

            $res->assertJsonPath('sync_data.header.kode_kantor', '040300')
                ->assertJsonPath('sync_data.header.pelabuhan_muat', 'IDTPP')
                ->assertJsonPath('sync_data.header.pelabuhan_ekspor', 'IDTPP')
                ->assertJsonPath('sync_data.header.pelabuhan_bongkar', 'DEHAM')
                ->assertJsonPath('sync_data.entitas.buyer_negara', 'DE')
                ->assertJsonPath('sync_data.pengangkut.tanggal_ekspor', '2026-12-05')
                ->assertJsonPath('sync_data.transaksi.kode_valuta', 'USD')
                ->assertJsonPath('sync_data.transaksi.kode_incoterm', 'FOB')
                ->assertJsonPath('sync_data.kemasan.jenis_kemasan', 'PX')
                ->assertJsonPath('sync_data.dokumen_nomor.invoice', 'EXP-2026-778');

            $this->assertEquals(45000.0, (float) $res->json('sync_data.transaksi.fob'));
            $this->assertEquals(12500.0, (float) $res->json('sync_data.transaksi.bruto'));
            $this->assertEquals(11800.0, (float) $res->json('sync_data.transaksi.netto'));

            $details = $res->json('sync_data.kemasan.details');
            $this->assertNotEmpty($details);
            $this->assertSame('TEMU1234567', $details[0]['nomor']);
            $this->assertSame('40', $details[0]['ukuran']);
            $this->assertSame('8', $details[0]['tipe']);

            $resync = $this->actingAs($this->admin)->postJson(route('bc30.resync-extraction', $bc30->id));
            $resync->assertOk()
                ->assertJsonPath('success', true)
                ->assertJsonPath('sync_data.header.kode_kantor', '040300')
                ->assertJsonPath('sync_data.entitas.buyer_negara', 'DE');
        } finally {
            @unlink($zipPath);
        }
    }

    /**
     * Buat PDF minimal valid 1-halaman dengan teks Helvetica yang dapat diekstrak Smalot\PdfParser.
     *
     * @param  array<int, string>  $lines
     */
    protected function buildSimplePdf(array $lines): string
    {
        $content = "BT\n/F1 10 Tf\n50 750 Td\n";
        foreach ($lines as $idx => $line) {
            $escaped = str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $line);
            if ($idx > 0) {
                $content .= "0 -14 Td\n";
            }
            $content .= "({$escaped}) Tj\n";
        }
        $content .= "ET\n";

        $objects = [
            "1 0 obj\n<< /Type /Catalog /Pages 2 0 R >>\nendobj\n",
            "2 0 obj\n<< /Type /Pages /Kids [3 0 R] /Count 1 >>\nendobj\n",
            "3 0 obj\n<< /Type /Page /Parent 2 0 R /Resources << /Font << /F1 4 0 R >> >> /MediaBox [0 0 612 792] /Contents 5 0 R >>\nendobj\n",
            "4 0 obj\n<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>\nendobj\n",
            "5 0 obj\n<< /Length " . strlen($content) . " >>\nstream\n{$content}endstream\nendobj\n",
        ];

        $pdf = "%PDF-1.4\n";
        $offsets = [0];
        foreach ($objects as $obj) {
            $offsets[] = strlen($pdf);
            $pdf .= $obj;
        }
        $xrefPos = strlen($pdf);
        $pdf .= "xref\n0 " . (count($objects) + 1) . "\n";
        $pdf .= "0000000000 65535 f \n";
        for ($i = 1; $i <= count($objects); $i++) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$i]);
        }
        $pdf .= "trailer\n<< /Size " . (count($objects) + 1) . " /Root 1 0 R >>\nstartxref\n{$xrefPos}\n%%EOF";

        return $pdf;
    }
}

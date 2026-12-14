<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\ClientInvoice;
use App\Models\ProjectTaxInvoice;
use App\Models\Shipment;
use App\Models\ShippingVendor;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProjectTaxCoretaxReportingTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;
    protected Client $client;
    protected Shipment $shipment;
    protected ClientInvoice $invoice;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        Storage::fake('private');

        $this->admin = User::where('email', 'admin@agungtrans.co.id')->firstOrFail();

        $this->client = Client::create([
            'code' => 'CLI-TAX-01',
            'name' => 'PT Impor Coretax Sejahtera',
            'npwp' => '0123456789012345',
            'nib' => '9120001234567',
            'address' => 'Jakarta Utara',
            'surat_kuasa_expired_at' => now()->addMonths(6)->toDateString(),
            'is_active' => true,
        ]);

        $vendor = ShippingVendor::create([
            'code' => 'SHP-TAX-01',
            'name' => 'Pacific Line Test',
            'vendor_type' => 'SHIPPING_LINE',
            'is_active' => true,
        ]);

        $this->shipment = Shipment::create([
            'project_no' => 'SHP-TAX-2026-01',
            'client_id' => $this->client->id,
            'shipping_vendor_id' => $vendor->id,
            'jenis_layanan' => 'IMPORT_BC20',
            'nomor_bl_awb' => 'BL-TAX-2026-01',
            'status_tahap' => 'INVOICED_P19',
        ]);

        $this->invoice = ClientInvoice::create([
            'invoice_no' => 'INV-TAX-2026-0001',
            'invoice_type' => ClientInvoice::TYPE_JASA,
            'shipment_id' => $this->shipment->id,
            'client_id' => $this->client->id,
            'tanggal' => now()->toDateString(),
            'jatuh_tempo' => now()->addDays(14)->toDateString(),
            'jasa_ppjk_idr' => 10000000,
            'biaya_trucking_idr' => 0,
            'biaya_pelayaran_idr' => 0,
            'talangan_pabean_idr' => 0,
            'subtotal_idr' => 10000000,
            'ppn_jasa_idr' => 110000,
            'ppn_rate_pct' => 1.1,
            'total_tagihan_idr' => 10110000,
            'sisa_tagihan_idr' => 10110000,
            'status' => 'UNPAID',
        ]);
    }

    public function test_finance_tax_and_accounting_pages_show_project_tax_and_coretax_upload(): void
    {
        $this->actingAs($this->admin)
            ->get(route('finance.tax.index'))
            ->assertOk()
            ->assertSee('Pelaporan Faktur Pajak per Project &amp; Upload e-Faktur Coretax', false)
            ->assertSee('Catat Faktur Pajak &amp; Upload Coretax', false);

        $this->actingAs($this->admin)
            ->get(route('accounting.index', ['tab' => 'faktur_pajak']))
            ->assertOk()
            ->assertSee('7. Faktur Pajak Project &amp; Coretax', false)
            ->assertSee('Pelaporan Faktur Pajak per Project &amp; Upload e-Faktur Coretax', false);

        $this->actingAs($this->admin)
            ->get(route('finance.invoices.show', $this->invoice->id))
            ->assertOk()
            ->assertSee('Faktur Pajak &amp; Coretax', false)
            ->assertSee('Catat &amp; Upload e-Faktur Coretax', false);
    }

    public function test_store_project_tax_invoice_auto_parses_coretax_xml_and_supports_download_and_spt_reporting(): void
    {
        $coretaxXml = <<<'XML'
<?xml version="1.0" encoding="utf-8"?>
<TaxInvoice>
    <TrxCode>04</TrxCode>
    <TaxInvoiceNumber>0400260000998877</TaxInvoiceNumber>
    <TaxInvoiceDate>2026-12-10</TaxInvoiceDate>
    <BuyerTin>0998877665544332</BuyerTin>
    <BuyerName>PT IMPOR CORETAX SEJAHTERA</BuyerName>
    <TaxBase>10000000</TaxBase>
    <OtherTaxBase>1000000</OtherTaxBase>
    <VAT>110000</VAT>
    <ReferenceNumber>CTX-202612-001</ReferenceNumber>
</TaxInvoice>
XML;

        $xmlFile = UploadedFile::fake()->createWithContent('efaktur_coretax_0400260000998877.xml', $coretaxXml);

        $this->actingAs($this->admin)
            ->post(route('finance.tax.project-faktur.store'), [
                'shipment_id' => $this->shipment->id,
                'client_invoice_id' => $this->invoice->id,
                'tax_direction' => 'KELUARAN',
                'efaktur_file' => $xmlFile,
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $taxInvoice = ProjectTaxInvoice::where('shipment_id', $this->shipment->id)->firstOrFail();

        $this->assertSame('04', $taxInvoice->faktur_kode_transaksi);
        $this->assertSame('0400260000998877', $taxInvoice->nomor_faktur_pajak);
        $this->assertSame('0998877665544332', $taxInvoice->npwp_lawan_transaksi);
        $this->assertSame('PT IMPOR CORETAX SEJAHTERA', $taxInvoice->nama_lawan_transaksi);
        $this->assertSame(10000000.0, (float) $taxInvoice->dpp_idr);
        $this->assertSame(1000000.0, (float) $taxInvoice->dpp_nilai_lain_idr);
        $this->assertSame(110000.0, (float) $taxInvoice->ppn_idr);
        $this->assertSame('CTX-202612-001', $taxInvoice->coretax_reference);
        $this->assertSame(ProjectTaxInvoice::STATUS_UPLOADED_CORETAX, $taxInvoice->reporting_status);
        $this->assertSame('CORETAX_XML', $taxInvoice->coretax_parsed_meta['source_format'] ?? null);
        Storage::disk('private')->assertExists($taxInvoice->efaktur_file_path);

        // Download arsip e-Faktur Coretax
        $this->actingAs($this->admin)
            ->get(route('finance.tax.project-faktur.download', $taxInvoice->id))
            ->assertOk()
            ->assertDownload('efaktur_coretax_0400260000998877.xml');

        // Tandai telah dilaporkan di SPT Masa PPN (Coretax)
        $this->actingAs($this->admin)
            ->post(route('finance.tax.project-faktur.report', $taxInvoice->id), [
                'reporting_status' => 'REPORTED_SPT',
                'coretax_reference' => 'BPE-SPT-202612-7788',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $taxInvoice->refresh();
        $this->assertSame(ProjectTaxInvoice::STATUS_REPORTED_SPT, $taxInvoice->reporting_status);
        $this->assertSame('BPE-SPT-202612-7788', $taxInvoice->coretax_reference);
        $this->assertNotNull($taxInvoice->reported_at);

        // Terlihat sinkron di Finance Tax, Invoice Show, dan Accounting
        $this->actingAs($this->admin)
            ->get(route('finance.tax.index'))
            ->assertOk()
            ->assertSee('0400260000998877')
            ->assertSee('BPE-SPT-202612-7788')
            ->assertSee('Dilaporkan SPT Masa PPN');

        $this->actingAs($this->admin)
            ->get(route('accounting.index', ['tab' => 'faktur_pajak']))
            ->assertOk()
            ->assertSee('0400260000998877')
            ->assertSee('BPE-SPT-202612-7788')
            ->assertSee('SHP-TAX-2026-01');
    }

    public function test_upload_coretax_pdf_to_existing_draft_project_tax_invoice_works(): void
    {
        $draft = ProjectTaxInvoice::create([
            'shipment_id' => $this->shipment->id,
            'client_invoice_id' => $this->invoice->id,
            'tax_direction' => 'MASUKAN',
            'faktur_kode_transaksi' => '01',
            'tanggal_faktur' => now()->toDateString(),
            'masa_pajak' => now()->format('Y-m'),
            'tahun_pajak' => (int) now()->format('Y'),
            'dpp_idr' => 2500000,
            'ppn_idr' => 275000,
            'reporting_status' => ProjectTaxInvoice::STATUS_DRAFT,
            'recorded_by_user_id' => $this->admin->id,
        ]);

        $pdfFile = UploadedFile::fake()->create('efaktur_masukan_coretax.pdf', 120, 'application/pdf');

        $this->actingAs($this->admin)
            ->post(route('finance.tax.project-faktur.upload', $draft->id), [
                'efaktur_file' => $pdfFile,
                'nomor_faktur_pajak' => '0100260000554433',
                'coretax_reference' => 'CTX-PM-202612-09',
                'reporting_status' => 'APPROVED_DJP',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $draft->refresh();
        $this->assertSame('0100260000554433', $draft->nomor_faktur_pajak);
        $this->assertSame('CTX-PM-202612-09', $draft->coretax_reference);
        $this->assertSame(ProjectTaxInvoice::STATUS_APPROVED_DJP, $draft->reporting_status);
        Storage::disk('private')->assertExists($draft->efaktur_file_path);

        $this->actingAs($this->admin)
            ->get(route('finance.tax.project-faktur.download', $draft->id))
            ->assertOk()
            ->assertDownload('efaktur_masukan_coretax.pdf');
    }

    public function test_invoice_pdf_download_merges_only_selected_project_attachments_into_single_pdf(): void
    {
        $taxPath = UploadedFile::fake()->createWithContent('coretax_keluaran.xml', '<TaxInvoice><TaxInvoiceNumber>0400260000112233</TaxInvoiceNumber></TaxInvoice>')->store('tax/efaktur/test', 'private');
        $taxInvoice = ProjectTaxInvoice::create([
            'shipment_id' => $this->shipment->id,
            'client_invoice_id' => $this->invoice->id,
            'tax_direction' => 'KELUARAN',
            'faktur_kode_transaksi' => '04',
            'nomor_faktur_pajak' => '0400260000112233',
            'tanggal_faktur' => now()->toDateString(),
            'masa_pajak' => now()->format('Y-m'),
            'tahun_pajak' => (int) now()->format('Y'),
            'npwp_lawan_transaksi' => '0123456789012345',
            'nama_lawan_transaksi' => 'PT Impor Coretax Sejahtera',
            'dpp_idr' => 10000000,
            'dpp_nilai_lain_idr' => 1000000,
            'ppn_idr' => 110000,
            'reporting_status' => ProjectTaxInvoice::STATUS_REPORTED_SPT,
            'efaktur_file_path' => $taxPath,
            'efaktur_file_name' => 'coretax_keluaran.xml',
            'coretax_reference' => 'BPE-0400260000112233',
        ]);

        $blPath = UploadedFile::fake()->image('bill_of_lading_pib.png', 400, 200)->store('shipments/test/bl', 'private');
        $blDoc = \App\Models\ShipmentDocument::create([
            'shipment_id' => $this->shipment->id,
            'jenis_dokumen' => 'BL_AWB',
            'nomor_dokumen' => 'BL-TAX-2026-01',
            'nama_file' => 'bill_of_lading_pib.png',
            'file_path' => $blPath,
            'status' => 'VERIFIED',
        ]);

        $doPath = UploadedFile::fake()->image('valid_do_unselected.png', 400, 200)->store('shipments/test/do', 'private');
        $doDoc = \App\Models\DoDocument::create([
            'shipment_id' => $this->shipment->id,
            'title' => 'Dokumen DO Opsional Tidak Dipilih',
            'doc_category' => \App\Models\DoDocument::CATEGORY_VALID_DO,
            'original_filename' => 'valid_do_unselected.png',
            'file_path' => $doPath,
            'mime_type' => 'image/png',
            'file_size_kb' => 10,
        ]);

        // 1. Halaman Detail Invoice menampilkan seluruh pilihan lampiran project dalam modal picker
        $this->actingAs($this->admin)
            ->get(route('finance.invoices.show', $this->invoice->id))
            ->assertOk()
            ->assertSee('Download 1 PDF + Lampiran')
            ->assertSee('tax_invoice:' . $taxInvoice->id, false)
            ->assertSee('system:pib', false)
            ->assertSee('shipment_doc:' . $blDoc->id, false)
            ->assertSee('do_doc:' . $doDoc->id, false)
            ->assertSee('Download 1 PDF Sekarang');

        // 2. Preview hanya dengan pilihan Faktur Pajak Coretax + PDF PIB + Berkas BL (tanpa DO)
        $selectedKeys = [
            'tax_invoice:' . $taxInvoice->id,
            'system:pib',
            'shipment_doc:' . $blDoc->id,
        ];

        $previewUrl = route('pdf.invoice', ['id' => $this->invoice->id, 'attachments' => $selectedKeys]);
        $this->actingAs($this->admin)
            ->get($previewUrl)
            ->assertOk()
            ->assertSee('INV-TAX-2026-0001')
            ->assertSee('Lampiran #1: Faktur Pajak KELUARAN (0400260000112233)')
            ->assertSee('Lampiran #2: PDF PIB BC 2.0 (Sistem)')
            ->assertSee('PEMBERITAHUAN IMPOR BARANG (PIB)')
            ->assertSee('Lampiran #3:')
            ->assertSee('bill_of_lading_pib.png')
            ->assertDontSee('Dokumen DO Opsional Tidak Dipilih');

        // 3. Download 1 PDF gabungan mengembalikan file PDF valid dengan suffix -PLUS-LAMPIRAN
        $downloadUrl = route('pdf.invoice', ['id' => $this->invoice->id, 'download' => 1, 'attachments' => $selectedKeys]);
        $pdfResponse = $this->actingAs($this->admin)
            ->get($downloadUrl)
            ->assertOk();

        $disposition = (string) $pdfResponse->headers->get('content-disposition');
        $this->assertStringContainsString('-PLUS-LAMPIRAN.pdf', $disposition);
        $this->assertStringStartsWith('%PDF-', $pdfResponse->getContent());
    }

    public function test_export_coretax_xml_from_client_invoices_matches_djp_tax_invoice_bulk_schema(): void
    {
        \App\Models\SystemSetting::set('company_npwp', '01.234.567.8-901.000', 'company', 'NPWP Perusahaan Test');

        // Buat invoice multi-komponen + talangan pabean (talangan harus dikecualikan dari XML)
        $multiInvoice = ClientInvoice::create([
            'invoice_no' => 'INV-TAX-2026-0099',
            'invoice_type' => ClientInvoice::TYPE_GABUNGAN,
            'shipment_id' => $this->shipment->id,
            'client_id' => $this->client->id,
            'tanggal' => now()->toDateString(),
            'jatuh_tempo' => now()->addDays(14)->toDateString(),
            'jasa_ppjk_idr' => 6000000,
            'biaya_trucking_idr' => 4000000,
            'biaya_pelayaran_idr' => 0,
            'talangan_pabean_idr' => 25000000,
            'subtotal_idr' => 35000000,
            'ppn_jasa_idr' => 110000,
            'ppn_rate_pct' => 1.1,
            'total_tagihan_idr' => 35110000,
            'sisa_tagihan_idr' => 35110000,
            'status' => 'UNPAID',
        ]);

        // Invoice DRAFT harus diabaikan pada export Coretax XML
        $draftInvoice = ClientInvoice::create([
            'invoice_no' => 'INV-TAX-2026-DRAFT',
            'invoice_type' => ClientInvoice::TYPE_JASA,
            'shipment_id' => $this->shipment->id,
            'client_id' => $this->client->id,
            'tanggal' => now()->toDateString(),
            'jatuh_tempo' => now()->addDays(14)->toDateString(),
            'jasa_ppjk_idr' => 5000000,
            'subtotal_idr' => 5000000,
            'ppn_jasa_idr' => 55000,
            'ppn_rate_pct' => 1.1,
            'total_tagihan_idr' => 5055000,
            'sisa_tagihan_idr' => 5055000,
            'status' => ClientInvoice::STATUS_DRAFT,
        ]);

        // 1. Export bulanan menghasilkan XML TaxInvoiceBulk yang valid dan memuat kedua invoice terbit (bukan draft)
        $response = $this->actingAs($this->admin)
            ->get(route('finance.tax.export-coretax-xml', [
                'year' => (int) now()->year,
                'month' => (int) now()->month,
                'source' => 'invoices',
                'vat_rate' => 12,
                'trx_code' => '04',
            ]))
            ->assertOk();

        $this->assertStringContainsString('application/xml', (string) $response->headers->get('content-type'));
        $xmlContent = $response->getContent();

        $dom = new \DOMDocument();
        $this->assertTrue($dom->loadXML($xmlContent, LIBXML_NONET));
        $this->assertSame('TaxInvoiceBulk', $dom->documentElement->nodeName);

        $xpath = new \DOMXPath($dom);
        // 15-digit NPWP dinormalisasi menjadi 16-digit TIN + 22-digit SellerIDTKU
        $this->assertSame('0012345678901000', $xpath->evaluate('string(/TaxInvoiceBulk/TIN)'));
        $expectedCount = ClientInvoice::whereNotIn('status', [ClientInvoice::STATUS_DRAFT, ClientInvoice::STATUS_VOID, 'CANCELLED'])
            ->where('ppn_jasa_idr', '>', 0)
            ->whereBetween('tanggal', [now()->startOfMonth()->startOfDay(), now()->endOfMonth()->endOfDay()])
            ->count();
        $this->assertGreaterThanOrEqual(2, $expectedCount);
        $this->assertSame($expectedCount, (int) $xpath->evaluate('count(/TaxInvoiceBulk/ListOfTaxInvoice/TaxInvoice)'));
        $this->assertSame(1, (int) $xpath->evaluate('count(/TaxInvoiceBulk/ListOfTaxInvoice/TaxInvoice[RefDesc="INV-TAX-2026-0001"])'));
        $this->assertSame(1, (int) $xpath->evaluate('count(/TaxInvoiceBulk/ListOfTaxInvoice/TaxInvoice[RefDesc="INV-TAX-2026-0099"])'));
        $this->assertStringNotContainsString($draftInvoice->invoice_no, $xmlContent);
        $this->assertStringNotContainsString('25000000', $xmlContent);

        // Cek detail invoice multi-komponen
        $this->assertSame('0012345678901000000000', $xpath->evaluate('string(/TaxInvoiceBulk/ListOfTaxInvoice/TaxInvoice[RefDesc="INV-TAX-2026-0099"]/SellerIDTKU)'));
        $this->assertSame('0123456789012345', $xpath->evaluate('string(/TaxInvoiceBulk/ListOfTaxInvoice/TaxInvoice[RefDesc="INV-TAX-2026-0099"]/BuyerTin)'));
        $this->assertSame('TIN', $xpath->evaluate('string(/TaxInvoiceBulk/ListOfTaxInvoice/TaxInvoice[RefDesc="INV-TAX-2026-0099"]/BuyerDocument)'));
        $this->assertSame('0123456789012345000000', $xpath->evaluate('string(/TaxInvoiceBulk/ListOfTaxInvoice/TaxInvoice[RefDesc="INV-TAX-2026-0099"]/BuyerIDTKU)'));
        $this->assertSame('Jakarta Utara', $xpath->evaluate('string(/TaxInvoiceBulk/ListOfTaxInvoice/TaxInvoice[RefDesc="INV-TAX-2026-0099"]/BuyerAdress)'));
        $this->assertSame(2, (int) $xpath->evaluate('count(/TaxInvoiceBulk/ListOfTaxInvoice/TaxInvoice[RefDesc="INV-TAX-2026-0099"]/ListOfGoodService/GoodService)'));
        $this->assertSame('12', $xpath->evaluate('string(/TaxInvoiceBulk/ListOfTaxInvoice/TaxInvoice[RefDesc="INV-TAX-2026-0099"]/ListOfGoodService/GoodService[1]/VATRate)'));
        $this->assertSame('66000', $xpath->evaluate('string(/TaxInvoiceBulk/ListOfTaxInvoice/TaxInvoice[RefDesc="INV-TAX-2026-0099"]/ListOfGoodService/GoodService[1]/VAT)'));
        $this->assertSame('550000', $xpath->evaluate('string(/TaxInvoiceBulk/ListOfTaxInvoice/TaxInvoice[RefDesc="INV-TAX-2026-0099"]/ListOfGoodService/GoodService[1]/OtherTaxBase)'));

        // 2. Single-invoice export dari halaman detail invoice
        $singleResponse = $this->actingAs($this->admin)
            ->get(route('finance.tax.export-coretax-xml', ['invoice_id' => $multiInvoice->id]))
            ->assertOk();
        $singleDom = new \DOMDocument();
        $this->assertTrue($singleDom->loadXML($singleResponse->getContent(), LIBXML_NONET));
        $singleXpath = new \DOMXPath($singleDom);
        $this->assertSame(1, (int) $singleXpath->evaluate('count(/TaxInvoiceBulk/ListOfTaxInvoice/TaxInvoice)'));

        // 3. Export dari sumber ProjectTaxInvoice (KELUARAN)
        $pti = ProjectTaxInvoice::create([
            'shipment_id' => $this->shipment->id,
            'client_invoice_id' => $multiInvoice->id,
            'tax_direction' => ProjectTaxInvoice::DIRECTION_KELUARAN,
            'faktur_kode_transaksi' => '04',
            'tanggal_faktur' => now()->toDateString(),
            'masa_pajak' => now()->format('Y-m'),
            'tahun_pajak' => (int) now()->year,
            'npwp_lawan_transaksi' => '0123456789012345',
            'nama_lawan_transaksi' => 'PT Impor Coretax Sejahtera',
            'dpp_idr' => 10000000,
            'dpp_nilai_lain_idr' => 1000000,
            'ppn_idr' => 110000,
            'reporting_status' => ProjectTaxInvoice::STATUS_READY_UPLOAD,
        ]);

        $ptiResponse = $this->actingAs($this->admin)
            ->get(route('finance.tax.export-coretax-xml', [
                'source' => 'project_faktur',
                'year' => (int) now()->year,
                'month' => (int) now()->month,
            ]))
            ->assertOk();
        $ptiDom = new \DOMDocument();
        $this->assertTrue($ptiDom->loadXML($ptiResponse->getContent(), LIBXML_NONET));
        $ptiXpath = new \DOMXPath($ptiDom);
        $this->assertSame(1, (int) $ptiXpath->evaluate('count(/TaxInvoiceBulk/ListOfTaxInvoice/TaxInvoice)'));
        $this->assertSame('110000', $ptiXpath->evaluate('string(/TaxInvoiceBulk/ListOfTaxInvoice/TaxInvoice[1]/ListOfGoodService/GoodService[1]/VAT)'));
        $this->assertSame('916666.67', $ptiXpath->evaluate('string(/TaxInvoiceBulk/ListOfTaxInvoice/TaxInvoice[1]/ListOfGoodService/GoodService[1]/OtherTaxBase)'));

        // 4. Verifikasi UI menampilkan tombol Export XML Coretax
        $this->actingAs($this->admin)
            ->get(route('finance.tax.index'))
            ->assertOk()
            ->assertSee('Export XML Coretax');

        $this->actingAs($this->admin)
            ->get(route('finance.invoices.show', $multiInvoice->id))
            ->assertOk()
            ->assertSee('XML Coretax');
    }
}

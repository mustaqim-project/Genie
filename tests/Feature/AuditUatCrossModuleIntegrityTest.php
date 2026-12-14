<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\CashBankAccount;
use App\Models\Client;
use App\Models\ClientInvoice;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\Shipment;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\Finance\CoretaxEfakturParserService;
use App\Services\Finance\CoretaxXmlExportService;
use App\Services\Hrm\TaxTerCalculatorService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * End-to-End UAT & Cross-Module Data Integrity verification suite
 * covering Shipment <-> Invoice <-> Coretax XML <-> GL Accounting,
 * XXE resistance, HRM PPh 21 TER math, quickLogin env guard, and Portal isolation.
 */
class AuditUatCrossModuleIntegrityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        Storage::fake('private');
    }

    public function test_uat_cross_module_invoice_draft_publish_coretax_xml_and_gl_reconciliation(): void
    {
        $fin = User::where('email', 'finance@agungtrans.co.id')->firstOrFail();
        $this->actingAs($fin);

        SystemSetting::set('company_npwp', '0123456789012345', 'ceisa');
        SystemSetting::loadIntoConfig();

        $client = Client::create([
            'code' => 'CL-UAT-E2E',
            'name' => 'PT Nusantara & Logistik "Test"',
            'npwp' => '0987654321098765',
            'address' => 'Jl. Yos Sudarso No. 10, Jakarta Utara',
            'surat_kuasa_expired_at' => now()->addMonths(6)->toDateString(),
            'is_active' => true,
        ]);

        $shipment = Shipment::create([
            'project_no' => 'SHP-UAT-2026-01',
            'client_id' => $client->id,
            'jenis_layanan' => 'IMPORT_BC20',
            'nomor_bl_awb' => 'BL-UAT-001',
            'doc_review_status' => 'APPROVED',
            'status_tahap' => 'DELIVERED_POD',
            'created_by_user_id' => $fin->id,
        ]);

        // 1. Save as DRAFT (Jasa PPJK 10M + Trucking 2M + Pelayaran 3M = 15M DPP Jasa; Talangan 5M non-PPN)
        $this->post(route('finance.invoices.store'), [
            'save_mode' => 'draft',
            'shipment_id' => $shipment->id,
            'client_id' => $client->id,
            'invoice_type' => 'GABUNGAN',
            'tanggal' => now()->toDateString(),
            'jatuh_tempo' => now()->addDays(14)->toDateString(),
            'pph_type' => 'PPH_23',
            'items' => [
                ['description' => 'Jasa Kepabeanan PPJK', 'line_kind' => 'JASA', 'cost_bucket' => 'JASA_PPJK', 'qty' => 1, 'unit' => 'Doc', 'unit_price_idr' => 10000000],
                ['description' => 'Jasa Trucking Kontainer', 'line_kind' => 'JASA', 'cost_bucket' => 'TRUCKING', 'qty' => 1, 'unit' => 'Trip', 'unit_price_idr' => 2000000],
                ['description' => 'Biaya DO Pelayaran', 'line_kind' => 'JASA', 'cost_bucket' => 'PELAYARAN', 'qty' => 1, 'unit' => 'BL', 'unit_price_idr' => 3000000],
                ['description' => 'Talangan Bea Masuk & PPN Impor', 'line_kind' => 'REMBES', 'cost_bucket' => 'REMBES', 'qty' => 1, 'unit' => 'Set', 'unit_price_idr' => 5000000],
            ],
        ])->assertRedirect();

        $invoice = ClientInvoice::where('shipment_id', $shipment->id)->firstOrFail();
        $this->assertSame(ClientInvoice::STATUS_DRAFT, $invoice->status);
        $this->assertEqualsWithDelta(15000000.0, (float) ($invoice->jasa_ppjk_idr + $invoice->biaya_trucking_idr + $invoice->biaya_pelayaran_idr), 0.01);
        $this->assertEqualsWithDelta(5000000.0, (float) $invoice->talangan_pabean_idr, 0.01);
        $this->assertEqualsWithDelta(165000.0, (float) $invoice->ppn_jasa_idr, 0.01); // 1.1% of 15,000,000
        $this->assertEqualsWithDelta(300000.0, (float) $invoice->pph_amount_idr, 0.01); // 2% of 15,000,000
        $this->assertEqualsWithDelta(20165000.0, (float) $invoice->total_tagihan_idr, 0.01);

        // DRAFT produces zero GL entries and is excluded from CoretaxXmlExportService
        $this->assertSame(0, JournalEntry::where('source_id', $invoice->id)->count());
        /** @var CoretaxXmlExportService $exporter */
        $exporter = app(CoretaxXmlExportService::class);
        $draftXmlResult = $exporter->buildFromClientInvoices([$invoice->fresh(['client', 'shipment'])]);
        $this->assertSame(0, $draftXmlResult['invoice_count']);

        // 2. Edit DRAFT -> Publish to UNPAID
        $this->post(route('finance.invoices.publish', $invoice->id))->assertRedirect();
        $invoice->refresh();
        $this->assertSame('UNPAID', $invoice->status);

        // 3. Coretax XML Verification
        $xmlRes = $exporter->buildFromClientInvoices([$invoice->fresh(['client', 'shipment'])]);
        $this->assertSame(1, $xmlRes['invoice_count']);
        $dom = new \DOMDocument();
        $this->assertTrue($dom->loadXML($xmlRes['xml'], LIBXML_NONET));
        $this->assertSame('TaxInvoiceBulk', $dom->documentElement->nodeName);
        $this->assertStringContainsString('<TIN>0123456789012345</TIN>', $xmlRes['xml']);
        $this->assertStringContainsString('<SellerIDTKU>0123456789012345000000</SellerIDTKU>', $xmlRes['xml']);
        $this->assertStringContainsString('<BuyerIDTKU>0987654321098765000000</BuyerIDTKU>', $xmlRes['xml']);
        $this->assertStringContainsString('<BuyerAdress>', $xmlRes['xml']);
        $this->assertStringContainsString('PT Nusantara &amp; Logistik "Test"', $xmlRes['xml']);
        $this->assertStringNotContainsString('Talangan Bea Masuk', $xmlRes['xml']);
        $this->assertEqualsWithDelta(15000000.0, $xmlRes['total_dpp'], 0.01);
        $this->assertEqualsWithDelta(165000.0, $xmlRes['total_vat'], 0.01);

        // 4. GL Entry Balance Check on Invoice Issuance
        $issuedEntry = JournalEntry::with('lines')
            ->where('source_type', 'INVOICE')
            ->where('source_id', $invoice->id)
            ->firstOrFail();
        $this->assertTrue($issuedEntry->is_balanced);
        $this->assertEqualsWithDelta(20165000.0, $issuedEntry->total_debit, 0.01);
        $this->assertEqualsWithDelta(20165000.0, $issuedEntry->total_credit, 0.01);

        // 5. Partial Payment then Full Payment
        $account = CashBankAccount::firstOrFail();
        $this->post(route('finance.invoices.partial-pay', $invoice->id), [
            'payment_date' => now()->toDateString(),
            'amount' => 10000000,
            'account_id' => $account->id,
            'notes' => 'Termin 1 UAT',
        ])->assertRedirect();

        $invoice->refresh();
        $this->assertSame('PARTIALLY_PAID', $invoice->status);
        $this->assertEqualsWithDelta(10165000.0, (float) $invoice->sisa_tagihan_idr, 0.01);

        $this->post(route('finance.invoices.partial-pay', $invoice->id), [
            'payment_date' => now()->toDateString(),
            'amount' => 10165000,
            'account_id' => $account->id,
            'notes' => 'Pelunasan UAT',
        ])->assertRedirect();

        $invoice->refresh();
        $this->assertSame('PAID', $invoice->status);
        $this->assertEqualsWithDelta(0.0, (float) $invoice->sisa_tagihan_idr, 0.01);

        // Global Trial Balance Invariant across all journal lines
        $totalDebit = (float) JournalLine::sum('debit');
        $totalCredit = (float) JournalLine::sum('credit');
        $this->assertEqualsWithDelta($totalDebit, $totalCredit, 0.05);
    }

    public function test_uat_coretax_efaktur_xml_parser_blocks_external_entity_fetch(): void
    {
        /** @var CoretaxEfakturParserService $parser */
        $parser = app(CoretaxEfakturParserService::class);
        $xxePayload = <<<'XML'
<?xml version="1.0" encoding="utf-8"?>
<!DOCTYPE foo [
  <!ENTITY secret SYSTEM "file:///etc/passwd">
]>
<TaxInvoice>
    <TaxInvoiceNumber>0400260000123456</TaxInvoiceNumber>
    <BuyerName>&secret;</BuyerName>
    <VAT>110000</VAT>
</TaxInvoice>
XML;

        $parsed = $parser->parseXml($xxePayload);
        $this->assertSame('0400260000123456', $parsed['nomor_faktur_pajak'] ?? null);
        $this->assertStringNotContainsString('root:', json_encode($parsed));

        $validXml = <<<'XML'
<?xml version="1.0" encoding="utf-8"?>
<TaxInvoice>
    <TaxInvoiceNumber>0400260000123456</TaxInvoiceNumber>
    <BuyerName>PT Aman Sejahtera</BuyerName>
    <VAT>110000</VAT>
</TaxInvoice>
XML;
        $validParsed = $parser->parseXml($validXml);
        $this->assertSame('0400260000123456', $validParsed['nomor_faktur_pajak'] ?? null);
    }

    public function test_uat_hrm_ter_payroll_calculation_and_security_controls_baseline(): void
    {
        // PPh 21 TER Category A (TK/0) & B (K/1)
        $tk0 = TaxTerCalculatorService::calculatePph21(10000000, 0, 'TK/0', true);
        $this->assertSame('A', $tk0['category']);
        $this->assertEqualsWithDelta(200000.0, $tk0['pph21'], 1.0); // 2% at 10,000,000 bracket

        $k1 = TaxTerCalculatorService::calculatePph21(10000000, 0, 'K/1', true);
        $this->assertSame('B', $k1['category']);
        $this->assertEqualsWithDelta(150000.0, $k1['pph21'], 1.0); // 1.5% at 10,000,000 bracket

        // Quick-login strictly blocked in production
        $originalEnv = $this->app['env'];
        try {
            $this->app['env'] = 'production';
            $this->get(route('quick-login', 'R-ADM'))->assertStatus(403);
        } finally {
            $this->app['env'] = $originalEnv;
        }

        // Cross-shipment Client Portal isolation (Shipment A token cannot access Shipment B invoice)
        $client = Client::create([
            'code' => 'CL-ISO-01',
            'name' => 'PT Isolasi Portal',
            'is_active' => true,
        ]);
        $shipA = Shipment::create([
            'project_no' => 'SHP-ISO-A',
            'client_id' => $client->id,
            'jenis_layanan' => 'IMPORT_BC20',
            'nomor_bl_awb' => 'BL-ISO-A',
            'status_tahap' => 'DOC_COLLECTING',
        ]);
        $shipB = Shipment::create([
            'project_no' => 'SHP-ISO-B',
            'client_id' => $client->id,
            'jenis_layanan' => 'IMPORT_BC20',
            'nomor_bl_awb' => 'BL-ISO-B',
            'status_tahap' => 'DOC_COLLECTING',
        ]);
        $invB = ClientInvoice::create([
            'invoice_no' => 'INV-ISO-B',
            'client_id' => $client->id,
            'shipment_id' => $shipB->id,
            'tanggal' => now()->toDateString(),
            'jatuh_tempo' => now()->addDays(7)->toDateString(),
            'subtotal_idr' => 1000000,
            'ppn_jasa_idr' => 11000,
            'total_tagihan_idr' => 1011000,
            'sisa_tagihan_idr' => 1011000,
            'status' => 'UNPAID',
        ]);

        $tokenA = $shipA->generatePortalToken(7);
        $this->get(route('portal.invoice-pdf', ['token' => $tokenA, 'invoiceId' => $invB->id]))
            ->assertStatus(404);
    }
}

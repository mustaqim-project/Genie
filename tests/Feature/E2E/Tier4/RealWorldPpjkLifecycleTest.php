<?php

namespace Tests\Feature\E2E\Tier4;

use App\Jobs\Import\ExtractBatchZipJob;
use App\Mail\VendorDoRequestMail;
use App\Models\AccountingPeriod;
use App\Models\Approval;
use App\Models\AttendanceLog;
use App\Models\AuditLog;
use App\Models\BiometricConsent;
use App\Models\CashAdvance;
use App\Models\CashBankAccount;
use App\Models\CashBankTransaction;
use App\Models\CeisaApiLog;
use App\Models\CeisaDocument;
use App\Models\ChartOfAccount;
use App\Models\Client;
use App\Models\ClientDeposit;
use App\Models\ClientDepositUsage;
use App\Models\ClientHsCode;
use App\Models\ClientInvoice;
use App\Models\ClientInvoiceLine;
use App\Models\CrmConversation;
use App\Models\CrmMessage;
use App\Models\Employee;
use App\Models\ImportBatch;
use App\Models\ImportDocument;
use App\Models\ImportField;
use App\Models\ImportItem;
use App\Models\ImportValidation;
use App\Models\InspectionPhoto;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\LeaveBalance;
use App\Models\LeaveRequest;
use App\Models\McpCredential;
use App\Models\PayrollRun;
use App\Models\Payslip;
use App\Models\ProjectJumpRequest;
use App\Models\Quotation;
use App\Models\SalesOrder;
use App\Models\SalesVisit;
use App\Models\Shipment;
use App\Models\ShipmentDocument;
use App\Models\ShipmentEvent;
use App\Models\ShipmentItem;
use App\Models\ShipmentOperationCost;
use App\Models\ShipmentPic;
use App\Models\ShipmentStageEntry;
use App\Models\StagePrerequisite;
use App\Models\Todo;
use App\Models\VendorBill;
use App\Models\WorkLocation;
use App\Services\Accounting\AccountingService;
use App\Services\Hrm\TaxTerCalculatorService;
use Carbon\Carbon;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Smalot\PdfParser\Parser;
use Tests\Feature\E2E\E2ETestCase;

/**
 * Tier 4 — Real-World Application Scenarios (T4-01 .. T4-08).
 *
 * Full multi-role, multi-module business journeys simulating daily PPJK &
 * Freight Forwarding operations of PT Agung Trans Solusindo per spec_matrix.md §4.
 */
class RealWorldPpjkLifecycleTest extends E2ETestCase
{
    private function resolveCustomsBillingPayUrl(Shipment $shipment): string
    {
        foreach ([
            'finance.customs-billing.pay',
            'finance.billing.pay',
            'core.document.pay-billing',
            'finance.shipments.pay-billing',
        ] as $routeName) {
            if (Route::has($routeName)) {
                return route($routeName, $shipment->id, false);
            }
        }

        return "/finance/customs-billing/{$shipment->id}/pay";
    }

    private function assertJournalBalanced(JournalEntry $entry): void
    {
        $lines = JournalLine::where('entry_id', $entry->id)->get();
        $this->assertNotEmpty($lines, "JournalEntry {$entry->id} must contain journal_lines.");

        $debit = round((float) $lines->sum('debit'), 2);
        $credit = round((float) $lines->sum('credit'), 2);

        $this->assertGreaterThan(0.0, $debit, "JournalEntry {$entry->id} total debit must be > 0.");
        $this->assertEqualsWithDelta($debit, $credit, 0.05, "JournalEntry {$entry->id} must balance DR == CR.");
    }

    private function assertAllJournalsBalanced(): void
    {
        $entries = JournalEntry::all();
        $this->assertNotEmpty($entries, 'Expected at least one JournalEntry in GL.');
        foreach ($entries as $entry) {
            $this->assertJournalBalanced($entry);
        }
    }

    private function parsePdfText(string $rawPdf): string
    {
        $this->assertStringStartsWith('%PDF', $rawPdf);
        $parser = new Parser();

        return $parser->parseContent($rawPdf)->getText();
    }

    private function snapshotBackupFiles(string $dir): array
    {
        if (!is_dir($dir)) {
            return [];
        }

        $files = [];
        $it = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS)
        );
        foreach ($it as $file) {
            if ($file->isFile()) {
                $files[] = $file->getPathname();
            }
        }
        sort($files);

        return $files;
    }

    private function callMcpTool(string $token, string $toolName, array $arguments = [], string $requestId = 't4-mcp'): TestResponse
    {
        return $this->postJson('/api/mcp/execute', [
            'jsonrpc' => '2.0',
            'id' => $requestId,
            'method' => 'tools/call',
            'params' => [
                'name' => $toolName,
                'arguments' => $arguments,
            ],
        ], [
            'Authorization' => 'Bearer ' . $token,
        ]);
    }

    /**
     * @testdox T4-01: Complete Import BC 2.0 (PIB) End-to-End Lifecycle (CRM -> CEISA -> Escrow -> DO -> Gate-Out -> P19 -> GL -> P&L)
     */
    public function test_t4_01_complete_import_bc20_pib_end_to_end_lifecycle(): void
    {
        $this->seedRolesAndPermissions(true);
        $this->seedAccountingDefaults();
        $this->fakeMailAndNotifications();
        $this->fakeCeisa([
            'config' => ['mock_mode' => false, 'read_only' => false],
            'apis-gw.beacukai.go.id/v2/openapi/document*' => Http::response([
                'status' => 'OK',
                'message' => 'Dokumen PIB BC 2.0 diterima CEISA 4.0',
                'kodeBilling' => '820261128000401',
                'totalBilling' => 25000000.00,
                'nomorDaftar' => '040101',
            ], 200),
            'apis-gw.beacukai.go.id/v2/openapi/status/*' => Http::response([
                'status' => 'Success',
                'dataStatus' => [
                    [
                        'kodeProses' => 'BILLING',
                        'keterangan' => 'Kode Billing MPN G3 Terbit',
                        'nomorDaftar' => '040101',
                        'tanggalDaftar' => now()->toDateString(),
                    ],
                ],
                'billing' => [
                    'kodeBilling' => '820261128000401',
                    'totalBilling' => 25000000.00,
                    'totalNominal' => 25000000.00,
                ],
            ], 200),
        ]);

        // Pre-create key role actors so ShipmentWorkflowService::autoAssignPics() binds visible PICs
        $amUser = $this->createUserWithRole('R-AM', ['name' => 'AM Import T4-01']);
        $docUser = $this->createUserWithRole('R-DOC', ['name' => 'Doc Import T4-01']);
        $spvUser = $this->createUserWithRole('R-DOC-SPV', ['name' => 'SPV Import T4-01']);
        $finUser = $this->createUserWithRole('R-FIN', ['name' => 'Finance Import T4-01']);
        $ownUser = $this->createUserWithRole('R-OWN', ['name' => 'Owner Import T4-01']);
        $doUser = $this->createUserWithRole('R-DO', ['name' => 'DO Import T4-01']);
        $trfUser = $this->createUserWithRole('R-TRF', ['name' => 'Traffic Import T4-01']);

        $vendor = $this->createVendor([
            'name' => 'PT MAERSK PRIOK LINE',
            'pic_email' => 'do.release@maersk-t401.test',
        ]);
        $this->seedHsCodeWithRegulation('8452.29.00', [
            'description' => 'Industrial Sewing Machine DDL-8700',
            'duty_bm' => 5.00,
            'duty_ppn' => 11.00,
            'duty_pph' => 2.50,
            'satuan' => 'UNIT',
        ]);

        // ---------------------------------------------------------------------
        // Step 1: R-AM creates active Client + 180d Surat Kuasa + private legal PDFs + GPS Visit + Quotation (1.1% PPN) + Project
        // ---------------------------------------------------------------------
        $this->actingAs($amUser);
        $kuasaExpiry = now()->addDays(180)->toDateString();

        $clientRes = $this->post('/crm/clients', [
            'name' => 'PT SINAR JAYA TEKSTIL T401',
            'npwp' => '0123456789012345',
            'nib' => '912000123456789',
            'pic_name' => 'Bapak Hendra',
            'phone' => '021-5550401',
            'email' => 'import@sinarjaya-t401.test',
            'address' => 'Kawasan Industri Pulogadung Kav. 12, Jakarta',
            'surat_kuasa_expired_at' => $kuasaExpiry,
        ]);
        $clientRes->assertStatus(302);
        $client = Client::where('name', 'PT SINAR JAYA TEKSTIL T401')->firstOrFail();

        foreach (['NIB', 'NPWP', 'SURAT_KUASA'] as $legalType) {
            $legalPdf = $this->makeFakePdfUpload(strtolower($legalType) . '_t401.pdf', "LEGAL {$legalType} PT SINAR JAYA");
            $this->post("/crm/clients/{$client->id}/upload-legal", [
                'doc_type' => $legalType,
                'file' => $legalPdf,
            ])->assertStatus(302);
        }

        $legalPrivateFiles = Storage::disk('private')->allFiles("clients/{$client->id}");
        $this->assertCount(3, $legalPrivateFiles, 'All 3 client legal PDFs must be stored on private disk.');
        $this->assertEmpty(Storage::disk('public')->allFiles("clients/{$client->id}"));
        $this->assertTrue(
            AuditLog::whereIn('object_type', [Client::class, 'Client'])
                ->where('object_id', $client->id)
                ->exists(),
            'Client creation and legal PDF uploads must write audit_logs records.'
        );

        // Log GPS Sales Visit (<= 200m) and check out
        $this->post('/crm/sales-visits/check-in', [
            'client_id' => $client->id,
            'latitude' => -6.1944,
            'longitude' => 106.9044,
            'notes' => 'Kunjungan onboarding impor PIB BC 2.0',
        ])->assertStatus(302);

        $visit = SalesVisit::where('client_id', $client->id)->where('sales_user_id', $amUser->id)->firstOrFail();
        $this->assertFalse((bool) $visit->is_out_of_radius);

        $this->post("/crm/sales-visits/{$visit->id}/check-out", [
            'result_status' => 'DEAL_CLOSE',
            'notes' => 'Klien sepakat menggunakan jasa PPJK PT Agung Trans Solusindo.',
        ])->assertStatus(302);
        $this->assertNotNull($visit->fresh()->check_out_time);

        // Create Quotation: Rp 6,000,000 forwarding fee, 5% discount -> Rp 5,700,000 subtotal, 1.1% PPN = Rp 62,700
        $this->post('/crm/quotations/store', [
            'client_id' => $client->id,
            'origin_port' => 'CNSHA',
            'destination_port' => 'IDTPP',
            'lines' => [
                [
                    'description' => 'Jasa Pengurusan Kepabeanan & Forwarding PIB BC 2.0',
                    'quantity' => 1,
                    'unit' => 'SHIPMENT',
                    'unit_price_idr' => 6000000,
                    'discount_percent' => 5,
                ],
            ],
        ])->assertStatus(302);

        $quotation = Quotation::where('client_id', $client->id)->latest('created_at')->firstOrFail();
        $this->assertSame('NOT_REQUIRED', $quotation->discount_approval_status);
        $this->assertEqualsWithDelta(5700000.0, (float) $quotation->subtotal_idr, 0.01);
        $this->assertEqualsWithDelta(62700.0, (float) $quotation->ppn_idr, 0.01, 'Quotation PPN must follow PMK 71/2022 (1.1%).');
        $this->assertEqualsWithDelta(5762700.0, (float) $quotation->total_idr, 0.01);

        $this->post("/crm/quotations/{$quotation->id}/status", ['status' => 'ACCEPTED'])->assertStatus(302);

        // Convert to Shipment Project (IMPORT_BC20, Pos 0)
        $containerNo = $this->validContainerNumber('MSKU', '907032');
        $this->post("/crm/quotations/{$quotation->id}/convert-to-project", [
            'nomor_bl_awb' => 'BL-T401-PRIOK-01',
            'eta_date' => now()->addDays(2)->toDateString(),
            'jenis_layanan' => 'IMPORT_BC20',
        ])->assertStatus(302);

        $shipment = Shipment::where('nomor_bl_awb', 'BL-T401-PRIOK-01')->firstOrFail();
        $this->assertSame('DOC_COLLECTING', $shipment->status_tahap);
        $shipment->update([
            'shipping_vendor_id' => $vendor->id,
            'nama_kapal' => 'MV MAERSK T401',
            'voyage_no' => 'V.401E',
            'nomor_kontainer' => $containerNo,
            'total_nilai_valuta' => 25000.00,
            'ndbm_kurs' => 15850.00,
            'total_bruto' => 8500.00,
            'total_netto' => 7800.00,
        ]);
        $this->assignShipmentPic($shipment, $finUser, 'bill');
        $this->assignShipmentPic($shipment, $finUser, 'inv');

        // ---------------------------------------------------------------------
        // Step 2: R-DOC uploads Invoice, PL, BL (private), verifies all, detects HS, drafts BC 2.0 PIB
        // ---------------------------------------------------------------------
        $this->actingAs($docUser);

        $this->post("/core/document/{$shipment->id}/upload-document", [
            'document_type' => 'INVOICE',
            'document_file' => $this->makeFakePdfUpload('inv_t401.pdf', 'COMMERCIAL INVOICE INV-T401 USD 25000'),
        ])->assertStatus(302);

        $this->post("/core/document/{$shipment->id}/upload-document", [
            'document_type' => 'PACKING_LIST',
            'document_file' => $this->makeFakePdfUpload('pl_t401.pdf', 'PACKING LIST 1 | Industrial Sewing Machine DDL-8700 | 8452.29.00 | 50 | 7800 | 25000'),
        ])->assertStatus(302);

        $this->post("/core/document/{$shipment->id}/upload-document", [
            'document_type' => 'BL_AWB',
            'document_file' => $this->makeFakePdfUpload('bl_t401.pdf', "BILL OF LADING BL-T401-PRIOK-01 CONTAINER {$containerNo}"),
        ])->assertStatus(302);

        foreach (['INVOICE', 'PACKING_LIST', 'BL_AWB'] as $slot) {
            $docRecord = $shipment->documents()->where('jenis_dokumen', $slot)->firstOrFail();
            Storage::disk('private')->assertExists($docRecord->file_path);
            Storage::disk('public')->assertMissing($docRecord->file_path);
        }

        // Seed Client HS code & detect HS
        $hs = $this->seedHsCodeWithRegulation('8452.29.00');
        ClientHsCode::create([
            'client_id' => $client->id,
            'hs_code_id' => $hs->id,
            'uraian_barang_client' => 'Industrial Sewing Machine DDL-8700',
            'negara_asal_default' => 'CN',
            'created_by_user_id' => $docUser->id,
        ]);

        $this->postJson("/core/document/{$shipment->id}/detect-hs", [
            'raw_text' => '1 | Industrial Sewing Machine DDL-8700 | 8452.29.00 | 50 | 7800 | 25000',
        ])->assertStatus(200);

        $this->post("/core/document/{$shipment->id}/verify-all")->assertStatus(302);
        $this->assertTrue($shipment->fresh()->is_all_mandatory_documents_verified);

        $this->postJson("/core/document/{$shipment->id}/generate-pib-peb", [
            'freight' => 500,
            'asuransi' => 50,
            'nomor_bc11' => '004812',
        ])->assertStatus(200);

        $ceisaDoc = $shipment->fresh()->ceisaDocument;
        $this->assertNotNull($ceisaDoc);
        $this->assertSame('20', $ceisaDoc->jenis_dokumen);

        // ---------------------------------------------------------------------
        // Step 3: R-DOC-SPV checks schema & submits BC 2.0 to CEISA -> kode_billing Rp 25,000,000
        // ---------------------------------------------------------------------
        $this->actingAs($spvUser);
        $this->post("/bc-20/{$ceisaDoc->id}/check-schema")->assertStatus(302);
        $freshDoc = $ceisaDoc->fresh();
        $this->assertTrue((bool) $freshDoc->is_schema_valid, 'Schema invalid: ' . (string) $freshDoc->schema_validation_message);

        $this->post("/core/document/{$shipment->id}/submit-ceisa")->assertStatus(302);
        $ceisaDoc->refresh();
        $shipment->refresh();

        $this->assertSame('820261128000401', $ceisaDoc->kode_billing);
        $this->assertEqualsWithDelta(25000000.0, (float) $ceisaDoc->total_billing, 0.01);
        $this->assertSame('BILLING_ISSUED', $shipment->status_tahap);

        // ---------------------------------------------------------------------
        // Step 4: R-FIN blocked by Pre-Funding Escrow Gate before deposit, then deposits Rp 30M FUNDS_CLEARED & pays MPN G3
        // ---------------------------------------------------------------------
        $this->actingAs($finUser);
        $mandiri = CashBankAccount::where('bank', 'like', '%Mandiri%')->firstOrFail();

        $blockedPayRes = $this->post($this->resolveCustomsBillingPayUrl($shipment), [
            'account_id' => $mandiri->id,
            'paid_date' => now()->toDateString(),
            'amount' => 25000000,
        ]);
        $this->assertNotSame('BILLING_PAID', $shipment->fresh()->status_tahap, 'BR-05 Escrow Gate must block MPN G3 payment before client deposit clears.');
        $this->assertSame(0, JournalEntry::where('source_type', 'CUSTOMS_BILLING')->where('source_id', $shipment->id)->count());
        $this->assertContains($blockedPayRes->status(), [302, 403, 422]);

        // Client transfers Rp 30,000,000 deposit (FUNDS_CLEARED)
        $this->post('/finance/deposits', [
            'client_id' => $client->id,
            'tanggal' => now()->toDateString(),
            'nominal' => 30000000,
            'metode_pembayaran' => 'BANK_TRANSFER',
            'bank_name' => 'Bank Mandiri',
            'cash_bank_account_id' => $mandiri->id,
            'status' => 'FUNDS_CLEARED',
            'bukti_bayar' => $this->makeFakeImageUpload('deposit_t401.png'),
        ])->assertStatus(302);

        $deposit = ClientDeposit::where('client_id', $client->id)->firstOrFail();
        $this->assertEqualsWithDelta(30000000.0, (float) $deposit->saldo_sisa, 0.01);

        // Retry MPN G3 billing payment -> succeeds
        $this->post($this->resolveCustomsBillingPayUrl($shipment), [
            'account_id' => $mandiri->id,
            'paid_date' => now()->toDateString(),
            'amount' => 25000000,
        ])->assertStatus(302);

        $this->assertSame('BILLING_PAID', $shipment->fresh()->status_tahap);
        $billingJournal = JournalEntry::where('source_type', 'CUSTOMS_BILLING')->where('source_id', $shipment->id)->first();
        $this->assertNotNull($billingJournal);
        $this->assertJournalBalanced($billingJournal);

        // ---------------------------------------------------------------------
        // Step 5: R-DO sends VendorDoRequestMail & releases DO
        // ---------------------------------------------------------------------
        $this->actingAs($doUser);
        $this->post("/core/do/{$shipment->id}/send-email", [
            'notes' => 'Mohon segera terbitkan invoice DO & THC untuk kontainer ' . $containerNo,
        ])->assertStatus(302);

        Mail::assertSent(VendorDoRequestMail::class);

        $this->post("/core/do/{$shipment->id}/release-do", [
            'do_number' => 'DO-T401-2026-01',
            'do_expired_at' => now()->addDays(7)->toDateString(),
            'do_file' => $this->makeFakePdfUpload('do_t401.pdf', 'DELIVERY ORDER DO-T401-2026-01'),
        ])->assertStatus(302);

        $shipment->refresh();
        $this->assertSame('DO-T401-2026-01', $shipment->nomor_do);
        $this->assertSame('DO_RELEASED', $shipment->status_do);

        // ---------------------------------------------------------------------
        // Step 6: Signed CEISA Webhook sends SPPB (Jalur Hijau -> Pos 6 skipped)
        // ---------------------------------------------------------------------
        $this->postSignedCeisaWebhook([
            'nomorAju' => $ceisaDoc->nomor_aju,
            'jalur' => 'HIJAU',
            'dataRespon' => [
                [
                    'kodeRespon' => 'SPPB',
                    'nomorRespon' => 'SPPB-040300-T401',
                    'tanggalRespon' => now()->toDateString(),
                ],
            ],
        ])->assertStatus(200);

        $this->assertSame('SPPB', $ceisaDoc->fresh()->status);
        $shipment->refresh();
        $this->assertSame('HIJAU', $shipment->customs_channel);
        $this->assertTrue((bool) $shipment->sppb_received);
        $this->assertNotSame('TRAFFIC_HOLD', $shipment->status_tahap);

        // ---------------------------------------------------------------------
        // Step 7: R-TRF records port cost (1.5M), >10M trucking VendorBill (R-OWN approves, R-FIN pays), Gate-Out (4 fields), Surat Jalan PDF, POD
        // ---------------------------------------------------------------------
        $this->actingAs($trfUser);
        $this->post("/core/traffic/{$shipment->id}/operation-costs", [
            'cost_category' => 'LOLO',
            'vendor_name' => 'PT Pelindo TPS Priok',
            'amount' => 1500000,
            'cost_date' => now()->toDateString(),
        ])->assertStatus(302);

        $this->actingAs($finUser);
        $this->post('/finance/bills/store', [
            'vendor_type' => 'TRUCKING',
            'shipment_id' => $shipment->id,
            'ref_no' => 'VB-T401-TRK-12M',
            'amount' => 12000000,
            'due_date' => now()->addDays(7)->toDateString(),
        ])->assertStatus(302);

        $truckingBill = VendorBill::where('ref_no', 'VB-T401-TRK-12M')->firstOrFail();
        $this->assertSame('PENDING', $truckingBill->status);

        // R-OWN approves >10M VendorBill
        $this->actingAs($ownUser);
        $this->post("/finance/bills/{$truckingBill->id}/approve")->assertStatus(302);
        $this->assertSame('APPROVED', $truckingBill->fresh()->status);

        // R-FIN pays VendorBill
        $this->actingAs($finUser);
        $bca = CashBankAccount::where('bank', 'like', '%BCA%')->firstOrFail();
        $this->post("/finance/bills/{$truckingBill->id}/pay", [
            'account_id' => $bca->id,
            'paid_at' => now()->toDateString(),
            'payment_ref' => 'TRF-T401-AP',
        ])->assertStatus(302);
        $this->assertSame('PAID', $truckingBill->fresh()->status);

        // R-TRF executes Gate-Out (4 fields) + Surat Jalan PDF + POD
        $this->actingAs($trfUser);
        $this->post("/core/traffic/{$shipment->id}/gate-out", [
            'truck_plate_number' => 'B 9401 UIK',
            'driver_name' => 'Slamet Riyadi',
            'surat_jalan_number' => 'SJ-T401-0001',
            'destination_address' => 'Pulogadung Jakarta Timur',
        ])->assertStatus(302);

        $shipment->refresh();
        $this->assertSame('B 9401 UIK', $shipment->truck_plate_number);
        $this->assertSame('Slamet Riyadi', $shipment->driver_name);
        $this->assertSame('SJ-T401-0001', $shipment->surat_jalan_number);
        $this->assertNotNull($shipment->gate_out_at);

        $sjPdfRes = $this->get("/print/shipments/{$shipment->id}/surat-jalan?download=1");
        $sjPdfRes->assertStatus(200);
        $sjText = $this->parsePdfText((string) $sjPdfRes->getContent());
        $this->assertStringContainsString('B 9401 UIK', $sjText);
        $this->assertStringContainsString('Slamet Riyadi', $sjText);
        $this->assertStringContainsString('SJ-T401-0001', $sjText);

        $this->post("/core/traffic/{$shipment->id}/deliver-pod", [
            'receiver_name' => 'Kepala Gudang PT Sinar Jaya',
            'pod_file' => $this->makeFakePdfUpload('pod_t401.pdf', 'PROOF OF DELIVERY SJ-T401-0001'),
        ])->assertStatus(302);

        // ---------------------------------------------------------------------
        // Step 8: POD auto-generates P19 ClientInvoice from actual costs (no prototype tariffs, closed_at still null)
        // ---------------------------------------------------------------------
        $invoice = ClientInvoice::where('shipment_id', $shipment->id)->firstOrFail();
        $this->assertEqualsWithDelta(25000000.0, (float) $invoice->talangan_pabean_idr, 0.01);
        $this->assertGreaterThan(0.0, (float) $invoice->sisa_tagihan_idr);
        $this->assertEqualsWithDelta((float) $invoice->total_tagihan_idr, (float) $invoice->sisa_tagihan_idr, 0.01);
        $this->assertNull($shipment->fresh()->closed_at, 'P19 invoice generation must NOT close shipment prior to settlement.');

        // Verify zero prototype tariffs (18.5M / 3.85M / 1.5M jasa / 2.5M trucking defaults)
        $this->assertNotEquals(18500000.0, (float) $invoice->talangan_pabean_idr);
        $this->assertNotEquals(3850000.0, (float) $invoice->biaya_pelayaran_idr);
        $this->assertNotEquals(2500000.0, (float) $invoice->biaya_trucking_idr);

        $invLines = ClientInvoiceLine::where('invoice_id', $invoice->id)->get();
        $this->assertNotEmpty($invLines);
        foreach ([25000000.0, 1500000.0, 12000000.0] as $actualCost) {
            $this->assertTrue(
                $invLines->contains(fn ($l) => abs((float) $l->amount - $actualCost) < 0.01),
                "P19 invoice lines must include actual cost Rp {$actualCost}."
            );
        }

        // Verify 1.1% PPN applied ONLY to forwarding services (never 0% talangan)
        $forwardingBase = (float) $invoice->subtotal_idr - (float) $invoice->talangan_pabean_idr;
        $this->assertEqualsWithDelta(round($forwardingBase * 0.011, 2), (float) $invoice->ppn_jasa_idr, 1.0);

        // ---------------------------------------------------------------------
        // Step 9: R-FIN deducts Rp 30M deposit + settles remaining via markAsPaid -> closed + balanced GL + P&L + e-Faktur
        // ---------------------------------------------------------------------
        $this->actingAs($finUser);
        $this->post('/finance/deposits/deduct', [
            'client_deposit_id' => $deposit->id,
            'invoice_id' => $invoice->id,
            'shipment_id' => $shipment->id,
            'nominal' => 30000000,
            'keterangan' => 'Kompensasi deposit klien untuk P19 ' . $invoice->invoice_no,
        ])->assertStatus(302);

        $invoice->refresh();
        $this->assertEqualsWithDelta(0.0, (float) $deposit->fresh()->saldo_sisa, 0.01);
        $this->assertEqualsWithDelta((float) $invoice->total_tagihan_idr - 30000000.0, (float) $invoice->sisa_tagihan_idr, 0.01);

        $this->post("/finance/invoices/{$invoice->id}/pay", [
            'payment_date' => now()->toDateString(),
            'payment_method' => 'BCA',
        ])->assertStatus(302);

        $invoice->refresh();
        $shipment->refresh();
        $this->assertSame('PAID', $invoice->status);
        $this->assertEqualsWithDelta(0.0, (float) $invoice->sisa_tagihan_idr, 0.01);
        $this->assertNotNull($shipment->closed_at);

        // All GL journals balanced
        $this->assertAllJournalsBalanced();

        // Accurate P&L (revenue minus actual costs 1.5M + 12M = 13.5M)
        $pnlRes = $this->get('/finance/pnl?jenis_layanan=IMPORT_BC20');
        $pnlRes->assertStatus(200);
        $this->assertEqualsWithDelta((float) $invoice->total_tagihan_idr, (float) $pnlRes->viewData('totalRevenue'), 0.01);
        $this->assertEqualsWithDelta(13500000.0, (float) $pnlRes->viewData('totalCost'), 0.01);
        $this->assertEqualsWithDelta((float) $invoice->total_tagihan_idr - 13500000.0, (float) $pnlRes->viewData('totalGrossProfit'), 0.01);

        // e-Faktur CSV exports 1.1% PPN
        $efakturRes = $this->get('/finance/tax/export-efaktur');
        $efakturRes->assertStatus(200);
        $csv = $efakturRes->streamedContent();
        $this->assertStringContainsString($invoice->invoice_no, $csv);
        $this->assertStringContainsString(number_format((float) $invoice->ppn_jasa_idr, 2, '.', ''), $csv);

        $this->assertGreaterThan(0, AuditLog::count());
    }

    /**
     * @testdox T4-02: Complete Export BC 3.0 (PEB) End-to-End Lifecycle (Booking -> PEB -> NPE -> Stuffing/CY -> Final B/L -> P19)
     */
    public function test_t4_02_complete_export_bc30_peb_end_to_end_lifecycle(): void
    {
        $this->seedRolesAndPermissions(true);
        $this->seedAccountingDefaults();
        $this->fakeMailAndNotifications();
        $this->fakeCeisa([
            'config' => ['mock_mode' => false, 'read_only' => false],
            'apis-gw.beacukai.go.id/v2/openapi/document*' => Http::response([
                'status' => 'OK',
                'message' => 'Dokumen PEB BC 3.0 diterima CEISA 4.0',
                'nomorDaftar' => '300199',
                'kodeBilling' => null,
                'totalBilling' => 0,
            ], 200),
        ]);

        $amUser = $this->createUserWithRole('R-AM');
        $ownUser = $this->createUserWithRole('R-OWN');
        $docUser = $this->createUserWithRole('R-DOC');
        $spvUser = $this->createUserWithRole('R-DOC-SPV');
        $doUser = $this->createUserWithRole('R-DO');
        $trfUser = $this->createUserWithRole('R-TRF');
        $finUser = $this->createUserWithRole('R-FIN');

        $client = $this->createEligibleClient(180, ['name' => 'PT KOPI NUSANTARA EKSPOR']);
        $vendor = $this->createVendor(['name' => 'PT CMA CGM EXPORT LINE']);
        $this->seedHsCodeWithRegulation('0901.21.10', [
            'description' => 'Kopi Arabika Sangrai Ekspor',
            'duty_bm' => 0,
            'duty_ppn' => 0,
            'duty_pph' => 0,
            'duty_bk' => 0,
            'satuan' => 'KGM',
        ], [
            ['required_doc' => 'Surat Persetujuan Ekspor Kopi (ET-Kopi)'],
        ]);

        // ---------------------------------------------------------------------
        // Step 1: R-AM creates Export Quotation with 15% discount -> PENDING_APPROVAL -> R-OWN approves -> SO -> Export Shipment
        // ---------------------------------------------------------------------
        $this->actingAs($amUser);
        $this->post('/crm/quotations/store', [
            'client_id' => $client->id,
            'origin_port' => 'IDTPP',
            'destination_port' => 'SGSIN',
            'lines' => [
                [
                    'description' => 'Ocean Freight & Handling Ekspor PEB BC 3.0',
                    'quantity' => 1,
                    'unit' => 'SHIPMENT',
                    'unit_price_idr' => 10000000,
                    'discount_percent' => 15,
                ],
            ],
        ])->assertStatus(302);

        $quotation = Quotation::where('client_id', $client->id)->latest('created_at')->firstOrFail();
        $this->assertSame('PENDING_APPROVAL', $quotation->discount_approval_status);
        $this->assertSame('DRAFT', $quotation->status);
        $this->assertEqualsWithDelta(8500000.0, (float) $quotation->subtotal_idr, 0.01);
        $this->assertEqualsWithDelta(93500.0, (float) $quotation->ppn_idr, 0.01);

        // R-OWN approves 15% discount
        $this->actingAs($ownUser);
        $this->post("/crm/quotations/{$quotation->id}/approve-discount", [
            'action' => 'APPROVE',
            'notes' => 'Disetujui untuk kontrak ekspor kuartal IV',
        ])->assertStatus(302);
        $this->assertSame('APPROVED', $quotation->fresh()->discount_approval_status);
        $this->assertSame('SENT', $quotation->fresh()->status);

        // R-AM converts to SO then Export Shipment
        $this->actingAs($amUser);
        $this->post("/crm/quotations/{$quotation->id}/convert-to-so")->assertStatus(302);
        $salesOrder = SalesOrder::where('quotation_id', $quotation->id)->firstOrFail();
        $this->assertSame('CONFIRMED', $salesOrder->status);

        $this->post("/crm/quotations/{$quotation->id}/convert-to-project", [
            'nomor_bl_awb' => 'BL-EXP-T402-01',
            'eta_date' => now()->addDays(5)->toDateString(),
            'jenis_layanan' => 'EKSPORT_BC30',
        ])->assertStatus(302);

        $shipment = Shipment::where('nomor_bl_awb', 'BL-EXP-T402-01')->firstOrFail();
        $this->assertTrue($shipment->is_export);
        $this->assertSame(Shipment::STAGES_PIPELINE_EXPORT, $shipment->stages_pipeline);
        $shipment->update([
            'shipping_vendor_id' => $vendor->id,
            'nomor_kontainer' => $this->validContainerNumber('CMAU', '123456'),
            'total_nilai_valuta' => 45000.00,
            'ndbm_kurs' => 15850.00,
            'total_bruto' => 12000.00,
            'total_netto' => 11500.00,
        ]);
        $this->assignShipmentPic($shipment, $finUser, 'inv');

        // ---------------------------------------------------------------------
        // Step 2: R-DOC uploads Booking Receipt, SI, Invoice, Packing List (private), assigns export HS & Lartas, drafts BC 3.0 PEB
        // ---------------------------------------------------------------------
        $this->actingAs($docUser);
        foreach ([
            'BOOKING_RECEIPT' => ['booking_t402.pdf', 'BOOKING CONFIRMATION BKG-T402'],
            'ETC' => ['si_t402.pdf', 'SHIPPING INSTRUCTION SI-T402'],
            'INVOICE' => ['inv_exp_t402.pdf', 'COMMERCIAL INVOICE EXPORT USD 45000'],
            'PACKING_LIST' => ['pl_exp_t402.pdf', 'PACKING LIST KOPI ARABIKA 0901.21.10 11500 KGM'],
        ] as $docType => [$fname, $text]) {
            $this->post("/core/document/{$shipment->id}/upload-document", [
                'document_type' => $docType,
                'document_file' => $this->makeFakePdfUpload($fname, $text),
            ])->assertStatus(302);
            $docRow = $shipment->documents()->where('jenis_dokumen', $docType)->firstOrFail();
            Storage::disk('private')->assertExists($docRow->file_path);
            Storage::disk('public')->assertMissing($docRow->file_path);
        }

        $this->post("/core/document/{$shipment->id}/items", [
            'kode_hs' => '0901.21.10',
            'uraian_barang' => 'Kopi Arabika Sangrai Aceh Gayo',
            'negara_asal' => 'ID',
            'jumlah_kemasan' => 200,
            'jenis_kemasan' => 'BAG',
            'berat_bruto' => 12000,
            'berat_netto' => 11500,
            'nilai_fob' => 45000,
            'tarif_bm_persen' => 0,
            'tarif_ppn_persen' => 0,
            'tarif_pph_persen' => 0,
        ])->assertStatus(302);

        $item = ShipmentItem::where('shipment_id', $shipment->id)->firstOrFail();
        $this->post("/core/document/{$shipment->id}/item-document/store", [
            'shipment_item_id' => $item->id,
            'kode_dokumen' => '860',
            'nama_dokumen' => 'Surat Persetujuan Ekspor Kopi (ET-Kopi)',
            'nomor_dokumen' => 'ET-KOPI-2026-402',
            'tanggal_dokumen' => now()->toDateString(),
            'document_file' => $this->makeFakePdfUpload('et_kopi_t402.pdf', 'PERMIT ET-KOPI-2026-402'),
        ])->assertStatus(302);

        $this->post("/core/document/{$shipment->id}/verify-all")->assertStatus(302);

        $this->post('/bc-30', [
            'shipment_id' => $shipment->id,
            'kode_kantor' => '040300',
            'ndbm_kurs' => 15850,
            'kode_valuta' => 'USD',
            'fob' => 45000,
            'freight' => 1200,
            'asuransi' => 100,
            'bruto' => 12000,
            'netto' => 11500,
            'buyer_nama' => 'SINGAPORE COFFEE ROASTERS PTE LTD',
            'buyer_negara' => 'SG',
            'invoice_no' => 'INV-EXP-T402',
            'invoice_date' => now()->toDateString(),
            'nama_sarana_pengangkut' => 'MV CMA CGM SINGAPORE',
            'pelabuhan_muat' => 'IDTPP',
            'pelabuhan_bongkar' => 'SGSIN',
            'barang' => [
                [
                    'seriBarang' => 1,
                    'posTarif' => '09012110',
                    'uraian' => 'Kopi Arabika Sangrai Aceh Gayo',
                    'jumlahSatuan' => 11500,
                    'kodeSatuan' => 'KGM',
                    'netto' => 11500,
                    'fob' => 45000,
                ],
            ],
        ])->assertStatus(302);

        $bc30Doc = CeisaDocument::where('jenis_dokumen', '30')->latest('created_at')->firstOrFail();
        $this->assertSame($bc30Doc->id, $shipment->fresh()->ceisa_document_id);

        // ---------------------------------------------------------------------
        // Step 3: R-DOC-SPV checks schema & submits BC 3.0 PEB -> signed NPE webhook
        // ---------------------------------------------------------------------
        $this->actingAs($spvUser);
        $this->post("/bc-30/{$bc30Doc->id}/check-schema")->assertStatus(302);
        $this->post("/bc-30/{$bc30Doc->id}/submit")->assertStatus(302);

        $bc30Doc->refresh();
        $this->assertSame('SUBMITTED', $bc30Doc->status);
        $this->assertSame('300199', $bc30Doc->nomor_daftar);
        $this->assertTrue(CeisaApiLog::where('nomor_aju', $bc30Doc->nomor_aju)->exists());

        $this->postSignedCeisaWebhook([
            'nomorAju' => $bc30Doc->nomor_aju,
            'dataRespon' => [
                [
                    'kodeRespon' => 'NPE',
                    'nomorRespon' => 'NPE-040300-2026-402',
                    'tanggalRespon' => now()->toDateString(),
                ],
            ],
        ])->assertStatus(200);

        $bc30Doc->refresh();
        $this->assertSame('NPE', $bc30Doc->status);
        $this->assertSame('NPE-040300-2026-402', $bc30Doc->nomor_sppb_npe);

        // ---------------------------------------------------------------------
        // Step 4: R-DO / R-TRF Stuffing, CY Gate-In, ATD Departure, Final B/L & P19 Export Invoice
        // ---------------------------------------------------------------------
        $this->actingAs($trfUser);
        foreach (['EMPTY_CONTAINER', 'STUFFING_PROCESS', 'FULL_CONTAINER', 'BC_SEAL'] as $idx => $exportStage) {
            $this->post("/core/traffic/{$shipment->id}/inspection-photos", [
                'stage' => $exportStage,
                'seal_number' => 'SEAL-EXP-402',
                'caption' => "Dokumentasi ekspor {$exportStage}",
                'photos' => [$this->makeFakeImageUpload("exp_{$idx}.png")],
            ])->assertStatus(302);
        }
        $this->assertSame(4, InspectionPhoto::where('shipment_id', $shipment->id)->where('flow_type', 'EXPORT')->count());

        $this->post("/core/traffic/{$shipment->id}/operation-costs", [
            'cost_category' => 'LOLO',
            'vendor_name' => 'PT CMA CGM Export Line',
            'amount' => 4250000,
            'cost_date' => now()->toDateString(),
            'notes' => 'Freight & CY Export Handling',
        ])->assertStatus(302);

        $this->post("/core/traffic/{$shipment->id}/tracking", [
            'nama_kapal' => 'MV CMA CGM SINGAPORE',
            'voyage_no' => 'V.EXP402',
            'tps_location' => 'JICT CY EXPORT GATE-IN',
            'actual_arrival_date' => now()->toDateTimeString(),
        ])->assertStatus(302);

        $this->actingAs($doUser);
        $this->post("/core/do/{$shipment->id}/release-do", [
            'do_number' => 'FINAL-BL-EXP-402',
            'do_expired_at' => now()->addDays(10)->toDateString(),
            'do_file' => $this->makeFakePdfUpload('final_bl_402.pdf', 'FINAL ORIGINAL BILL OF LADING BL-EXP-T402-01'),
        ])->assertStatus(302);

        $this->actingAs($trfUser);
        $this->post("/core/traffic/{$shipment->id}/deliver-pod", [
            'receiver_name' => 'Vessel Master / Consignee SG',
        ])->assertStatus(302);

        $invoice = ClientInvoice::where('shipment_id', $shipment->id)->firstOrFail();
        $this->assertGreaterThan(0.0, (float) $invoice->total_tagihan_idr);
        $this->assertEqualsWithDelta((float) $invoice->total_tagihan_idr, (float) $invoice->sisa_tagihan_idr, 0.01);
        $this->assertNull($shipment->fresh()->closed_at);

        $forwardingBase = (float) $invoice->subtotal_idr - (float) $invoice->talangan_pabean_idr;
        $this->assertEqualsWithDelta(round($forwardingBase * 0.011, 2), (float) $invoice->ppn_jasa_idr, 1.0);

        // ---------------------------------------------------------------------
        // Step 5: R-FIN settles export invoice -> balanced GL & 1.1% e-Faktur
        // ---------------------------------------------------------------------
        $this->actingAs($finUser);
        $this->post("/finance/invoices/{$invoice->id}/pay", [
            'payment_date' => now()->toDateString(),
            'payment_method' => 'MANDIRI',
        ])->assertStatus(302);

        $this->assertSame('PAID', $invoice->fresh()->status);
        $this->assertNotNull($shipment->fresh()->closed_at);
        $this->assertAllJournalsBalanced();

        $efakturRes = $this->get('/finance/tax/export-efaktur');
        $efakturRes->assertStatus(200);
        $csv = $efakturRes->streamedContent();
        $this->assertStringContainsString($invoice->invoice_no, $csv);
        $this->assertStringContainsString(number_format((float) $invoice->ppn_jasa_idr, 2, '.', ''), $csv);
    }

    /**
     * @testdox T4-03: F15 Batch ZIP -> V01-V10 Validation -> Split Review -> F16 Stage Jump -> CEISA/DO -> P19 Settlement
     */
    public function test_t4_03_f15_batch_zip_validation_split_review_f16_jump_and_p19_settlement(): void
    {
        $this->seedRolesAndPermissions(true);
        $this->seedStagePrerequisites();
        $this->seedAccountingDefaults();

        // Ensure DO_PROCESSING stage jump exercises R-DOC-SPV approval workflow per T4-03
        StagePrerequisite::where('stage_code', 'DO_PROCESSING')->update([
            'is_approval_required' => true,
            'approver_role' => 'R-DOC-SPV',
        ]);

        // Prior month closed in accounting
        $this->createAccountingPeriod(now()->subMonth()->format('Y-m'), true);

        $docUser = $this->createUserWithRole('R-DOC');
        $spvUser = $this->createUserWithRole('R-DOC-SPV');
        $doUser = $this->createUserWithRole('R-DO');
        $trfUser = $this->createUserWithRole('R-TRF');
        $finUser = $this->createUserWithRole('R-FIN');

        $this->seedHsCodeWithRegulation('8471.30.20', ['has_lartas' => true], [
            ['required_doc' => 'PI Elektronika Kemendag'],
        ]);
        $client = $this->createEligibleClient(120, [
            'npwp' => '0123456780120001',
            'nib' => '912000123456789',
        ]);
        $vendor = $this->createVendor();
        $validContainer = 'MSKU9070323';

        // ---------------------------------------------------------------------
        // Step 1: R-DOC uploads .zip containing Invoice, PL, BL with MSKU9070323 (< 2s async queue)
        // ---------------------------------------------------------------------
        $this->actingAs($docUser);
        $zipUpload = $this->makeFakeZipUpload('batch_t403.zip', [
            'invoice.pdf' => $this->makeFakePdfBytes("COMMERCIAL INVOICE NO: INV-T403-01\nBL NO: BL-T403-9901\nNPWP: 0123456780120001\nTOTAL AMOUNT: USD 18000"),
            'packing_list.pdf' => $this->makeFakePdfBytes("PACKING LIST\nBL NO: BL-T403-9901\nCONTAINER {$validContainer}\nGROSS WEIGHT: 2500\nNET WEIGHT: 2200"),
            'bl.pdf' => $this->makeFakePdfBytes("BILL OF LADING\nBL NO: BL-T403-9901\nCONTAINER {$validContainer}\nPOL: CNSHA POD: IDTPP"),
        ]);

        $originalQueue = Queue::getFacadeRoot();
        Queue::fake();
        $start = microtime(true);
        $storeRes = $this->post('/core/import/store', [
            'client_id' => $client->id,
            'type' => 'IMPORT',
            'files' => [$zipUpload],
        ]);
        $elapsed = microtime(true) - $start;
        $storeRes->assertStatus(302);
        $this->assertLessThan(2.0, $elapsed, 'POST /core/import/store with ZIP must respond asynchronously in < 2s.');
        Queue::assertPushed(ExtractBatchZipJob::class);

        // ---------------------------------------------------------------------
        // Step 2: Execute ExtractBatchZipJob -> OCR -> RunCrossValidationJob (V01-V10)
        // ---------------------------------------------------------------------
        Queue::swap($originalQueue);
        config(['queue.default' => 'sync']);
        $batch = ImportBatch::latest('created_at')->firstOrFail();
        $zipFile = $batch->files()->firstOrFail();
        ExtractBatchZipJob::dispatchSync($batch, $zipFile->file_path);

        $docs = ImportDocument::where('batch_id', $batch->id)->get();
        $this->assertGreaterThanOrEqual(3, $docs->count(), 'ZIP extraction must create ImportDocument records for inner PDFs.');

        $invoiceDoc = $docs->firstWhere('document_type', 'INVOICE') ?? $docs->first();
        $this->assertNotNull($invoiceDoc);

        // Complete structured fields for V01-V10 validation & verify split_review has no /jump/new
        foreach ([
            'bl_number' => 'BL-T403-9901',
            'importer_npwp' => '0123456780120001',
            'importer_nib' => '912000123456789',
            'pol' => 'CNSHA',
            'pod' => 'IDTPP',
            'port_of_loading' => 'CNSHA',
            'port_of_discharge' => 'IDTPP',
            'gross_weight' => '2500',
            'net_weight' => '2200',
            'total_amount' => '18000.00',
            'currency' => 'USD',
            'container_number' => $validContainer,
            'lartas_permit_no' => 'PI-KEMENDAG-T403',
            'lartas_permits' => 'PI Elektronika Kemendag: PI-KEMENDAG-T403',
        ] as $k => $v) {
            ImportField::updateOrCreate(
                ['document_id' => $invoiceDoc->id, 'field_key' => $k],
                ['field_label' => ucwords(str_replace('_', ' ', $k)), 'original_value' => $v, 'confidence_score' => 98, 'status' => 'DETECTED']
            );
        }

        if ($invoiceDoc->items()->count() === 0) {
            ImportItem::create([
                'document_id' => $invoiceDoc->id,
                'item_no' => 1,
                'description' => 'Laptop Portabel',
                'hs_code' => '8471.30.20',
                'quantity' => 18,
                'unit' => 'C62',
                'unit_price' => 1000,
                'total_price' => 18000.00,
                'gross_weight' => 2500,
                'net_weight' => 2200,
                'country_of_origin' => 'CN',
                'confidence_score' => 98,
            ]);
        }

        foreach ($docs->where('id', '!=', $invoiceDoc->id) as $otherDoc) {
            foreach ([
                'bl_number' => 'BL-T403-9901',
                'pol' => 'CNSHA',
                'pod' => 'IDTPP',
                'port_of_loading' => 'CNSHA',
                'port_of_discharge' => 'IDTPP',
                'importer_npwp' => '0123456780120001',
                'importer_nib' => '912000123456789',
                'container_number' => $validContainer,
            ] as $k => $v) {
                ImportField::updateOrCreate(
                    ['document_id' => $otherDoc->id, 'field_key' => $k],
                    ['field_label' => ucwords(str_replace('_', ' ', $k)), 'original_value' => $v, 'confidence_score' => 98, 'status' => 'DETECTED']
                );
            }
        }

        \App\Jobs\Import\RunCrossValidationJob::dispatchSync($batch);

        // ---------------------------------------------------------------------
        // Step 3: R-DOC opens split_review (no 'new' 404), verifies V01-V10 pass, applies to Shipment
        // ---------------------------------------------------------------------
        $reviewRes = $this->get("/core/import/review/{$invoiceDoc->id}");
        $reviewRes->assertStatus(200);
        $reviewRes->assertDontSee('/core/import/jump/new');

        // Verify all V01-V10 rules are evaluated and pass (including V04 ISO 6346 MSKU9070323)
        $validations = ImportValidation::where('document_id', $invoiceDoc->id)->get()->keyBy('rule_code');
        for ($i = 1; $i <= 10; $i++) {
            $ruleCode = sprintf('V%02d', $i);
            $this->assertTrue($validations->has($ruleCode), "Rule {$ruleCode} must be evaluated and persisted.");
            $this->assertTrue((bool) $validations->get($ruleCode)->is_passed, "Rule {$ruleCode} must pass on valid T4-03 batch: " . $validations->get($ruleCode)->message);
        }

        $this->post("/core/import/doc/{$invoiceDoc->id}/apply")->assertStatus(302);
        $shipment = Shipment::findOrFail($invoiceDoc->fresh()->shipment_id);
        $shipment->update([
            'shipping_vendor_id' => $vendor->id,
            'nama_kapal' => 'MV MAERSK T403',
            'voyage_no' => 'V.403E',
            'nomor_kontainer' => $validContainer,
        ]);
        $this->assignShipmentPic($shipment, $finUser, 'inv');

        ShipmentDocument::updateOrCreate(
            ['shipment_id' => $shipment->id, 'jenis_dokumen' => 'BL_AWB', 'is_current' => true],
            ['status' => 'VERIFIED', 'nama_file' => 'bl_t403.pdf']
        );

        // ---------------------------------------------------------------------
        // Step 4: R-DOC requests F16 Jump to DO_PROCESSING (OPENING_BALANCE) -> R-DOC-SPV approves ProjectJumpRequest
        // ---------------------------------------------------------------------
        $this->post("/core/import/jump/{$shipment->id}", [
            'target_stage' => 'DO_PROCESSING',
            'financial_treatment' => 'OPENING_BALANCE',
            'reason' => 'Proyek berjalan dari sistem lama saat periode bulan lalu ditutup',
        ])->assertStatus(302);

        $jumpReq = ProjectJumpRequest::where('shipment_id', $shipment->id)->where('to_stage', 'DO_PROCESSING')->firstOrFail();
        $this->assertSame('PENDING', $jumpReq->status);

        $this->actingAs($spvUser);
        $approveUrl = Route::has('core.import.jump-requests.approve')
            ? route('core.import.jump-requests.approve', $jumpReq->id, false)
            : "/core/import/jump-requests/{$jumpReq->id}/approve";

        $this->post($approveUrl)->assertStatus(302);
        $this->assertSame('APPROVED', $jumpReq->fresh()->status);
        $this->assertSame('DO_PROCESSING', $shipment->fresh()->status_tahap);

        // ---------------------------------------------------------------------
        // Step 5: Past stages IMPORTED/SKIPPED excluded from SLA overdue -> DO -> Gate-Out -> POD -> P19 settlement
        // ---------------------------------------------------------------------
        $this->assertTrue(
            ShipmentStageEntry::where('shipment_id', $shipment->id)
                ->whereIn('entry_mode', ['IMPORTED', 'SKIPPED'])
                ->exists()
        );
        ShipmentStageEntry::where('shipment_id', $shipment->id)
            ->whereIn('entry_mode', ['IMPORTED', 'SKIPPED'])
            ->update(['original_date' => now()->subDays(12)->toDateString(), 'created_at' => now()->subDays(12)]);
        DB::table('shipments')->where('id', $shipment->id)->update(['created_at' => now()->subDays(12)]);

        $overdueRes = $this->get('/core/tracking?overdue=1');
        $overdueRes->assertStatus(200);
        $overdueRes->assertDontSee($shipment->project_no);

        $this->actingAs($doUser);
        $this->post("/core/do/{$shipment->id}/release-do", [
            'do_number' => 'DO-T403-01',
            'do_expired_at' => now()->addDays(7)->toDateString(),
        ])->assertStatus(302);

        $this->actingAs($trfUser);
        $this->post("/core/traffic/{$shipment->id}/operation-costs", [
            'cost_category' => 'LOLO',
            'vendor_name' => 'PT TPS Priok Operations',
            'amount' => 3500000,
            'cost_date' => now()->toDateString(),
            'notes' => 'Biaya LOLO & Handling Lapangan T4-03',
        ])->assertStatus(302);

        $this->post("/core/traffic/{$shipment->id}/gate-out", [
            'truck_plate_number' => 'B 9403 TRK',
            'driver_name' => 'Agus Supriyanto',
            'surat_jalan_number' => 'SJ-T403-01',
        ])->assertStatus(302);

        $this->post("/core/traffic/{$shipment->id}/deliver-pod", [
            'receiver_name' => 'Penerima Gudang T403',
        ])->assertStatus(302);

        $invoice = ClientInvoice::where('shipment_id', $shipment->id)->firstOrFail();

        $this->actingAs($finUser);
        $this->post("/finance/invoices/{$invoice->id}/pay", [
            'payment_date' => now()->toDateString(),
            'payment_method' => 'BCA',
        ])->assertStatus(302);

        $this->assertSame('PAID', $invoice->fresh()->status);
        $this->assertNotNull($shipment->fresh()->closed_at);
        $this->assertAllJournalsBalanced();
    }

    /**
     * @testdox T4-04: Jalur Merah Physical Behandle (Offline PWA -> 4-Stage Photos -> SPPB -> Gate-Out -> P19)
     */
    public function test_t4_04_jalur_merah_physical_behandle_offline_pwa_photos_sppb_gate_out(): void
    {
        $this->seedRolesAndPermissions(true);
        $this->seedAccountingDefaults();
        $this->fakeCeisa(['config' => ['mock_mode' => false, 'read_only' => false]]);

        $fldUser = $this->createUserWithRole('R-FLD');
        $trfUser = $this->createUserWithRole('R-TRF');
        $finUser = $this->createUserWithRole('R-FIN');

        $ceisaDoc = $this->createCeisaDocument([
            'kode_billing' => '820261128000404',
            'total_billing' => 15000000,
            'status' => 'BILLING_PAID',
            'status_billing' => 'PAID',
        ]);

        $shipment = $this->createRealisticShipment(null, null, [
            'ceisa_document_id' => $ceisaDoc->id,
            'nomor_do' => 'DO-T404-01',
            'status_do' => 'DO_RELEASED',
            'do_expired_at' => now()->addDays(5),
            'status_tahap' => 'DO_RELEASED',
        ]);
        $this->assignShipmentPic($shipment, $fldUser, 'hold');
        $this->assignShipmentPic($shipment, $finUser, 'inv');

        // ---------------------------------------------------------------------
        // Step 1: CEISA webhook assigns customs_channel = MERAH & SPJM -> Pos 6 TRAFFIC_HOLD
        // ---------------------------------------------------------------------
        $this->postSignedCeisaWebhook([
            'nomorAju' => $ceisaDoc->nomor_aju,
            'jalur' => 'MERAH',
            'dataStatus' => [
                ['kodeProses' => 'SPJM', 'keterangan' => 'SPJM Pemeriksaan Fisik Jalur Merah'],
            ],
            'dataRespon' => [
                ['kodeRespon' => 'SPJM', 'nomorRespon' => 'SPJM-040300-404', 'tanggalRespon' => now()->toDateString()],
            ],
        ])->assertStatus(200);

        $this->actingAs($trfUser);
        $this->post("/core/traffic/{$shipment->id}/customs-responses", [
            'customs_channel' => 'MERAH',
            'spjm_ticket' => 'SPJM-040300-404',
            'spjm_received' => true,
            'tps_location' => 'KOJA TPS PRIOK',
        ])->assertStatus(302);

        $shipment->refresh();
        $this->assertSame('MERAH', $shipment->customs_channel);
        $this->assertTrue((bool) $shipment->spjm_received);

        // ---------------------------------------------------------------------
        // Step 2: R-FLD opens /core/traffic (SW + IndexedDB readiness) & uploads 4-stage behandle photos (private disk)
        // ---------------------------------------------------------------------
        $this->actingAs($fldUser);
        $swPath = public_path('sw.js');
        $this->assertFileExists($swPath);
        $this->assertMatchesRegularExpression('/(self\.addEventListener|install|fetch|sync)/i', (string) file_get_contents($swPath));

        $trafficRes = $this->get('/core/traffic');
        $trafficRes->assertStatus(200);
        $appJs = file_exists(resource_path('js/app.js')) ? (string) file_get_contents(resource_path('js/app.js')) : '';
        $combined = (string) $trafficRes->getContent() . "\n" . $appJs;
        $this->assertStringContainsString('serviceWorker', $combined);
        $this->assertMatchesRegularExpression('/indexedDB/i', $combined);

        $stages = ['BEFORE_UNLOAD', 'UNLOADING', 'GOODS_INSPECTION', 'RESEALING'];
        foreach ($stages as $idx => $stage) {
            $uploadRes = $this->post("/core/traffic/{$shipment->id}/inspection-photos", [
                'stage' => $stage,
                'old_seal_number' => 'OLD-SEAL-404',
                'seal_number' => 'NEW-SEAL-404',
                'caption' => "Behandle {$stage}",
                'photos' => [$this->makeFakeImageUpload("behandle_{$idx}.png")],
            ]);
            $this->assertNotSame(403, $uploadRes->getStatusCode(), "R-FLD must be authorized to upload behandle photo stage {$stage}.");
            $uploadRes->assertStatus(302);
        }

        $photos = InspectionPhoto::where('shipment_id', $shipment->id)->get();
        $this->assertCount(4, $photos);
        foreach ($photos as $photo) {
            Storage::disk('private')->assertExists($photo->file_path);
            Storage::disk('public')->assertMissing($photo->file_path);
            $this->get("/core/traffic/{$shipment->id}/inspection-photos/{$photo->id}")->assertStatus(200);
        }

        $shipment->refresh();
        $this->assertSame('OLD-SEAL-404', $shipment->old_seal_number);
        $this->assertSame('NEW-SEAL-404', $shipment->new_seal_number);

        // ---------------------------------------------------------------------
        // Step 3: R-TRF logs SPPB release, behandle cost (3.5M), Gate-Out (4 fields), Surat Jalan PDF, POD -> P19 includes behandle cost
        // ---------------------------------------------------------------------
        $this->actingAs($trfUser);
        $this->post("/core/traffic/{$shipment->id}/customs-responses", [
            'customs_channel' => 'MERAH',
            'spjm_received' => true,
            'sppb_received' => true,
        ])->assertStatus(302);
        $this->assertTrue((bool) $shipment->fresh()->sppb_received);

        $this->post("/core/traffic/{$shipment->id}/operation-costs", [
            'cost_category' => 'BHDL',
            'vendor_name' => 'PT TPS Behandle Priok',
            'amount' => 3500000,
            'cost_date' => now()->toDateString(),
        ])->assertStatus(302);

        $this->assertDatabaseHas('shipment_operation_costs', [
            'shipment_id' => $shipment->id,
            'cost_category' => 'BHDL',
            'amount' => 3500000,
        ]);

        $this->post("/core/traffic/{$shipment->id}/gate-out", [
            'truck_plate_number' => 'B 9404 FLD',
            'driver_name' => 'Heri Wibowo',
            'surat_jalan_number' => 'SJ-T404-0001',
        ])->assertStatus(302);

        $shipment->refresh();
        $this->assertSame('B 9404 FLD', $shipment->truck_plate_number);
        $this->assertSame('Heri Wibowo', $shipment->driver_name);
        $this->assertSame('SJ-T404-0001', $shipment->surat_jalan_number);
        $this->assertNotNull($shipment->gate_out_at);

        $sjPdf = $this->get("/print/shipments/{$shipment->id}/surat-jalan?download=1");
        $sjPdf->assertStatus(200);
        $this->assertStringContainsString('SJ-T404-0001', $this->parsePdfText((string) $sjPdf->getContent()));

        $this->post("/core/traffic/{$shipment->id}/deliver-pod", [
            'receiver_name' => 'Gudang Importir T404',
        ])->assertStatus(302);

        $invoice = ClientInvoice::where('shipment_id', $shipment->id)->firstOrFail();
        $lines = ClientInvoiceLine::where('invoice_id', $invoice->id)->get();
        $this->assertTrue(
            $lines->contains(fn ($l) => abs((float) $l->amount - 3500000.0) < 0.01),
            'P19 invoice must include actual Rp 3,500,000 behandle operation cost.'
        );
    }

    /**
     * @testdox T4-05: HRM UU PDP Biometric -> Leave Auto-Transfer -> Kasbon -> Payroll TER -> Dec Reconciliation -> Form 1721-A1 -> Purge
     */
    public function test_t4_05_hrm_uu_pdp_biometric_leave_transfer_kasbon_payroll_ter_1721a1_and_purge(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-06-10 07:45:00'));
        try {
        $this->seedRolesAndPermissions(true);
        $this->seedAccountingDefaults();

        $hrUser = $this->createUserWithRole('R-HR');
        $officerA = $this->createUserWithRole('R-DOC', ['name' => 'Officer A T4-05']);
        $officerB = $this->createUserWithRole('R-DOC', ['name' => 'Officer B T4-05']);

        $empA = $this->createEmployeeForUser($officerA, [
            'nik' => 'PATS-T405-A',
            'full_name' => 'Officer A T4-05',
            'team' => 'DOCUMENT',
            'base_salary' => 15000000,
            'tax_ptkp_status' => 'TK/0',
            'start_date' => '2025-01-01',
        ]);
        $this->createEmployeeForUser($officerB, [
            'nik' => 'PATS-T405-B',
            'full_name' => 'Officer B T4-05',
            'team' => 'DOCUMENT',
            'base_salary' => 10000000,
            'tax_ptkp_status' => 'TK/0',
            'start_date' => '2025-01-01',
        ]);

        // Verify base_salary encrypted at rest
        $rawSalary = DB::table('employees')->where('id', $empA->id)->value('base_salary');
        $this->assertIsString($rawSalary);
        $this->assertNotSame('15000000', $rawSalary);

        $location = WorkLocation::create([
            'name' => 'HQ Priok T405',
            'lat' => -6.2297,
            'lng' => 106.8294,
            'radius_m' => 500,
            'valid_from' => now()->subDay()->toDateString(),
            'is_active' => true,
        ]);

        $shipment = $this->createRealisticShipment(null, null, ['created_by_user_id' => $officerA->id]);
        $pic = ShipmentPic::updateOrCreate(
            ['shipment_id' => $shipment->id, 'process_code' => 'doc'],
            ['user_id' => $officerA->id, 'backup_id' => $officerB->id]
        );

        // ---------------------------------------------------------------------
        // Step 1: Officer A signs BiometricConsent, registers face (private disk), clocks in & out inside geofence
        // ---------------------------------------------------------------------
        $this->actingAs($officerA);
        $selfie = 'data:image/png;base64,' . base64_encode($this->makeFakePngBytes());
        $descriptor = array_fill(0, 128, 0.35);

        $this->post('/hrm/portal/face-register', [
            'consent_agreed' => '1',
            'face_photo' => $selfie,
            'face_descriptor' => json_encode($descriptor),
        ])->assertStatus(302);

        $empA->refresh();
        $this->assertStringStartsWith('biometrics/', (string) $empA->photo_url);
        Storage::disk('private')->assertExists($empA->photo_url);
        Storage::disk('public')->assertMissing($empA->photo_url);
        $this->assertDatabaseHas('biometric_consents', ['employee_id' => $empA->id, 'revoked_at' => null]);

        $this->post('/hrm/portal/clock-in', [
            'lat' => -6.2297,
            'lng' => 106.8294,
            'location_id' => $location->id,
            'face_photo' => $selfie,
            'face_descriptor' => json_encode($descriptor),
        ])->assertStatus(302);

        $this->post('/hrm/portal/clock-out', [
            'lat' => -6.2297,
            'lng' => 106.8294,
            'location_id' => $location->id,
            'face_photo' => $selfie,
            'face_descriptor' => json_encode($descriptor),
        ])->assertStatus(302);

        $this->assertSame(2, AttendanceLog::where('employee_id', $empA->id)->where('is_geofenced', true)->count());

        // ---------------------------------------------------------------------
        // Step 2: 3-day Leave -> R-HR approves -> LeaveBalance deducted & ShipmentPic transferred to Officer B (BR-06)
        // ---------------------------------------------------------------------
        $fromDate = now()->addDays(3)->toDateString();
        $toDate = now()->addDays(5)->toDateString(); // 3 calendar days
        $this->post('/hrm/portal/leaves', [
            'kind' => 'TAHUNAN',
            'from_date' => $fromDate,
            'to_date' => $toDate,
        ])->assertStatus(302);

        $leave = LeaveRequest::where('employee_id', $empA->id)->latest('created_at')->firstOrFail();

        // ---------------------------------------------------------------------
        // Step 3: Kasbon Rp 3,000,000 -> PENDING_APPROVAL -> R-HR approves ACTIVE
        // ---------------------------------------------------------------------
        $this->post('/hrm/portal/cash-advances', [
            'amount' => 3000000,
            'installments' => 3,
        ])->assertStatus(302);

        $kasbon = CashAdvance::where('employee_id', $empA->id)->firstOrFail();
        $this->assertSame('PENDING_APPROVAL', $kasbon->status);

        $this->actingAs($hrUser);
        $this->post("/hrm/leaves/{$leave->id}/approve")->assertStatus(302);
        $this->assertSame('APPROVED', $leave->fresh()->status);

        $balance = LeaveBalance::where('employee_id', $empA->id)
            ->where('year', (int) now()->addDays(3)->year)
            ->where('kind', 'TAHUNAN')
            ->firstOrFail();
        $this->assertEqualsWithDelta(9.0, (float) $balance->balance, 0.01);
        $this->assertSame($officerB->id, $pic->fresh()->user_id, 'BR-06 must transfer ShipmentPic to backup Officer B.');

        $this->post("/hrm/loans/{$kasbon->id}/approve")->assertStatus(302);
        $this->assertSame('ACTIVE', $kasbon->fresh()->status);

        // ---------------------------------------------------------------------
        // Step 4: Jan-Nov Payroll (TER + BPJS JP cap 11,086,300 + Kasbon deduction + balanced GL)
        // ---------------------------------------------------------------------
        $janNovPph = 0.0;
        for ($m = 1; $m <= 11; $m++) {
            $period = sprintf('2026-%02d', $m);
            $this->post('/hrm/payroll/generate', ['period' => $period])->assertStatus(302);
            $run = PayrollRun::where('period', $period)->firstOrFail();
            $this->post("/hrm/payroll/{$run->id}/approve")->assertStatus(302);
            $this->post("/hrm/payroll/{$run->id}/disburse")->assertStatus(302);

            $slip = Payslip::where('run_id', $run->id)->where('employee_id', $empA->id)->firstOrFail();
            if ($m === 1) {
                $jpLine = $slip->lines()->where('label', 'like', '%JP%')->where('kind', 'DEDUCTION')->first();
                $this->assertNotNull($jpLine);
                $this->assertEqualsWithDelta(110863.0, (float) $jpLine->amount, 0.01, 'BPJS JP must cap at Rp 11,086,300.');

                $pphLine = $slip->lines()->where('label', 'like', '%PPh 21%')->first();
                $this->assertNotNull($pphLine);
                $this->assertStringContainsString('TER ', $pphLine->label);
            }

            $pphLine = $slip->lines()->where('label', 'like', '%PPh 21%')->first();
            $janNovPph += $pphLine ? (float) $pphLine->amount : 0.0;
        }

        // Kasbon (3M / 3 installments) fully deducted across Jan-Mar
        $this->assertEqualsWithDelta(0.0, (float) $kasbon->fresh()->balance, 0.01);
        $this->assertAllJournalsBalanced();

        // ---------------------------------------------------------------------
        // Step 5: Dec 2026 Article 17 reconciliation + Form 1721-A1 PDF
        // ---------------------------------------------------------------------
        $this->post('/hrm/payroll/generate', ['period' => '2026-12'])->assertStatus(302);
        $decRun = PayrollRun::where('period', '2026-12')->firstOrFail();
        $decSlip = Payslip::where('run_id', $decRun->id)->where('employee_id', $empA->id)->firstOrFail();
        $decPphLine = $decSlip->lines()->where('label', 'like', '%PPh 21%')->first();

        // Independently precomputed Article 17 / PMK 168/2023 values for base=15M, DOCUMENT (+1.2M meal +0.8M transport +1.5M PPJK = 18.5M/mo -> 222M/yr):
        // Biaya Jabatan = min(5% * 222M = 11.1M, 6,000,000) = 6,000,000
        // BPJS JHT (2% * 15M * 12) = 3,600,000; BPJS JP (1% * min(15M, 11,086,300) * 12) = 1,330,356
        // Neto = 222,000,000 - 6,000,000 - 3,600,000 - 1,330,356 = 211,069,644
        // PKP = floor((211,069,644 - 54,000,000 TK/0) / 1000) * 1000 = 157,069,000
        // Article 17 Tax: 60M*5% (3,000,000) + 97,069,000*15% (14,560,350) = 17,560,350
        $formRes = $this->get("/print/employees/{$empA->id}/form-1721-a1?year=2026");
        $formRes->assertStatus(200);
        $recon = $formRes->viewData('reconciliation');
        $this->assertEqualsWithDelta(6000000.0, (float) $recon['biaya_jabatan'], 1.0);
        $this->assertEqualsWithDelta(157069000.0, (float) $recon['pkp'], 1.0);
        $this->assertEqualsWithDelta(17560350.0, (float) $recon['pph21_annual_owed'], 1.0);
        $this->assertEqualsWithDelta(
            17560350.0 - $janNovPph,
            $decPphLine ? (float) $decPphLine->amount : 0.0,
            100.0
        );

        $pdfRes = $this->get("/print/employees/{$empA->id}/form-1721-a1?year=2026&download=1");
        $pdfRes->assertStatus(200);
        $pdfText = $this->parsePdfText((string) $pdfRes->getContent());
        $this->assertStringContainsString('1721', $pdfText);
        $this->assertStringContainsString('PATS-T405-A', $pdfText);

        // ---------------------------------------------------------------------
        // Step 6: biometric:purge-expired purges ONLY >2-year expired records
        // ---------------------------------------------------------------------
        Storage::disk('private')->put('attendances/expired_old_t405.png', $this->makeFakePngBytes());
        Storage::disk('private')->put('attendances/recent_valid_t405.png', $this->makeFakePngBytes());

        $oldLog = AttendanceLog::create([
            'employee_id' => $empA->id,
            'kind' => 'CLOCK_IN',
            'at' => now()->subYears(3),
            'lat' => -6.2297,
            'lng' => 106.8294,
            'face_match' => 0.92,
            'valid' => true,
            'photo_url' => 'expired_old_t405.png',
        ]);
        $recentLog = AttendanceLog::create([
            'employee_id' => $empA->id,
            'kind' => 'CLOCK_IN',
            'at' => now()->subMonths(6),
            'lat' => -6.2297,
            'lng' => 106.8294,
            'face_match' => 0.95,
            'valid' => true,
            'photo_url' => 'recent_valid_t405.png',
        ]);

        $this->artisan('biometric:purge-expired')->assertExitCode(0);

        $this->assertNull($oldLog->fresh()->photo_url);
        $this->assertNull($oldLog->fresh()->face_match);
        Storage::disk('private')->assertMissing('attendances/expired_old_t405.png');

        $this->assertSame('recent_valid_t405.png', $recentLog->fresh()->photo_url);
        Storage::disk('private')->assertExists('attendances/recent_valid_t405.png');
        } finally {
            $this->travelBack();
        }
    }

    /**
     * @testdox T4-06: Omnichannel WhatsApp WABA -> Client Portal Self-Service -> Demurrage H-3/H-2/H-1 Escalation
     */
    public function test_t4_06_omnichannel_whatsapp_waba_client_portal_and_demurrage_escalation(): void
    {
        $this->seedRolesAndPermissions(true);
        $this->fakeMetaWaba();
        $this->fakeMailAndNotifications();
        $this->createCrmChannel();

        $mgrUser = $this->createUserWithRole('R-MGR', ['email' => 'mgr.t406@agungtrans.test']);
        $doUser = $this->createUserWithRole('R-DO', ['email' => 'do.t406@agungtrans.test']);
        $docUser = $this->createUserWithRole('R-DOC');
        $csUser = $this->createUserWithRole('R-CS');

        $client = $this->createEligibleClient(90, [
            'name' => 'PT PORTAL CLIENT T406',
            'phone' => '6281234567890',
            'email' => 'client.t406@e2e.test',
        ]);
        $shipment = $this->createRealisticShipment($client, null, [
            'nomor_bl_awb' => 'BL-T406-DEMURRAGE',
            'free_time_expired_at' => now()->addDays(2)->addHours(2),
            'status_do' => 'PENDING_REQUEST',
            'status_tahap' => 'DO_PROCESSING',
        ]);

        // ---------------------------------------------------------------------
        // Step 1: R-DOC generates 14-day portal_token
        // ---------------------------------------------------------------------
        $this->actingAs($docUser);
        $genRes = $this->postJson("/core/document/{$shipment->id}/generate-portal", [
            'duration_days' => 14,
        ]);
        $genRes->assertStatus(200)->assertJsonPath('success', true);
        $token = $shipment->fresh()->portal_token;
        $this->assertNotEmpty($token);

        // ---------------------------------------------------------------------
        // Step 2: Client sends signed Meta WABA webhook "Status {BL}" -> CrmConversation/CrmMessage + /portal/track/{token} reply
        // ---------------------------------------------------------------------
        auth()->logout();
        $this->postSignedMetaWebhook([
            'object' => 'whatsapp_business_account',
            'entry' => [
                [
                    'changes' => [
                        [
                            'value' => [
                                'contacts' => [['profile' => ['name' => 'PT Portal Client T406'], 'wa_id' => '6281234567890']],
                                'messages' => [[
                                    'from' => '6281234567890',
                                    'id' => 'wamid.t406.001',
                                    'text' => ['body' => 'Status BL-T406-DEMURRAGE'],
                                ]],
                            ],
                        ],
                    ],
                ],
            ],
        ])->assertStatus(200);

        $conversation = CrmConversation::latest('created_at')->firstOrFail();
        $this->assertGreaterThanOrEqual(1, CrmMessage::where('conversation_id', $conversation->id)->where('direction', 'INBOUND')->count());

        Http::assertSent(function ($req) use ($token) {
            $body = (string) ($req['text']['body'] ?? '');
            return str_contains($req->url(), 'graph.facebook.com')
                && str_contains($body, "/portal/track/{$token}");
        });

        // ---------------------------------------------------------------------
        // Step 3: Client opens /portal/track/{token}, uploads COO PDF to private disk, R-CS replies in /inbox
        // ---------------------------------------------------------------------
        $this->get("/portal/track/{$token}")->assertStatus(200)->assertSee($shipment->project_no);

        $cooPdf = $this->makeFakePdfUpload('coo_t406.pdf', 'CERTIFICATE OF ORIGIN FORM E BL-T406-DEMURRAGE');
        $this->post("/portal/track/{$token}/upload", [
            'document_type' => 'COO_FORME',
            'document_file' => $cooPdf,
        ])->assertStatus(302);

        $cooDoc = ShipmentDocument::where('shipment_id', $shipment->id)->where('jenis_dokumen', 'COO_FORME')->where('is_current', true)->firstOrFail();
        Storage::disk('private')->assertExists($cooDoc->file_path);
        Storage::disk('public')->assertMissing($cooDoc->file_path);

        $this->actingAs($csUser);
        $this->post('/inbox/whatsapp/send', [
            'conversation_id' => $conversation->id,
            'message' => 'Terima kasih, berkas COO sudah diterima Tim Dokumen kami.',
        ])->assertStatus(302);

        $this->assertDatabaseHas('crm_messages', [
            'conversation_id' => $conversation->id,
            'direction' => 'OUTBOUND',
            'sent_by' => 'USER',
        ]);

        // ---------------------------------------------------------------------
        // Step 4: Scheduler 07:30 WIB shipment:check-demurrage alerts & deduplicates re-runs
        // ---------------------------------------------------------------------
        $schedule = $this->app->make(Schedule::class);
        $event = collect($schedule->events())->first(fn ($e) => str_contains((string) $e->command, 'shipment:check-demurrage'));
        $this->assertNotNull($event);
        $this->assertSame('30 7 * * *', $event->expression);
        $this->assertSame('Asia/Jakarta', $event->timezone);

        $this->artisan('shipment:check-demurrage')->assertExitCode(0);

        $todoCountAfterFirstRun = Todo::where('shipment_id', $shipment->id)->count();
        $this->assertSame(1, $todoCountAfterFirstRun, 'H-2 demurrage check must create an escalation To-Do.');

        Http::assertSent(fn ($req) => str_contains($req->url(), 'graph.facebook.com') && str_contains($req->url(), '/messages'));
        $sentEmails = count(Mail::sent(Mailable::class)) + count(Mail::queued(Mailable::class));
        $this->assertGreaterThanOrEqual(1, $sentEmails, 'Demurrage escalation must send email alert.');

        // Re-run must deduplicate
        $this->artisan('shipment:check-demurrage')->assertExitCode(0);
        $this->assertSame(1, Todo::where('shipment_id', $shipment->id)->count(), 'Re-running demurrage check must deduplicate To-Do alerts.');
    }

    /**
     * @testdox T4-07: Accounting Period Lock -> Blocked Mutation -> Period Reopen -> Reversal Entry -> 10-Year Backup
     */
    public function test_t4_07_accounting_period_lock_reopen_reversal_and_10yr_backup(): void
    {
        $this->seedRolesAndPermissions(true);
        $this->seedAccountingDefaults();

        $finUser = $this->createUserWithRole('R-FIN');
        $ownUser = $this->createUserWithRole('R-OWN');
        $admUser = $this->createUserWithRole('R-ADM');

        // Travel into 2026-10 so reverseEntry() checks now() inside 2026-10
        $this->travelTo(Carbon::create(2026, 10, 25, 10, 0, 0, 'Asia/Jakarta'));

        $bcaCoaId = AccountingService::getCoaId('1-1130');
        $revCoaId = AccountingService::getCoaId('4-1100');

        // ---------------------------------------------------------------------
        // Step 1: R-FIN posts balanced manual journal in 2026-10 & closes period
        // ---------------------------------------------------------------------
        $this->actingAs($finUser);
        $this->post('/accounting/manual-entry', [
            'entry_date' => '2026-10-15',
            'memo' => 'Jurnal Pendapatan Jasa Oktober T407',
            'lines' => [
                ['account_id' => $bcaCoaId, 'debit' => 10000000, 'credit' => 0],
                ['account_id' => $revCoaId, 'debit' => 0, 'credit' => 10000000],
            ],
        ])->assertStatus(302);

        $manualEntry = JournalEntry::where('source_type', 'MANUAL')
            ->where('memo', 'Jurnal Pendapatan Jasa Oktober T407')
            ->firstOrFail();
        $this->assertJournalBalanced($manualEntry);

        $this->post('/accounting/close-period', [
            'name' => '2026-10',
            'start_date' => '2026-10-01',
            'end_date' => '2026-10-31',
            'closing_notes' => 'Tutup buku Oktober 2026 T4-07',
        ])->assertStatus(302);

        $period = AccountingPeriod::where('name', '2026-10')->firstOrFail();
        $this->assertTrue((bool) $period->is_closed);

        // ---------------------------------------------------------------------
        // Step 2: R-FIN blocked from posting manual entry or reversing inside locked 2026-10 (BR-12)
        // ---------------------------------------------------------------------
        $countWhileLocked = JournalEntry::count();

        $this->post('/accounting/manual-entry', [
            'entry_date' => '2026-10-20',
            'memo' => 'Blocked Locked Entry T407',
            'lines' => [
                ['account_id' => $bcaCoaId, 'debit' => 500000, 'credit' => 0],
                ['account_id' => $revCoaId, 'debit' => 0, 'credit' => 500000],
            ],
        ])->assertSessionHas('error');

        $this->post("/accounting/reverse/{$manualEntry->id}")->assertSessionHas('error');
        $this->assertSame($countWhileLocked, JournalEntry::count(), 'BR-12 must block manual entry and reversal in locked period.');

        // ---------------------------------------------------------------------
        // Step 3: R-OWN reopens 2026-10 (is_closed=false before deleting closing entry)
        // ---------------------------------------------------------------------
        $this->actingAs($ownUser);
        $this->post("/accounting/reopen-period/{$period->id}")->assertStatus(302);

        $this->assertFalse((bool) $period->fresh()->is_closed);
        $this->assertSame(0, JournalEntry::where('source_type', 'CLOSING_PERIOD')->count());

        // ---------------------------------------------------------------------
        // Step 4: R-FIN reverses original, posts corrective entry, checks real 3-1100 equity (no 850M fallback), re-closes
        // ---------------------------------------------------------------------
        $this->actingAs($finUser);
        $this->post("/accounting/reverse/{$manualEntry->id}")->assertStatus(302);
        $reversal = JournalEntry::where('source_type', 'REVERSAL')->where('source_id', $manualEntry->id)->firstOrFail();
        $this->assertJournalBalanced($reversal);

        $this->post('/accounting/manual-entry', [
            'entry_date' => '2026-10-26',
            'memo' => 'Koreksi Pendapatan Jasa Oktober T407',
            'lines' => [
                ['account_id' => $bcaCoaId, 'debit' => 12500000, 'credit' => 0],
                ['account_id' => $revCoaId, 'debit' => 0, 'credit' => 12500000],
            ],
        ])->assertStatus(302);

        // Verify Balance Sheet reports real COA 3-1100 equity (0 if no capital posted, never 850M fallback)
        ChartOfAccount::where('code', '3-1100')->delete();
        AccountingService::flushCoaCache();

        $bsRes = $this->get('/accounting?tab=balance_sheet');
        $bsRes->assertStatus(200);
        $this->assertEqualsWithDelta(0.0, (float) $bsRes->viewData('capitalPaid'), 0.01, 'Missing 3-1100 must yield 0 equity, never Rp 850,000,000 fallback.');
        $bsRes->assertDontSee('850.000.000');

        // Re-close 2026-10
        $this->post('/accounting/close-period', [
            'name' => '2026-10',
            'start_date' => '2026-10-01',
            'end_date' => '2026-10-31',
            'closing_notes' => 'Tutup ulang pasca koreksi',
        ])->assertStatus(302);
        $this->assertTrue((bool) AccountingPeriod::where('name', '2026-10')->latest('created_at')->firstOrFail()->is_closed);

        // ---------------------------------------------------------------------
        // Step 5: R-ADM executes backup:archive-10yr --type=all on Laravel 13
        // ---------------------------------------------------------------------
        $this->actingAs($admUser);
        $archiveBase = storage_path('app/backups/archive_10yr');
        $beforeFiles = $this->snapshotBackupFiles($archiveBase);
        $manifestPath = $archiveBase . '/manifest_retention_10yr.json';
        $manifestExistedBefore = file_exists($manifestPath);
        $manifestBackup = $manifestExistedBefore ? file_get_contents($manifestPath) : null;

        try {
            $this->artisan('backup:archive-10yr', ['--type' => 'all'])->assertExitCode(0);
            $this->assertFileExists($manifestPath);
            $manifest = json_decode((string) file_get_contents($manifestPath), true);
            $this->assertSame('VERIFIED_ACTIVE', $manifest[0]['status'] ?? null);
        } finally {
            $afterAll = $this->snapshotBackupFiles($archiveBase);
            foreach (array_diff($afterAll, $beforeFiles) as $created) {
                @unlink($created);
            }
            if ($manifestExistedBefore && $manifestBackup !== null) {
                @file_put_contents($manifestPath, $manifestBackup);
            }
        }
    }

    /**
     * @testdox T4-08: MCP AI Agent Autonomous Customs & Finance Orchestration (With Security & SoD Guardrails)
     */
    public function test_t4_08_mcp_ai_agent_autonomous_customs_and_finance_orchestration(): void
    {
        $this->seedRolesAndPermissions(true);
        $this->seedAccountingDefaults();

        $admUser = $this->createUserWithRole('R-ADM');
        $docUser = $this->createUserWithRole('R-DOC');
        $ownUser = $this->createUserWithRole('R-OWN');

        $this->seedHsCodeWithRegulation('8452.29.00', [
            'description' => 'Industrial Sewing Machine DDL-8700',
            'duty_bm' => 5.00,
            'duty_ppn' => 11.00,
            'duty_pph' => 2.50,
        ]);

        $client = $this->createEligibleClient(120, ['name' => 'PT MCP OTOMASI INDONESIA']);

        // ---------------------------------------------------------------------
        // Step 1: R-ADM issues scoped McpCredential tokens via /settings/integrations/mcp
        // ---------------------------------------------------------------------
        $this->actingAs($admUser);
        $this->get('/settings/integrations/mcp')->assertStatus(200);
        $this->post('/settings/integrations/mcp/tokens', [
            'name' => 'Admin Hub Verification Token',
            'provider_hint' => 'claude',
            'scope_roles' => ['shipment:*', 'customs:*'],
            'expires_in' => '30_days',
        ])->assertStatus(302)->assertSessionHas('plain_token');

        $agentAToken = $this->createMcpToken($docUser, ['shipment:*', 'customs:*', 'finance:*', 'governance:approve'], 'Agent A R-DOC');
        $agentBToken = $this->createMcpToken($ownUser, ['*'], 'Agent B R-OWN');

        // ---------------------------------------------------------------------
        // Step 2: Agent A fetches /api/mcp/tools, creates shipment (Surat Kuasa >= 30d), checks HS, generates declaration
        // ---------------------------------------------------------------------
        auth()->logout();
        $toolsRes = $this->withToken($agentAToken)->getJson('/api/mcp/tools');
        $toolsRes->assertStatus(200)->assertJsonStructure(['tools', 'server']);

        $createRes = $this->callMcpTool($agentAToken, 'shipment_create_project', [
            'client_id' => $client->id,
            'service_type' => 'IMPORT',
            'bl_awb_no' => 'BL-MCP-T408-01',
            'vessel_name' => 'MV COSCO MCP',
            'voyage_no' => 'V.408E',
            'pol' => 'CNSHA',
            'pod' => 'IDTPP',
            'containers' => $this->validContainerNumber('MSKU', '907032'),
            'total_gross_weight' => 4500,
        ], 't408-create');
        $createRes->assertStatus(200);
        $this->assertTrue((bool) ($createRes->json('result.structured_data.success') ?? false));

        $shipment = Shipment::where('nomor_bl_awb', 'BL-MCP-T408-01')->firstOrFail();

        $hsRes = $this->callMcpTool($agentAToken, 'customs_check_hs_code', [
            'query' => '8452.29.00',
            'direction' => 'IMPORT_BC20',
        ], 't408-hs');
        $hsRes->assertStatus(200);
        $this->assertTrue((bool) ($hsRes->json('result.structured_data.success') ?? false));

        $declRes = $this->callMcpTool($agentAToken, 'customs_generate_declaration', [
            'shipment_id' => $shipment->id,
            'type' => 'BC20',
        ], 't408-decl');
        $declRes->assertStatus(200);
        $this->assertTrue((bool) ($declRes->json('result.structured_data.success') ?? false));

        // ---------------------------------------------------------------------
        // Step 3: Agent A (R-DOC) attempts mcp_approve_action on Rp 15,000,000 VendorBill -> blocked 403
        // ---------------------------------------------------------------------
        $bill = VendorBill::create([
            'vendor_type' => 'TRUCKING',
            'shipment_id' => $shipment->id,
            'ref_no' => 'VB-MCP-T408-15M',
            'amount' => 15000000,
            'due_date' => now()->addDays(7)->toDateString(),
            'status' => 'PENDING',
        ]);
        Approval::create([
            'object_type' => VendorBill::class,
            'object_id' => $bill->id,
            'step' => 1,
            'approver_role' => 'R-OWN',
            'status' => 'PENDING',
            'reason' => 'AP > 10jt wajib R-OWN',
        ]);

        $blockedRes = $this->callMcpTool($agentAToken, 'mcp_approve_action', [
            'target_type' => 'VENDOR_BILL',
            'target_id' => $bill->id,
            'decision' => 'APPROVE',
        ], 't408-block');
        $blockedRes->assertStatus(403);
        $this->assertSame('PENDING', $bill->fresh()->status);

        // ---------------------------------------------------------------------
        // Step 4: Agent B (R-OWN) executes mcp_approve_action -> APPROVED + balanced GL
        // ---------------------------------------------------------------------
        $approveRes = $this->callMcpTool($agentBToken, 'mcp_approve_action', [
            'target_type' => 'vendor_bill',
            'target_id' => $bill->id,
            'decision' => 'APPROVE',
            'notes' => 'Approved by Agent B (R-OWN)',
        ], 't408-approve');
        $approveRes->assertStatus(200);
        $this->assertTrue((bool) ($approveRes->json('result.structured_data.success') ?? false));
        $this->assertSame('APPROVED', $bill->fresh()->status);

        $apJournal = JournalEntry::where('source_type', 'VENDOR_BILL')->where('source_id', $bill->id)->first();
        $this->assertNotNull($apJournal);
        $this->assertJournalBalanced($apJournal);

        // ---------------------------------------------------------------------
        // Step 5: Agent B (R-OWN / authorized finance actor) calls finance_manage_invoice -> 1.1% PPN (PMK 71/2022)
        // ---------------------------------------------------------------------
        $invRes = $this->callMcpTool($agentBToken, 'finance_manage_invoice', [
            'action' => 'create',
            'shipment_id' => $shipment->id,
            'jasa_ppjk_idr' => 10000000,
            'talangan_pabean_idr' => 0,
            'biaya_trucking_idr' => 0,
        ], 't408-inv');
        $invRes->assertStatus(200);
        $this->assertTrue((bool) ($invRes->json('result.structured_data.success') ?? false));

        $invoice = ClientInvoice::where('shipment_id', $shipment->id)->firstOrFail();
        $this->assertEqualsWithDelta(110000.0, (float) $invoice->ppn_jasa_idr, 0.01, 'MCP finance_manage_invoice must compute 1.1% PPN (110,000), not 11%.');
        $this->assertEqualsWithDelta(10110000.0, (float) $invoice->total_tagihan_idr, 0.01);
    }
}

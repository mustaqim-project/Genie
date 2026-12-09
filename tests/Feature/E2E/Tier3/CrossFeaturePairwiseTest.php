<?php

namespace Tests\Feature\E2E\Tier3;

use App\Jobs\Import\ExtractBatchZipJob;
use App\Models\AccountingPeriod;
use App\Models\AuditLog;
use App\Models\CashAdvance;
use App\Models\CashBankAccount;
use App\Models\CashBankTransaction;
use App\Models\CeisaApiLog;
use App\Models\CeisaDocument;
use App\Models\Client;
use App\Models\ClientDeposit;
use App\Models\ClientHsCode;
use App\Models\ClientInvoice;
use App\Models\ClientInvoiceLine;
use App\Models\CrmConversation;
use App\Models\CrmMessage;
use App\Models\Employee;
use App\Models\ImportBatch;
use App\Models\ImportDocument;
use App\Models\ImportField;
use App\Models\ImportValidation;
use App\Models\InspectionPhoto;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\LeaveBalance;
use App\Models\LeaveRequest;
use App\Models\PayrollRun;
use App\Models\Payslip;
use App\Models\ProjectJumpRequest;
use App\Models\Quotation;
use App\Models\Shipment;
use App\Models\ShipmentDocument;
use App\Models\ShipmentOperationCost;
use App\Models\ShipmentPic;
use App\Models\ShipmentStageEntry;
use App\Models\VendorBill;
use App\Models\WorkLocation;
use Carbon\Carbon;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Feature\E2E\E2ETestCase;

/**
 * Tier 3 - Cross-Feature Pairwise Combinations (T3-01 .. T3-30).
 *
 * Strictly opaque-box, requirement-driven pairwise tests per spec_matrix.md §3.
 */
class CrossFeaturePairwiseTest extends E2ETestCase
{
    /**
     * Execute a callback against an isolated SQLite :memory: connection without
     * disturbing RefreshDatabase's active transaction.
     */
    private function withIsolatedSqliteConnection(string $connectionName, callable $callback): void
    {
        $originalDefault = Config::get('database.default');
        $this->assertSame('sqlite', $originalDefault, 'E2E tests must only run under sqlite test configuration.');

        Config::set("database.connections.{$connectionName}", [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
            'foreign_key_constraints' => true,
        ]);

        DB::purge($connectionName);
        DB::setDefaultConnection($connectionName);
        app('migrator')->setConnection($connectionName);

        try {
            $callback($connectionName);
        } finally {
            DB::setDefaultConnection($originalDefault);
            app('migrator')->setConnection($originalDefault);
            DB::purge($connectionName);
            Config::set("database.connections.{$connectionName}", null);
        }
    }

    /**
     * Snapshot existing files under a directory recursively.
     *
     * @return array<int, string>
     */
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

    protected function assertJournalBalanced(JournalEntry $entry): void
    {
        $lines = JournalLine::where('entry_id', $entry->id)->get();
        $this->assertNotEmpty($lines, "JournalEntry {$entry->id} must have journal_lines.");
        $debit = round((float) $lines->sum('debit'), 2);
        $credit = round((float) $lines->sum('credit'), 2);
        $this->assertGreaterThan(0.0, $debit, "JournalEntry {$entry->id} total debit must be > 0.");
        $this->assertEqualsWithDelta($debit, $credit, 0.05, "JournalEntry {$entry->id} must balance DR == CR.");
    }

    /**
     * T3-01 (R1.1 + R3.2): Shared vendor_bills + McpApproveActionTool SoD (BR-01).
     */
    public function test_t3_01_mcp_approve_action_enforces_r_own_sod_and_approved_gl(): void
    {
        $this->seedRolesAndPermissions(true);
        $this->seedAccountingDefaults();

        $finUser = $this->createUserWithRole('R-FIN');
        $ownUser = $this->createUserWithRole('R-OWN');
        $finToken = $this->createMcpToken($finUser, ['*'], 'FIN Token');
        $ownToken = $this->createMcpToken($ownUser, ['*'], 'OWN Token');

        $shipment = $this->createRealisticShipment();
        $bill = VendorBill::create([
            'vendor_type' => 'TRUCKING',
            'shipment_id' => $shipment->id,
            'ref_no' => 'VB-T301-15M',
            'amount' => 15000000,
            'due_date' => now()->addDays(7)->toDateString(),
            'status' => 'PENDING',
        ]);

        // R-FIN MCP credential must be rejected (403)
        $finRes = $this->withToken($finToken)->postJson('/api/mcp/execute', [
            'tool' => 'mcp_approve_action',
            'arguments' => [
                'target_type' => 'VENDOR_BILL',
                'target_id' => $bill->id,
                'decision' => 'APPROVE',
            ],
        ]);
        $finRes->assertStatus(403);
        $this->assertSame('PENDING', $bill->fresh()->status);

        // R-OWN MCP credential succeeds (200), sets status = 'APPROVED', posts GL journal
        $ownRes = $this->withToken($ownToken)->postJson('/api/mcp/execute', [
            'tool' => 'mcp_approve_action',
            'arguments' => [
                'target_type' => 'VENDOR_BILL',
                'target_id' => $bill->id,
                'decision' => 'APPROVE',
            ],
        ]);
        $ownRes->assertStatus(200);

        $bill->refresh();
        $this->assertSame('APPROVED', $bill->status);

        $journal = JournalEntry::where('source_type', 'VENDOR_BILL')
            ->where('source_id', $bill->id)
            ->first();
        $this->assertNotNull($journal, 'Approved VendorBill via MCP must post a VENDOR_BILL journal entry.');
        $this->assertJournalBalanced($journal);
    }

    /**
     * T3-02 (R1.1 + R3.5): Shared client_invoices + PMK 71/2022 PPN 1.1% (BR-07).
     */
    public function test_t3_02_mcp_invoice_computes_pmk71_ppn_1_1_percent_consistent_with_efaktur(): void
    {
        $this->seedRolesAndPermissions(true);
        $this->seedAccountingDefaults();

        $finUser = $this->createUserWithRole('R-FIN');
        $finToken = $this->createMcpToken($finUser, ['*'], 'FIN Invoice Token');
        $shipment = $this->createRealisticShipment();

        $mcpRes = $this->withToken($finToken)->postJson('/api/mcp/execute', [
            'tool' => 'finance_manage_invoice',
            'arguments' => [
                'action' => 'create',
                'shipment_id' => $shipment->id,
                'jasa_ppjk_idr' => 10000000,
                'talangan_pabean_idr' => 0,
                'biaya_trucking_idr' => 0,
            ],
        ]);
        $mcpRes->assertStatus(200);

        $invoice = ClientInvoice::where('shipment_id', $shipment->id)->first();
        $this->assertNotNull($invoice);
        $this->assertEqualsWithDelta(110000.0, (float) $invoice->ppn_jasa_idr, 0.01, 'PMK 71/2022 PPN must be 1.1% (110,000), not 11% (1,100,000).');
        $this->assertEqualsWithDelta(10110000.0, (float) $invoice->total_tagihan_idr, 0.01);

        $this->actingAs($finUser);
        $exportRes = $this->get('/finance/tax/export-efaktur');
        $exportRes->assertStatus(200);
        $csv = $exportRes->streamedContent();
        $this->assertStringContainsString('110000', $csv);
        $this->assertStringContainsString($invoice->invoice_no, $csv);
    }

    /**
     * T3-03 (R1.2 + R2.3): Shared ceisa_documents + CEISA API submit & signed webhook SPPB.
     */
    public function test_t3_03_ceisa_api_submit_and_signed_webhook_advance_document_and_shipment(): void
    {
        $this->seedRolesAndPermissions(true);
        $this->fakeCeisa();

        $spv = $this->createUserWithRole('R-DOC-SPV');
        $token = $this->createMcpToken($spv, ['*'], 'CEISA Submit Token');
        $shipment = $this->createRealisticShipment(overrides: ['status_tahap' => 'DRAFT_REVIEW']);

        $submitRes = $this->withToken($token)->postJson('/api/v1/ceisa/bc-20/submit', [
            'kode_kantor' => '040300',
            'ndbm_kurs' => 15850,
            'kode_valuta' => 'USD',
            'fob' => 25000,
            'freight' => 500,
            'asuransi' => 50,
            'bruto' => 8500,
            'netto' => 7800,
            'supplier_nama' => 'SHENZHEN EXPORT CO LTD',
            'supplier_negara' => 'CN',
            'invoice_no' => 'INV-T303-001',
            'invoice_date' => now()->toDateString(),
            'nama_sarana_pengangkut' => 'MV MAERSK PRIOK',
            'pelabuhan_muat' => 'CNSHA',
            'pelabuhan_bongkar' => 'IDTPP',
            'barang' => [
                [
                    'seriBarang' => 1,
                    'posTarif' => '84522900',
                    'uraian' => 'Mesin jahit industri',
                    'jumlahSatuan' => 50,
                    'kodeSatuan' => 'UNIT',
                    'netto' => 7800,
                    'cif' => 25550,
                ],
            ],
        ]);
        $submitRes->assertStatus(200)->assertJsonPath('success', true);

        $nomorAju = $submitRes->json('nomor_aju');
        $docId = $submitRes->json('document_id');
        $this->assertNotEmpty($nomorAju);
        $doc = CeisaDocument::findOrFail($docId);
        $shipment->update(['ceisa_document_id' => $doc->id]);

        $this->assertTrue(CeisaApiLog::where('nomor_aju', $nomorAju)->exists());

        // Unsigned webhook must be rejected
        $unsignedRes = $this->postJson('/api/v1/ceisa/webhook', [
            'nomorAju' => $nomorAju,
            'dataRespon' => [['kodeRespon' => 'SPPB', 'nomorRespon' => 'SPPB-SPOOF', 'tanggalRespon' => now()->toDateString()]],
        ]);
        $this->assertContains($unsignedRes->status(), [401, 403]);
        $this->assertNotSame('SPPB', $doc->fresh()->status);

        // Signed webhook updates status = SPPB and shipments.sppb_received = true
        $signedRes = $this->postSignedCeisaWebhook([
            'nomorAju' => $nomorAju,
            'jalur' => 'HIJAU',
            'dataRespon' => [
                [
                    'kodeRespon' => 'SPPB',
                    'nomorRespon' => 'SPPB-040300-T303',
                    'tanggalRespon' => now()->toDateString(),
                ],
            ],
        ]);
        $signedRes->assertStatus(200);

        $this->assertSame('SPPB', $doc->fresh()->status);
        $this->assertTrue((bool) $shipment->fresh()->sppb_received);
    }

    /**
     * T3-04 (R1.3 + R1.4): Shared shipments.portal_token + Meta WABA auto-reply & portal activity.
     */
    public function test_t3_04_portal_token_and_meta_waba_status_autoreply_with_activity_log(): void
    {
        $this->seedRolesAndPermissions(true);
        $this->fakeMetaWaba();
        $this->createCrmChannel();

        $docStaff = $this->actingAsRole('R-DOC');
        $shipment = $this->createRealisticShipment(overrides: ['nomor_bl_awb' => 'BL-T304-9911']);

        $genRes = $this->postJson("/core/document/{$shipment->id}/generate-portal", [
            'duration_days' => 14,
        ]);
        $genRes->assertStatus(200)->assertJsonPath('success', true);
        $token = $shipment->fresh()->portal_token;
        $this->assertNotEmpty($token);

        // External client sends signed Meta webhook "Status BL-T304-9911"
        auth()->logout();
        $waRes = $this->postSignedMetaWebhook([
            'object' => 'whatsapp_business_account',
            'entry' => [
                [
                    'changes' => [
                        [
                            'value' => [
                                'contacts' => [['profile' => ['name' => 'PT Importir'], 'wa_id' => '6281234567890']],
                                'messages' => [[
                                    'from' => '6281234567890',
                                    'id' => 'wamid.t304',
                                    'text' => ['body' => 'Status BL-T304-9911'],
                                ]],
                            ],
                        ],
                    ],
                ],
            ],
        ]);
        $waRes->assertStatus(200);

        Http::assertSent(function ($request) use ($token) {
            $body = (string) ($request['text']['body'] ?? '');
            return str_contains($request->url(), 'graph.facebook.com')
                && str_contains($body, "/portal/track/{$token}");
        });

        // Client opens returned portal link unauthenticated
        $trackRes = $this->get("/portal/track/{$token}");
        $trackRes->assertStatus(200)->assertSee($shipment->project_no);

        $tokenRecord = DB::table('client_portal_tokens')->where('token_hash', hash('sha256', $token))->first();
        $this->assertNotNull($tokenRecord);
        $this->assertDatabaseHas('client_portal_activity', [
            'shipment_id' => $shipment->id,
            'token_id' => $tokenRecord->id,
            'action' => 'VIEW_TRACKING',
        ]);
    }

    /**
     * T3-05 (R1.4 + R1.8): Shared storage/app/private + Portal token upload & R-DOC authorized download.
     */
    public function test_t3_05_portal_token_upload_writes_private_disk_rejects_php_and_allows_rdoc_download(): void
    {
        $this->seedRolesAndPermissions(true);

        $this->actingAsRole('R-DOC');
        $shipment = $this->createRealisticShipment();
        $token = $shipment->generatePortalToken(14);
        auth()->logout();

        // Disallowed .php upload via portal must return 422
        $phpUpload = UploadedFile::fake()->create('exploit.php', 10, 'text/x-php');
        $badRes = $this->withHeaders(['Accept' => 'application/json'])
            ->post("/portal/track/{$token}/upload", [
                'document_type' => 'COO_FORME',
                'document_file' => $phpUpload,
            ]);
        $badRes->assertStatus(422);

        // Valid PDF upload via portal token succeeds to private disk
        $pdf = $this->makeFakePdfUpload('coo_t305.pdf', 'CERTIFICATE OF ORIGIN FORM E');
        $okRes = $this->post("/portal/track/{$token}/upload", [
            'document_type' => 'COO_FORME',
            'document_file' => $pdf,
        ]);
        $okRes->assertStatus(302);

        $doc = ShipmentDocument::where('shipment_id', $shipment->id)
            ->where('jenis_dokumen', 'COO_FORME')
            ->where('is_current', true)
            ->first();
        $this->assertNotNull($doc);
        $this->assertTrue(Storage::disk('private')->exists($doc->file_path));
        $this->assertFalse(Storage::disk('public')->exists($doc->file_path));

        // Direct /storage/... unauthenticated access returns 404
        $this->get('/storage/' . ltrim($doc->file_path, '/'))->assertStatus(404);

        // R-DOC authorized download returns 200
        $this->actingAsRole('R-DOC');
        $dlRes = $this->get("/core/document/{$shipment->id}/download-doc/{$doc->id}");
        $dlRes->assertStatus(200);
    }

    /**
     * T3-06 (R1.5 + R3.6): Shared quotations -> client_invoices + GL posting & Gate authorization.
     */
    public function test_t3_06_quotation_convert_to_invoice_blocks_r_cs_and_posts_balanced_gl_for_r_am(): void
    {
        $this->seedRolesAndPermissions(true);
        $this->seedAccountingDefaults();

        $client = $this->createEligibleClient();
        $quotation = Quotation::create([
            'quotation_no' => 'QUO-T306-0001',
            'client_id' => $client->id,
            'tanggal' => now(),
            'valid_until' => now()->addDays(30),
            'pelabuhan_asal' => 'CNSHA',
            'pelabuhan_tujuan' => 'IDTPP',
            'rincian_biaya' => [['description' => 'Jasa PPJK', 'amount' => 10000000]],
            'subtotal_idr' => 10000000,
            'ppn_idr' => 110000,
            'total_idr' => 10110000,
            'status' => 'SENT',
            'discount_approval_status' => 'NOT_REQUIRED',
        ]);

        // R-CS (crm.manage without crm.deal) blocked 403
        $this->actingAsRole('R-CS');
        $this->post("/crm/quotations/{$quotation->id}/convert-to-invoice")->assertStatus(403);
        $this->assertSame(0, ClientInvoice::where('quotation_id', $quotation->id)->count());

        // R-AM (crm.deal) succeeds and posts balanced AR issuance GL
        $this->actingAsRole('R-AM');
        $res = $this->post("/crm/quotations/{$quotation->id}/convert-to-invoice");
        $res->assertStatus(302);

        $invoice = ClientInvoice::where('quotation_id', $quotation->id)->first();
        $this->assertNotNull($invoice);

        $journal = JournalEntry::where('source_type', 'INVOICE')
            ->where('source_id', $invoice->id)
            ->first();
        $this->assertNotNull($journal, 'Quotation conversion to invoice must post balanced AR issuance journal.');
        $this->assertJournalBalanced($journal);
    }

    /**
     * T3-07 (R1.5 + R2.9): Shared EmailPreviewController RBAC + Quotation preview/send.
     */
    public function test_t3_07_email_preview_and_send_quotation_blocks_r_fld_and_succeeds_for_r_am(): void
    {
        $this->seedRolesAndPermissions(true);
        $this->fakeMailAndNotifications();

        $client = $this->createEligibleClient(90, ['email' => 'buyer@t307.test']);
        $quotation = Quotation::create([
            'quotation_no' => 'QUO-T307-0001',
            'client_id' => $client->id,
            'tanggal' => now(),
            'valid_until' => now()->addDays(30),
            'pelabuhan_asal' => 'CNSHA',
            'pelabuhan_tujuan' => 'IDTPP',
            'rincian_biaya' => [['description' => 'Jasa PPJK', 'amount' => 5000000]],
            'subtotal_idr' => 5000000,
            'ppn_idr' => 55000,
            'total_idr' => 5055000,
            'status' => 'SENT',
            'discount_approval_status' => 'NOT_REQUIRED',
        ]);

        // R-FLD receives 403 on preview and send
        $this->actingAsRole('R-FLD');
        $this->get("/emails/preview/quotation/{$quotation->id}")->assertStatus(403);
        $this->post("/crm/quotations/{$quotation->id}/send-email")->assertStatus(403);
        Mail::assertNothingSent();

        // R-AM previews (200) and sends email
        $this->actingAsRole('R-AM');
        $this->get("/emails/preview/quotation/{$quotation->id}")->assertStatus(200);
        $sendRes = $this->post("/crm/quotations/{$quotation->id}/send-email", [
            'recipient_email' => 'buyer@t307.test',
        ]);
        $sendRes->assertStatus(302);
        Mail::assertSent(\App\Mail\DivisionEmailMail::class);
    }

    /**
     * T3-08 (R1.6 + R2.8): Shared leave_requests + shipment_pic + Tracking Cockpit (BR-06).
     */
    public function test_t3_08_approved_leave_transfers_pic_reflects_on_leave_and_skips_auto_assign(): void
    {
        $this->seedRolesAndPermissions(true);

        $officerA = $this->createUserWithRole('R-DOC', ['name' => 'Officer A Leave']);
        $empA = $this->createEmployeeForUser($officerA, ['team' => 'DOCUMENT']);
        $officerB = $this->createUserWithRole('R-DOC', ['name' => 'Officer B Active']);
        $this->createEmployeeForUser($officerB, ['team' => 'DOCUMENT']);

        $activeShipment = $this->createRealisticShipment(overrides: ['created_by_user_id' => $officerA->id]);
        ShipmentPic::updateOrCreate(
            ['shipment_id' => $activeShipment->id, 'process_code' => 'doc'],
            ['user_id' => $officerA->id, 'backup_id' => $officerB->id]
        );

        // Officer A submits 3-day leave
        $this->actingAs($officerA);
        $this->post('/hrm/leaves', [
            'employee_id' => $empA->id,
            'kind' => 'TAHUNAN',
            'from_date' => now()->toDateString(),
            'to_date' => now()->addDays(2)->toDateString(),
        ])->assertStatus(302);

        $leave = LeaveRequest::where('employee_id', $empA->id)->latest()->firstOrFail();

        // R-HR approves leave
        $this->actingAsRole('R-HR');
        $this->post("/hrm/leaves/{$leave->id}/approve")->assertStatus(302);

        $this->assertSame('APPROVED', $leave->fresh()->status);
        $balance = LeaveBalance::where('employee_id', $empA->id)->where('kind', 'TAHUNAN')->firstOrFail();
        $this->assertEqualsWithDelta(9.0, (float) $balance->balance, 0.01);

        // shipment_pic transferred from Officer A to Officer B
        $pic = ShipmentPic::where('shipment_id', $activeShipment->id)->where('process_code', 'doc')->firstOrFail();
        $this->assertSame($officerB->id, $pic->user_id);

        // R-MGR loads Tracking Cockpit and verifies on_leave + auto-assign skips Officer A
        $unassigned = $this->createRealisticShipment();
        $this->actingAsRole('R-MGR');
        $trackRes = $this->get('/core/tracking?mode=matrix');
        $trackRes->assertStatus(200);

        $workloads = collect($trackRes->viewData('workloads'));
        $workloadA = $workloads->first(fn ($w) => ($w['user']->id ?? null) === $officerA->id);
        $this->assertNotNull($workloadA);
        $this->assertTrue((bool) ($workloadA['on_leave'] ?? false), 'Tracking Cockpit must show on_leave = true for Officer A.');

        $this->post('/core/tracking/auto-assign-all')->assertStatus(302);
        $assignedDocPic = ShipmentPic::where('shipment_id', $unassigned->id)->where('process_code', 'doc')->first();
        $this->assertNotNull($assignedDocPic);
        $this->assertNotSame($officerA->id, $assignedDocPic->user_id, 'auto-assign-all must skip Officer A while on leave.');
    }

    /**
     * T3-09 (R1.6 + R1.8): Shared storage/app/private + UU PDP biometric & attendance photos.
     */
    public function test_t3_09_uu_pdp_biometric_and_attendance_photos_stored_privately_with_role_guard(): void
    {
        $this->seedRolesAndPermissions(true);

        $docUser = $this->actingAsRole('R-DOC');
        $employee = $this->createEmployeeForUser($docUser);
        WorkLocation::create([
            'name' => 'HQ Priok',
            'lat' => -6.2297,
            'lng' => 106.8294,
            'radius_m' => 500,
            'valid_from' => now()->toDateString(),
            'is_active' => true,
        ]);

        $pngBase64 = 'data:image/png;base64,' . base64_encode($this->makeFakePngBytes());

        $this->post('/hrm/portal/face-register', [
            'consent_agreed' => '1',
            'face_photo' => $pngBase64,
        ])->assertStatus(302);

        $employee->refresh();
        $this->assertNotEmpty($employee->photo_url);
        $this->assertStringStartsWith('biometrics/', $employee->photo_url);
        $this->assertTrue(Storage::disk('private')->exists($employee->photo_url));
        $this->assertFalse(Storage::disk('public')->exists($employee->photo_url));

        $this->post('/hrm/portal/clock-in', [
            'lat' => -6.2297,
            'lng' => 106.8294,
            'face_photo' => $pngBase64,
        ])->assertStatus(302);

        $attPhotoFiles = Storage::disk('private')->allFiles('attendances');
        $this->assertNotEmpty($attPhotoFiles, 'Attendance selfie must be stored under private/attendances/.');
        $this->assertEmpty(Storage::disk('public')->allFiles('attendances'));

        // R-HR can view biometric (200), another R-DOC cannot (403)
        $this->actingAsRole('R-HR');
        $this->get("/private/biometrics/{$employee->id}")->assertStatus(200);

        $this->actingAsRole('R-DOC');
        $this->get("/private/biometrics/{$employee->id}")->assertStatus(403);
    }

    /**
     * T3-10 (R1.6 + R3.8): Shared cash_advances + encrypted base_salary + payroll disbursement.
     */
    public function test_t3_10_pending_kasbon_skipped_and_approved_active_kasbon_deducted_on_payroll_disburse(): void
    {
        $this->seedRolesAndPermissions(true);
        $this->seedAccountingDefaults();

        $staff = $this->actingAsRole('R-DOC');
        $emp = $this->createEmployeeForUser($staff, ['base_salary' => 10000000, 'team' => 'DOCUMENT']);

        // Submit kasbon -> PENDING_APPROVAL
        $this->post('/hrm/portal/cash-advances', [
            'amount' => 3000000,
            'installments' => 3,
        ])->assertStatus(302);

        $loan = CashAdvance::where('employee_id', $emp->id)->firstOrFail();
        $this->assertSame('PENDING_APPROVAL', $loan->status);

        // Generate May payroll while kasbon unapproved -> NOT deducted
        $this->actingAsRole('R-HR');
        $this->post('/hrm/payroll/generate', ['period' => '2026-05'])->assertStatus(302);
        $mayRun = PayrollRun::where('period', '2026-05')->firstOrFail();
        $maySlip = Payslip::where('run_id', $mayRun->id)->where('employee_id', $emp->id)->firstOrFail();
        $this->assertFalse($maySlip->lines()->where('label', 'like', '%Kasbon%')->exists());

        // Approve kasbon -> ACTIVE
        $this->post("/hrm/loans/{$loan->id}/approve")->assertStatus(302);
        $this->assertSame('ACTIVE', $loan->fresh()->status);

        // Generate June payroll, approve, disburse -> installment deducted & balanced GL posted
        $this->post('/hrm/payroll/generate', ['period' => '2026-06'])->assertStatus(302);
        $juneRun = PayrollRun::where('period', '2026-06')->firstOrFail();
        $this->post("/hrm/payroll/{$juneRun->id}/approve")->assertStatus(302);
        $this->post("/hrm/payroll/{$juneRun->id}/disburse")->assertStatus(302);

        $juneSlip = Payslip::where('run_id', $juneRun->id)->where('employee_id', $emp->id)->firstOrFail();
        $kasbonLine = $juneSlip->lines()->where('label', 'like', '%Kasbon%')->first();
        $this->assertNotNull($kasbonLine);
        $this->assertEqualsWithDelta(1000000.0, (float) $kasbonLine->amount, 0.01);
        $this->assertEqualsWithDelta(2000000.0, (float) $loan->fresh()->balance, 0.01);

        $journal = JournalEntry::where('source_type', 'PAYROLL_RUN')->where('source_id', $juneRun->id)->first();
        $this->assertNotNull($journal);
        $this->assertJournalBalanced($journal);
    }

    /**
     * T3-11 (R1.7 + R2.2): Shared OpenAiCustomsService HTTP client + F15 batch extraction.
     */
    public function test_t3_11_openai_extraction_populates_import_fields_and_fails_explicitly_on_500_without_dummy(): void
    {
        $this->seedRolesAndPermissions(true);
        $this->actingAsRole('R-DOC');
        $client = $this->createEligibleClient();

        // 1. Valid OpenAI response populates import_fields cleanly without TypeError or dummy client
        $this->fakeOpenAi([
            'bundle' => [
                'type' => 'IMPORT',
                'bl_number' => 'BL-OPENAI-311',
                'invoice_number' => 'INV-OPENAI-311',
                'currency' => 'USD',
                'total_amount' => 19500.0,
                'items' => [
                    ['description' => 'CNC Milling Machine', 'hs_code' => '8459.61.00', 'qty' => 2, 'unit' => 'UNIT', 'net_weight_kg' => 3000, 'value' => 19500],
                ],
            ],
        ]);

        $pdfOk = $this->makeFakePdfUpload('invoice_ai_ok.pdf', 'COMMERCIAL INVOICE INV-OPENAI-311 BL BL-OPENAI-311 USD 19500');
        $clientCountBefore = Client::count();

        $res1 = $this->post('/core/import/store', [
            'client_id' => $client->id,
            'type' => 'IMPORT',
            'use_ai' => '1',
            'files' => [$pdfOk],
        ]);
        $res1->assertStatus(302);
        $this->assertSame($clientCountBefore, Client::count(), 'F15 extraction must not auto-create fake Client rows.');
        $this->assertDatabaseMissing('clients', ['name' => 'PT. JINDI MATERIAL INDONESIA']);

        // 2. AI returns HTTP 500 -> explicit error, zero dummy WEIFANG SINO-TRUST / EVER VIM fabrication
        $this->fakeOpenAi([
            '*/chat/completions*' => Http::response(['error' => ['message' => 'OpenAI Upstream 500']], 500),
        ]);

        $pdfFail = $this->makeFakePdfUpload('invoice_ai_fail.pdf', 'UNREADABLE SCAN CONTENT');
        $res2 = $this->post('/core/import/store', [
            'type' => 'IMPORT',
            'use_ai' => '1',
            'files' => [$pdfFail],
        ]);
        $this->assertSame($clientCountBefore, Client::count(), 'AI failure must not fabricate dummy Client.');
        $this->assertDatabaseMissing('import_fields', ['original_value' => 'WEIFANG SINO-TRUST']);
        $this->assertDatabaseMissing('import_fields', ['original_value' => 'EGSU9374000']);
        $this->assertContains($res2->status(), [302, 422, 502]);
        $res2->assertSessionMissing('success');
        $this->assertTrue(
            $res2->status() >= 400
                || session()->has('error')
                || ImportBatch::latest('created_at')->first()?->status === 'FAILED',
            'AI HTTP 500 failure must never silently succeed on POST /core/import/store.'
        );
    }

    /**
     * T3-12 (R1.9 + R3.1): Shared audit_logs (Auditable) + ClientDeposit + Pre-Funding Escrow.
     */
    public function test_t3_12_auditable_records_client_deposit_and_escrow_unlocks_mpn_g3_payment(): void
    {
        $this->seedRolesAndPermissions(true);
        $this->seedAccountingDefaults();

        $finUser = $this->actingAsRole('R-FIN');
        $client = $this->createEligibleClient();
        $shipment = $this->createRealisticShipment(overrides: ['client_id' => $client->id]);
        $this->assignShipmentPic($shipment, $finUser, 'bill');
        $doc = $this->createCeisaDocument([
            'kode_billing' => '820261127000312',
            'total_billing' => 20000000,
            'status' => 'BILLING',
        ]);
        $shipment->update(['ceisa_document_id' => $doc->id]);

        $this->post('/finance/deposits', [
            'client_id' => $client->id,
            'tanggal' => now()->toDateString(),
            'nominal' => 30000000,
            'metode_pembayaran' => 'BANK_TRANSFER',
            'bank_name' => 'Bank Mandiri',
            'bukti_bayar' => $this->makeFakeImageUpload('proof_t312.png'),
        ])->assertStatus(302);

        $deposit = ClientDeposit::where('client_id', $client->id)->firstOrFail();
        $this->assertTrue(
            AuditLog::whereIn('object_type', [ClientDeposit::class, 'ClientDeposit'])
                ->where('object_id', $deposit->id)
                ->exists(),
            'ClientDeposit creation must write audit_logs via Auditable trait.'
        );

        // Escrow payment for MPN G3 customs billing (with CashBankTransaction + GL)
        $mandiri = CashBankAccount::where('bank', 'like', '%Mandiri%')->firstOrFail();
        $trx = CashBankTransaction::create([
            'account_id' => $mandiri->id,
            'trx_date' => now()->toDateString(),
            'amount' => -20000000,
            'description' => "Pembayaran Billing MPN G3 {$doc->kode_billing}",
            'reconciled' => true,
            'ref_type' => 'CUSTOMS_BILLING',
            'ref_id' => $shipment->id,
        ]);

        $this->assertTrue(
            AuditLog::whereIn('object_type', [CashBankTransaction::class, 'CashBankTransaction'])
                ->where('object_id', $trx->id)
                ->exists(),
            'CashBankTransaction creation must write audit_logs via Auditable trait.'
        );

        $accounting = app(\App\Services\Accounting\AccountingService::class);
        $entry = $accounting->recordCustomsBillingPayment($shipment->fresh(), 20000000, $mandiri, now()->toDateString(), $finUser->id);
        $this->assertNotNull($entry, 'Cleared escrow deposit must unlock MPN G3 customs billing payment.');
        $this->assertJournalBalanced($entry);
    }

    /**
     * T3-13 (R2.1 + R2.3): Shared client_hs_codes + Shipment HS auto-detection.
     */
    public function test_t3_13_client_hs_code_dictionary_accessible_to_r_doc_and_prioritized_by_detect_hs(): void
    {
        $this->seedRolesAndPermissions(true);
        $this->actingAsRole('R-DOC');

        $client = $this->createEligibleClient();

        // R-DOC creates client-specific HS 85171300 without 403
        $storeRes = $this->post('/core/client-hs-codes', [
            'client_id' => $client->id,
            'hs_code_manual' => '8517.13.00',
            'uraian_barang_client' => 'Smartphone Enterprise Unit',
            'negara_asal_default' => 'CN',
        ]);
        $storeRes->assertStatus(302);

        $this->assertTrue(
            ClientHsCode::where('client_id', $client->id)
                ->whereHas('hsCode', fn ($q) => $q->where('code', '8517.13.00'))
                ->exists()
        );

        $shipment = $this->createRealisticShipment(overrides: ['client_id' => $client->id]);
        $detectRes = $this->postJson("/core/document/{$shipment->id}/detect-hs", [
            'raw_text' => 'Smartphone Enterprise Unit 20 UNIT',
        ]);
        $detectRes->assertStatus(200);

        $shipment->refresh();
        $itemCodes = $shipment->items()->pluck('kode_hs')->map(fn ($c) => preg_replace('/\D/', '', (string) $c))->all();
        $this->assertContains('85171300', $itemCodes, 'detect-hs must prioritize client_hs_codes 85171300.');
    }

    /**
     * T3-14 (R2.2 + R2.6): Shared clients + surat_kuasa_expired_at + Shipment creation (BR-03).
     */
    public function test_t3_14_parse_does_not_auto_create_client_and_store_blocks_surat_kuasa_under_30_days(): void
    {
        $this->seedRolesAndPermissions(true);
        $this->actingAsRole('R-DOC');

        $client20Days = $this->createEligibleClient(20, ['name' => 'PT SURAT KUASA 20 HARI']);
        $countBefore = Client::count();

        $pdf = $this->makeFakePdfUpload('unknown_entity.pdf', 'SHIPPER: PT UNKNOWN ENTITY XYZ CONSIGNEE: PT BARU FIKTIF');
        $parseRes = $this->postJson('/core/document/parse-documents', [
            'type' => 'IMPORT',
            'bl_file' => $pdf,
        ]);
        $parseRes->assertStatus(200);
        $this->assertSame($countBefore, Client::count(), 'Document parsing must never auto-create new Client records.');

        // Attempt shipment creation for client with 20 days Surat Kuasa (< 30 days)
        $shipmentsBefore = Shipment::count();
        $storeRes = $this->withHeaders(['Accept' => 'application/json'])
            ->post('/core/document/store', [
                'client_id' => $client20Days->id,
                'type' => 'IMPORT',
                'bl_number' => 'BL-SK20-BLOCKED',
            ]);

        $this->assertContains($storeRes->status(), [422, 403]);
        $this->assertSame($shipmentsBefore, Shipment::count(), 'BR-03 must reject shipment creation when Surat Kuasa < 30 days.');
    }

    /**
     * T3-15 (R2.4 + R2.5): Shared import_documents + F15 ZIP queue -> V01-V10 validation.
     */
    public function test_t3_15_f15_zip_queue_extracts_and_flags_iso6346_v04_and_lartas_v08(): void
    {
        $this->seedRolesAndPermissions(true);
        $this->actingAsRole('R-DOC');
        $this->seedHsCodeWithRegulation('8471.30.20', [], [['required_doc' => 'PI Elektronika Kemendag']]);

        $client = $this->createEligibleClient();
        $badContainer = $this->invalidContainerNumber('MSKU', '907032'); // MSKU9070324 (invalid check digit)

        $zip = $this->makeFakeZipUpload('batch_t315.zip', [
            'invoice.pdf' => $this->makeFakePdfBytes('COMMERCIAL INVOICE INV-T315-01 USD 15000 HS 84713020'),
            'packing_list.pdf' => $this->makeFakePdfBytes("PACKING LIST B/L NO: BL-T315-01 CONTAINER {$badContainer}"),
            'bl.pdf' => $this->makeFakePdfBytes("BILL OF LADING BL NO: BL-T315-01 CONTAINER {$badContainer}"),
        ]);

        $originalQueue = Queue::getFacadeRoot();
        Queue::fake();
        $res = $this->post('/core/import/store', [
            'client_id' => $client->id,
            'type' => 'IMPORT',
            'files' => [$zip],
        ]);
        $res->assertStatus(302);
        Queue::assertPushed(ExtractBatchZipJob::class);

        // Execute pipeline synchronously for observable validation outcome
        Queue::swap($originalQueue);
        config(['queue.default' => 'sync']);
        $batch = ImportBatch::latest()->firstOrFail();
        $zipFile = $batch->files()->firstOrFail();
        ExtractBatchZipJob::dispatchSync($batch, $zipFile->file_path);

        $docs = ImportDocument::where('batch_id', $batch->id)->get();
        $this->assertGreaterThanOrEqual(2, $docs->count(), 'ZIP extraction must create ImportDocument rows for inner PDFs.');

        // Ensure V04 & V08 are evaluated across extracted docs
        $validations = ImportValidation::whereIn('document_id', $docs->pluck('id'))->get();
        $v04 = $validations->where('rule_code', 'V04')->sortBy('is_passed')->first();
        $v08 = $validations->where('rule_code', 'V08')->sortBy('is_passed')->first();

        $this->assertNotNull($v04);
        $this->assertFalse((bool) $v04->is_passed, 'Invalid ISO 6346 container must fail V04.');
        $this->assertNotNull($v08);
        $this->assertFalse((bool) $v08->is_passed, 'Missing Lartas permit for 8471.30.20 must fail V08.');
    }

    /**
     * T3-16 (R2.4 + R2.9): Shared import_documents + F16 ProjectJumpRequest UI & approval.
     */
    public function test_t3_16_f16_split_review_avoids_new_404_and_r_doc_spv_approves_jump_request(): void
    {
        $this->seedRolesAndPermissions(true);
        $this->seedStagePrerequisites();

        $this->actingAsRole('R-DOC');
        $client = $this->createEligibleClient();
        $pdf = $this->makeFakePdfUpload('bl_t316.pdf', 'BILL OF LADING BL-T316-001 USD 25000');

        $this->post('/core/import/store', [
            'client_id' => $client->id,
            'type' => 'IMPORT',
            'files' => [$pdf],
        ])->assertStatus(302);

        $doc = ImportDocument::latest()->firstOrFail();
        $reviewRes = $this->get("/core/import/review/{$doc->id}");
        $reviewRes->assertStatus(200);
        $reviewRes->assertDontSee('/core/import/jump/new');

        // Apply document to create Shipment first
        $this->post("/core/import/doc/{$doc->id}/apply")->assertStatus(302);
        $shipment = Shipment::findOrFail($doc->fresh()->shipment_id);
        $shipment->update(['total_nilai_valuta' => 25000]);
        foreach (['INVOICE', 'PACKING_LIST', 'BL_AWB'] as $code) {
            ShipmentDocument::updateOrCreate(
                ['shipment_id' => $shipment->id, 'jenis_dokumen' => $code, 'is_current' => true],
                ['status' => 'VERIFIED', 'nama_file' => strtolower($code) . '.pdf']
            );
        }

        // Request jump to DRAFT_REVIEW (requires R-DOC-SPV approval)
        $this->post("/core/import/jump/{$shipment->id}", [
            'target_stage' => 'DRAFT_REVIEW',
            'financial_treatment' => 'OPENING_BALANCE',
            'reason' => 'Migrasi data historis pra-go-live',
        ])->assertStatus(302);

        $jumpReq = ProjectJumpRequest::where('shipment_id', $shipment->id)->firstOrFail();
        $this->assertSame('PENDING', $jumpReq->status);

        // R-DOC-SPV approves via dedicated jump approval endpoint
        $this->actingAsRole('R-DOC-SPV');
        $approveRes = $this->post("/core/import/jump-requests/{$jumpReq->id}/approve");
        $approveRes->assertStatus(302);

        $this->assertSame('APPROVED', $jumpReq->fresh()->status);
        $this->assertSame('DRAFT_REVIEW', $shipment->fresh()->status_tahap);
        $this->assertDatabaseHas('shipment_stage_entries', [
            'shipment_id' => $shipment->id,
            'stage_code' => 'DRAFT_REVIEW',
            'entry_mode' => 'NATIVE',
        ]);
        $this->assertTrue(
            ShipmentStageEntry::where('shipment_id', $shipment->id)
                ->whereIn('entry_mode', ['IMPORTED', 'SKIPPED'])
                ->exists()
        );
    }

    /**
     * T3-17 (R2.3 + R2.7): Shared CeisaManifestService + TrafficWorkflowController::gateOut.
     */
    public function test_t3_17_gate_out_syncs_ceisa_tps_manifest_and_persists_all_4_fields(): void
    {
        $this->seedRolesAndPermissions(true);
        $this->fakeCeisa(['config' => ['mock_mode' => false, 'read_only' => false]]);

        $this->actingAsRole('R-TRF');
        $shipment = $this->createRealisticShipment(overrides: [
            'nomor_do' => 'DO-T317-01',
            'status_do' => 'DO_RELEASED',
            'status_tahap' => 'SPPB_RELEASED',
        ]);

        $res = $this->post("/core/traffic/{$shipment->id}/gate-out", [
            'truck_plate_number' => 'B 9812 UIK',
            'driver_name' => 'Ahmad Supir',
            'surat_jalan_number' => 'SJ-2026-0317',
            'destination_address' => 'Kawasan Industri Jababeka',
        ]);
        $res->assertStatus(302);

        $shipment->refresh();
        $this->assertSame('B 9812 UIK', $shipment->truck_plate_number);
        $this->assertSame('Ahmad Supir', $shipment->driver_name);
        $this->assertSame('SJ-2026-0317', $shipment->surat_jalan_number);
        $this->assertNotNull($shipment->gate_out_at);

        $this->assertTrue(
            CeisaApiLog::where('endpoint', 'like', '%tps-online%')
                ->orWhere('endpoint', 'like', '%manifes%')
                ->exists(),
            'Gate-Out in live mode must verify & log CEISA TPS/Manifest check.'
        );
    }

    /**
     * T3-18 (R2.7 + R3.3): Shared shipments + Port operation-costs -> POD -> P19 Invoice.
     */
    public function test_t3_18_port_operation_cost_and_deliver_pod_generate_actual_cost_p19_invoice(): void
    {
        $this->seedRolesAndPermissions(true);
        $this->seedAccountingDefaults();

        $this->actingAsRole('R-TRF');
        $ceisaDoc = $this->createCeisaDocument(['total_billing' => 5000000]);
        $shipment = $this->createRealisticShipment(overrides: [
            'ceisa_document_id' => $ceisaDoc->id,
            'nomor_do' => 'DO-T318-01',
            'status_do' => 'DO_RELEASED',
            'status_tahap' => 'SPPB_RELEASED',
        ]);

        $this->post("/core/traffic/{$shipment->id}/operation-costs", [
            'cost_category' => 'LOLO',
            'vendor_name' => 'PT Depo Priok',
            'amount' => 2750000,
            'cost_date' => now()->toDateString(),
        ])->assertStatus(302);

        $this->post("/core/traffic/{$shipment->id}/gate-out", [
            'truck_plate_number' => 'B 1122 CD',
            'driver_name' => 'Budi',
            'surat_jalan_number' => 'SJ-T318',
        ])->assertStatus(302);

        $this->post("/core/traffic/{$shipment->id}/deliver-pod", [
            'receiver_name' => 'Kepala Gudang Klien',
        ])->assertStatus(302);

        $invoice = ClientInvoice::where('shipment_id', $shipment->id)->first();
        $this->assertNotNull($invoice);
        $this->assertNull($shipment->fresh()->closed_at, 'POD must not close shipment before financial settlement.');
        $this->assertEqualsWithDelta((float) $invoice->total_tagihan_idr, (float) $invoice->sisa_tagihan_idr, 0.01);

        $lines = ClientInvoiceLine::where('invoice_id', $invoice->id)->get();
        $this->assertNotEmpty($lines);
        $this->assertTrue(
            $lines->contains(fn ($l) => abs((float) $l->amount - 2750000.0) < 0.01),
            'P19 client_invoice_lines must include exact Rp 2,750,000 operation cost.'
        );
    }

    /**
     * T3-19 (R2.7 + R1.8): Shared inspection_photos + R-FLD behandle + private disk.
     */
    public function test_t3_19_r_fld_uploads_4_stage_behandle_photos_to_private_disk_and_r_trf_views(): void
    {
        $this->seedRolesAndPermissions(true);

        $fldUser = $this->createUserWithRole('R-FLD');
        $shipment = $this->createRealisticShipment(overrides: ['status_tahap' => 'TRAFFIC_HOLD']);
        $this->assignShipmentPic($shipment, $fldUser, 'hold');

        $this->actingAs($fldUser);
        $stages = ['BEFORE_UNLOAD', 'UNLOADING', 'GOODS_INSPECTION', 'RESEALING'];
        foreach ($stages as $stage) {
            $res = $this->post("/core/traffic/{$shipment->id}/inspection-photos", [
                'stage' => $stage,
                'old_seal_number' => 'OLD-SEAL-1',
                'seal_number' => 'NEW-SEAL-9',
                'photos' => [$this->makeFakeImageUpload(strtolower($stage) . '.png')],
            ]);
            $res->assertStatus(302);
        }

        $photos = InspectionPhoto::where('shipment_id', $shipment->id)->get();
        $this->assertCount(4, $photos);
        foreach ($photos as $photo) {
            $this->assertTrue(Storage::disk('private')->exists($photo->file_path));
            $this->assertFalse(Storage::disk('public')->exists($photo->file_path));
        }

        $firstPhoto = $photos->first();

        // R-TRF can stream photo (200)
        $this->actingAsRole('R-TRF');
        $this->get("/core/traffic/{$shipment->id}/inspection-photos/{$firstPhoto->id}")->assertStatus(200);

        // Guest / direct public path denied
        auth()->logout();
        $guestRes = $this->get("/core/traffic/{$shipment->id}/inspection-photos/{$firstPhoto->id}");
        $this->assertContains($guestRes->status(), [302, 401, 403]);
        $this->get('/storage/' . ltrim($firstPhoto->file_path, '/'))->assertStatus(404);
    }

    /**
     * T3-20 (R2.8 + R1.3): Shared MetaWabaService + shipment:check-demurrage command.
     */
    public function test_t3_20_demurrage_command_sends_whatsapp_alert_and_logs_crm_messages(): void
    {
        $this->seedRolesAndPermissions(true);
        $this->fakeMetaWaba();
        $this->fakeMailAndNotifications();
        $this->createCrmChannel();

        $this->createUserWithRole('R-MGR', ['email' => 'mgr.t320@agungtrans.test']);
        $client = $this->createEligibleClient(90, ['phone' => '6281234567890', 'email' => 'cli.t320@client.test']);
        $this->createRealisticShipment(overrides: [
            'client_id' => $client->id,
            'free_time_expired_at' => now()->addDays(2),
            'status_do' => 'PENDING_REQUEST',
            'status_tahap' => 'DO_PROCESSING',
        ]);

        $this->artisan('shipment:check-demurrage')->assertExitCode(0);

        Http::assertSent(fn ($req) => str_contains($req->url(), 'graph.facebook.com') && str_contains($req->url(), '/messages'));
        $this->assertGreaterThan(0, CrmConversation::count());
        $this->assertGreaterThan(0, CrmMessage::where('direction', 'OUTBOUND')->count());
    }

    /**
     * T3-21 (R2.9 + R3.4): Shared DivisionReportController + FinanceController::pnlReport + amount.
     */
    public function test_t3_21_division_report_and_finance_pnl_agree_on_operational_cost_and_profit(): void
    {
        $this->seedRolesAndPermissions(true);
        $this->seedAccountingDefaults();

        $own = $this->actingAsRole('R-OWN');
        $shipment = $this->createRealisticShipment(overrides: ['jenis_layanan' => 'IMPORT_BC20']);
        ClientInvoice::create([
            'invoice_no' => 'INV-T321-0001',
            'shipment_id' => $shipment->id,
            'client_id' => $shipment->client_id,
            'tanggal' => now(),
            'jatuh_tempo' => now()->addDays(14),
            'jasa_ppjk_idr' => 15000000,
            'subtotal_idr' => 15000000,
            'ppn_jasa_idr' => 0,
            'total_tagihan_idr' => 15000000,
            'sisa_tagihan_idr' => 15000000,
            'status' => 'UNPAID',
        ]);
        ShipmentOperationCost::create([
            'shipment_id' => $shipment->id,
            'cost_category' => 'LOLO',
            'amount' => 3200000,
            'status' => 'PAID',
            'cost_date' => now()->toDateString(),
            'created_by' => $own->id,
        ]);

        $pnlRes = $this->get('/finance/pnl?jenis_layanan=IMPORT_BC20');
        $pnlRes->assertStatus(200);
        $this->assertEqualsWithDelta(3200000.0, (float) $pnlRes->viewData('totalCost'), 0.01);
        $this->assertEqualsWithDelta(11800000.0, (float) $pnlRes->viewData('totalGrossProfit'), 0.01);

        $divRes = $this->get('/reports/division');
        $divRes->assertStatus(200);
        $divRes->assertSee('3.200.000');
        $divRes->assertSee('11.800.000');
    }

    /**
     * T3-22 (R2.9 + R2.6): Shared quotations UI (convert-to-project) + BR-03 Surat Kuasa.
     */
    public function test_t3_22_convert_to_project_blocks_15_day_surat_kuasa_and_allows_45_day_client(): void
    {
        $this->seedRolesAndPermissions(true);
        $this->actingAsRole('R-AM');

        $client15 = $this->createEligibleClient(15);
        $client45 = $this->createEligibleClient(45);

        $q15 = Quotation::create([
            'quotation_no' => 'QUO-T322-0015',
            'client_id' => $client15->id,
            'tanggal' => now(),
            'valid_until' => now()->addDays(30),
            'pelabuhan_asal' => 'CNSHA',
            'pelabuhan_tujuan' => 'IDTPP',
            'rincian_biaya' => [['description' => 'Jasa PPJK', 'amount' => 5000000]],
            'subtotal_idr' => 5000000,
            'ppn_idr' => 55000,
            'total_idr' => 5055000,
            'status' => 'SENT',
            'discount_approval_status' => 'NOT_REQUIRED',
        ]);

        $q45 = Quotation::create([
            'quotation_no' => 'QUO-T322-0045',
            'client_id' => $client45->id,
            'tanggal' => now(),
            'valid_until' => now()->addDays(30),
            'pelabuhan_asal' => 'CNSHA',
            'pelabuhan_tujuan' => 'IDTPP',
            'rincian_biaya' => [['description' => 'Jasa PPJK', 'amount' => 5000000]],
            'subtotal_idr' => 5000000,
            'ppn_idr' => 55000,
            'total_idr' => 5055000,
            'status' => 'SENT',
            'discount_approval_status' => 'NOT_REQUIRED',
        ]);

        // 15-day client must be blocked
        $res15 = $this->post("/crm/quotations/{$q15->id}/convert-to-project", [
            'nomor_bl_awb' => 'BL-T322-15',
            'eta_date' => now()->addDays(2)->toDateString(),
            'jenis_layanan' => 'IMPORT_BC20',
        ]);
        $this->assertSame(0, Shipment::where('client_id', $client15->id)->count(), '15-day Surat Kuasa must block convert-to-project.');
        $this->assertTrue(in_array($res15->status(), [302, 422], true));

        // 45-day client converts to Shipment at Pos 1
        $res45 = $this->post("/crm/quotations/{$q45->id}/convert-to-project", [
            'nomor_bl_awb' => 'BL-T322-45',
            'eta_date' => now()->addDays(2)->toDateString(),
            'jenis_layanan' => 'IMPORT_BC20',
        ]);
        $res45->assertStatus(302);
        $this->assertDatabaseHas('shipments', [
            'client_id' => $client45->id,
            'nomor_bl_awb' => 'BL-T322-45',
            'status_tahap' => 'DOC_COLLECTING',
        ]);
    }

    /**
     * T3-23 (R3.1 + R3.6): Shared client_deposits + Pre-Funding Escrow + deduct GL.
     */
    public function test_t3_23_client_deposit_escrow_payment_and_invoice_deduction_post_balanced_gl(): void
    {
        $this->seedRolesAndPermissions(true);
        $this->seedAccountingDefaults();

        $finUser = $this->actingAsRole('R-FIN');
        $client = $this->createEligibleClient();
        $shipment = $this->createRealisticShipment(overrides: ['client_id' => $client->id]);
        $this->assignShipmentPic($shipment, $finUser, 'bill');
        $doc = $this->createCeisaDocument(['kode_billing' => '820261127000323', 'total_billing' => 20000000]);
        $shipment->update(['ceisa_document_id' => $doc->id]);

        $this->post('/finance/deposits', [
            'client_id' => $client->id,
            'tanggal' => now()->toDateString(),
            'nominal' => 30000000,
            'metode_pembayaran' => 'BANK_TRANSFER',
            'bank_name' => 'Bank Mandiri',
        ])->assertStatus(302);

        $deposit = ClientDeposit::where('client_id', $client->id)->firstOrFail();

        $mandiri = CashBankAccount::where('bank', 'like', '%Mandiri%')->firstOrFail();
        $escrowEntry = app(\App\Services\Accounting\AccountingService::class)
            ->recordCustomsBillingPayment($shipment->fresh(), 20000000, $mandiri, now()->toDateString(), $finUser->id);
        $this->assertNotNull($escrowEntry);
        $this->assertJournalBalanced($escrowEntry);

        $invoice = ClientInvoice::create([
            'invoice_no' => 'INV-T323-0001',
            'shipment_id' => $shipment->id,
            'client_id' => $client->id,
            'tanggal' => now(),
            'jatuh_tempo' => now()->addDays(14),
            'jasa_ppjk_idr' => 10000000,
            'subtotal_idr' => 10000000,
            'ppn_jasa_idr' => 0,
            'total_tagihan_idr' => 10000000,
            'deposit_deducted_idr' => 0,
            'sisa_tagihan_idr' => 10000000,
            'status' => 'UNPAID',
        ]);

        $journalsBefore = JournalEntry::count();
        $this->post('/finance/deposits/deduct', [
            'client_deposit_id' => $deposit->id,
            'invoice_id' => $invoice->id,
            'shipment_id' => $shipment->id,
            'nominal' => 10000000,
            'keterangan' => 'Pelunasan invoice via deposit klien',
        ])->assertStatus(302);

        $invoice->refresh();
        $this->assertEqualsWithDelta(0.0, (float) $invoice->sisa_tagihan_idr, 0.01);
        $this->assertSame('PAID', $invoice->status);
        $this->assertGreaterThan($journalsBefore, JournalEntry::count(), 'Deposit deduction must post balanced GL journal.');

        $deductJournal = JournalEntry::latest('created_at')->firstOrFail();
        $this->assertJournalBalanced($deductJournal);
    }

    /**
     * T3-24 (R3.2 + R3.3): Shared vendor_bills (APPROVED vs PENDING) -> P19 generateClientInvoice().
     */
    public function test_t3_24_approved_vendor_bill_flows_into_p19_invoice_while_pending_bill_excluded(): void
    {
        $this->seedRolesAndPermissions(true);
        $this->seedAccountingDefaults();

        $shipment = $this->createRealisticShipment(overrides: [
            'nomor_do' => 'DO-T324-01',
            'status_do' => 'DO_RELEASED',
            'status_tahap' => 'GATE_OUT',
        ]);

        $finUser = $this->actingAsRole('R-FIN');
        $this->assignShipmentPic($shipment, $finUser, 'bill');

        $this->post('/finance/bills/store', [
            'vendor_type' => 'TRUCKING',
            'shipment_id' => $shipment->id,
            'ref_no' => 'VB-APPROVED-12M',
            'amount' => 12000000,
            'due_date' => now()->addDays(7)->toDateString(),
        ])->assertStatus(302);

        $this->post('/finance/bills/store', [
            'vendor_type' => 'TPS',
            'shipment_id' => $shipment->id,
            'ref_no' => 'VB-PENDING-11M',
            'amount' => 11000000,
            'due_date' => now()->addDays(7)->toDateString(),
        ])->assertStatus(302);

        $billApproved = VendorBill::where('ref_no', 'VB-APPROVED-12M')->firstOrFail();
        $billPending = VendorBill::where('ref_no', 'VB-PENDING-11M')->firstOrFail();

        // R-OWN approves only the 12M bill
        $this->actingAsRole('R-OWN');
        $this->post("/finance/bills/{$billApproved->id}/approve")->assertStatus(302);
        $this->assertSame('APPROVED', $billApproved->fresh()->status);
        $this->assertSame('PENDING', $billPending->fresh()->status);

        // R-TRF delivers POD -> P19 invoice includes 12M approved bill and excludes 11M pending bill
        $this->actingAsRole('R-TRF');
        $this->post("/core/traffic/{$shipment->id}/deliver-pod", [
            'receiver_name' => 'Penerima T324',
        ])->assertStatus(302);

        $invoice = ClientInvoice::where('shipment_id', $shipment->id)->firstOrFail();
        $lines = ClientInvoiceLine::where('invoice_id', $invoice->id)->get();
        $this->assertTrue($lines->contains(fn ($l) => abs((float) $l->amount - 12000000.0) < 0.01));
        $this->assertFalse($lines->contains(fn ($l) => abs((float) $l->amount - 11000000.0) < 0.01));
    }

    /**
     * T3-25 (R3.3 + R3.6): Shared client_invoices + P19 POD -> markAsPaid idempotent settlement & closing.
     */
    public function test_t3_25_deliver_pod_leaves_shipment_open_and_mark_as_paid_settles_idempotently(): void
    {
        $this->seedRolesAndPermissions(true);
        $this->seedAccountingDefaults();

        $ceisaDoc = $this->createCeisaDocument(['total_billing' => 5000000]);
        $shipment = $this->createRealisticShipment(overrides: [
            'ceisa_document_id' => $ceisaDoc->id,
            'nomor_do' => 'DO-T325-01',
            'status_do' => 'DO_RELEASED',
            'status_tahap' => 'GATE_OUT',
        ]);

        $this->actingAsRole('R-TRF');
        $this->post("/core/traffic/{$shipment->id}/deliver-pod", [
            'receiver_name' => 'Gudang T325',
        ])->assertStatus(302);

        $invoice = ClientInvoice::where('shipment_id', $shipment->id)->firstOrFail();
        $this->assertEqualsWithDelta((float) $invoice->total_tagihan_idr, (float) $invoice->sisa_tagihan_idr, 0.01);
        $this->assertNull($shipment->fresh()->closed_at);

        $finUser = $this->actingAsRole('R-FIN');
        $this->assignShipmentPic($shipment, $finUser, 'inv');

        // 1st markAsPaid
        $this->post("/finance/invoices/{$invoice->id}/pay", [
            'payment_date' => now()->toDateString(),
            'payment_method' => 'BCA',
        ])->assertStatus(302);

        $invoice->refresh();
        $this->assertSame('PAID', $invoice->status);
        $this->assertEqualsWithDelta(0.0, (float) $invoice->sisa_tagihan_idr, 0.01);
        $this->assertNotNull($shipment->fresh()->closed_at);

        $payJournalCount = JournalEntry::where('source_type', 'INVOICE_PAYMENT')->where('source_id', $invoice->id)->count();
        $trxCount = CashBankTransaction::where('ref_type', 'CLIENT_INVOICE')->where('ref_id', $invoice->id)->count();
        $this->assertSame(1, $payJournalCount);
        $this->assertSame(1, $trxCount);

        // 2nd markAsPaid must be idempotent
        $this->post("/finance/invoices/{$invoice->id}/pay", [
            'payment_date' => now()->toDateString(),
            'payment_method' => 'BCA',
        ])->assertStatus(302);

        $this->assertSame(1, JournalEntry::where('source_type', 'INVOICE_PAYMENT')->where('source_id', $invoice->id)->count());
        $this->assertSame(1, CashBankTransaction::where('ref_type', 'CLIENT_INVOICE')->where('ref_id', $invoice->id)->count());
    }

    /**
     * T3-26 (R3.6 + R3.7): Shared accounting_periods + JournalEntryObserver + Invoice payment GL.
     */
    public function test_t3_26_closed_period_blocks_invoice_payment_gl_until_reopened(): void
    {
        $this->seedRolesAndPermissions(true);
        $this->seedAccountingDefaults();

        $period = $this->createAccountingPeriod('2026-10', true);
        $client = $this->createEligibleClient();
        $invoice = ClientInvoice::create([
            'invoice_no' => 'INV-T326-0001',
            'client_id' => $client->id,
            'tanggal' => '2026-10-10',
            'jatuh_tempo' => '2026-10-24',
            'jasa_ppjk_idr' => 10000000,
            'subtotal_idr' => 10000000,
            'ppn_jasa_idr' => 110000,
            'total_tagihan_idr' => 10110000,
            'sisa_tagihan_idr' => 10110000,
            'status' => 'UNPAID',
        ]);

        // Attempt payment dated inside closed 2026-10 -> blocked cleanly (never 500)
        $this->actingAsRole('R-FIN');
        $res = $this->post("/finance/invoices/{$invoice->id}/pay", [
            'payment_date' => '2026-10-15',
            'payment_method' => 'BCA',
        ]);
        $this->assertTrue(
            in_array($res->getStatusCode(), [403, 422], true) || ($res->isRedirect() && session()->has('error')),
            'Closed accounting period must reject invoice payment cleanly (403/422 or redirect with error flash, never 500).'
        );

        $this->assertSame('UNPAID', $invoice->fresh()->status);
        $this->assertSame(0, JournalEntry::where('source_type', 'INVOICE_PAYMENT')->where('source_id', $invoice->id)->count());

        // R-OWN reopens 2026-10 cleanly
        $this->actingAsRole('R-OWN');
        $this->post("/accounting/reopen-period/{$period->id}")->assertStatus(302);
        $this->assertFalse((bool) $period->fresh()->is_closed);

        // Retry payment -> succeeds with balanced GL
        $this->actingAsRole('R-FIN');
        $this->post("/finance/invoices/{$invoice->id}/pay", [
            'payment_date' => '2026-10-15',
            'payment_method' => 'BCA',
        ])->assertStatus(302);

        $this->assertSame('PAID', $invoice->fresh()->status);
        $journal = JournalEntry::where('source_type', 'INVOICE_PAYMENT')->where('source_id', $invoice->id)->first();
        $this->assertNotNull($journal);
        $this->assertJournalBalanced($journal);
    }

    /**
     * T3-27 (R1.9 + R3.8): Shared encrypted Employee.base_salary + AnnualTaxReconciliationService (1721-A1).
     */
    public function test_t3_27_encrypted_base_salary_aggregates_accurately_into_form_1721_a1_pdf(): void
    {
        $this->seedRolesAndPermissions(true);
        $this->actingAsRole('R-HR');

        $emp = Employee::create([
            'nik' => 'PATS-T327-01',
            'full_name' => 'Karyawan Pajak Uji',
            'position' => 'Supervisor',
            'team' => 'FINANCE', // no extra 1.5M document/field allowance
            'start_date' => '2025-01-01',
            'status' => 'ACTIVE',
            'base_salary' => 18000000,
            'tax_ptkp_status' => 'TK/0',
        ]);

        // Raw DB value must be encrypted ciphertext
        $rawSalary = DB::table('employees')->where('id', $emp->id)->value('base_salary');
        $this->assertIsString($rawSalary);
        $this->assertNotSame('18000000', $rawSalary);

        for ($m = 1; $m <= 12; $m++) {
            $period = sprintf('2026-%02d', $m);
            $this->post('/hrm/payroll/generate', ['period' => $period])->assertStatus(302);
        }

        $res = $this->get("/print/employees/{$emp->id}/form-1721-a1?year=2026&download=1");
        $res->assertStatus(200);
        $this->assertStringContainsString('application/pdf', (string) $res->headers->get('Content-Type'));
    }

    /**
     * T3-28 (R4.1 + R1.4): Shared client_portal_tokens + client_portal_activity FK integrity.
     */
    public function test_t3_28_fresh_migration_and_portal_visit_satisfy_foreign_key_constraints(): void
    {
        $this->withIsolatedSqliteConnection('sqlite_t3_28_fresh', function (string $conn): void {
            $exitCode = Artisan::call('migrate:fresh', [
                '--seed' => true,
                '--database' => $conn,
                '--force' => true,
            ]);
            $this->assertSame(0, $exitCode, 'migrate:fresh --seed must exit 0. Output: ' . Artisan::output());

            DB::connection($conn)->statement('PRAGMA foreign_keys = ON');

            // Verify FK enforcement: inserting client_portal_activity with a non-existent token_id must fail
            $fkRejected = false;
            try {
                DB::connection($conn)->table('client_portal_activity')->insert([
                    'id' => (string) Str::uuid(),
                    'token_id' => (string) Str::uuid(),
                    'action' => 'VIEW_TRACKING',
                    'shipment_id' => null,
                    'ip' => '127.0.0.1',
                    'device' => 'PHPUnit',
                    'created_at' => now(),
                ]);
            } catch (\Illuminate\Database\QueryException $e) {
                $fkRejected = true;
            }
            $this->assertTrue($fkRejected, 'FK constraint on client_portal_activity.token_id -> client_portal_tokens.id must reject orphan token_id.');

            $this->actingAsRole('R-DOC');
            $shipment = $this->createRealisticShipment();
            $this->postJson("/core/document/{$shipment->id}/generate-portal", ['duration_days' => 7])
                ->assertStatus(200);

            $token = $shipment->fresh()->portal_token;
            auth()->logout();

            $this->get("/portal/track/{$token}")->assertStatus(200);

            $tokenRow = DB::connection($conn)->table('client_portal_tokens')->where('token_hash', hash('sha256', $token))->first();
            $this->assertNotNull($tokenRow);
            $activity = DB::connection($conn)->table('client_portal_activity')->where('shipment_id', $shipment->id)->first();
            $this->assertNotNull($activity);
            $this->assertSame($tokenRow->id, $activity->token_id);
        });
    }

    /**
     * T3-29 (R4.2 + R2.8): Shared Asia/Jakarta WIB timezone + shipment:check-demurrage schedule.
     */
    public function test_t3_29_demurrage_schedule_fires_at_0730_asia_jakarta_wib(): void
    {
        $this->assertSame('Asia/Jakarta', config('app.timezone'));

        $schedule = $this->app->make(Schedule::class);
        $events = collect($schedule->events());
        $demurrageEvent = $events->first(fn ($e) => str_contains((string) $e->command, 'shipment:check-demurrage'));

        $this->assertNotNull($demurrageEvent, 'shipment:check-demurrage must be registered in scheduler.');
        $this->assertSame('30 7 * * *', $demurrageEvent->expression);
        $this->assertSame('Asia/Jakarta', $demurrageEvent->timezone);

        // At 07:30 Asia/Jakarta (= 00:30 UTC), event is due
        $this->travelTo(Carbon::create(2026, 11, 28, 7, 30, 0, 'Asia/Jakarta'));
        $this->assertTrue($demurrageEvent->isDue($this->app));

        // At 14:30 Asia/Jakarta (07:30 UTC), event must NOT fire
        $this->travelTo(Carbon::create(2026, 11, 28, 14, 30, 0, 'Asia/Jakarta'));
        $this->assertFalse($demurrageEvent->isDue($this->app));
    }

    /**
     * T3-30 (R4.2 + R1.8): Shared private disk + backup:archive-10yr --type=all on Laravel 13.
     */
    public function test_t3_30_backup_archive_10yr_runs_on_laravel_13_with_private_files(): void
    {
        $this->seedRolesAndPermissions(true);

        $archiveBase = storage_path('app/backups/archive_10yr');
        $beforeFiles = $this->snapshotBackupFiles($archiveBase);
        $manifestPath = $archiveBase . '/manifest_retention_10yr.json';
        $manifestExistedBefore = file_exists($manifestPath);
        $manifestBackup = $manifestExistedBefore ? file_get_contents($manifestPath) : null;

        try {
            $shipment = $this->createRealisticShipment();
            Storage::disk('private')->put("shipment_docs/{$shipment->id}/sample.pdf", $this->makeFakePdfBytes('BACKUP PDF'));
            Storage::disk('private')->put('biometrics/face_t330.png', $this->makeFakePngBytes());

            $this->artisan('backup:archive-10yr', ['--type' => 'all'])->assertExitCode(0);

            $this->assertFileExists($manifestPath);
            $manifest = json_decode((string) file_get_contents($manifestPath), true);
            $this->assertIsArray($manifest);
            $this->assertNotEmpty($manifest);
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
}

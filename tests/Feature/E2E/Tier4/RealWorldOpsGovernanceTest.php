<?php

namespace Tests\Feature\E2E\Tier4;

use App\Models\Approval;
use App\Models\AttendanceLog;
use App\Models\AuditLog;
use App\Models\CashBankAccount;
use App\Models\CashBankTransaction;
use App\Models\CeisaApiLog;
use App\Models\CeisaDocument;
use App\Models\Client;
use App\Models\ClientDeposit;
use App\Models\ClientDepositUsage;
use App\Models\ClientInvoice;
use App\Models\ClientInvoiceLine;
use App\Models\Employee;
use App\Models\HsCode;
use App\Models\ImportBatch;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\LeaveRequest;
use App\Models\Permission;
use App\Models\Quotation;
use App\Models\Role;
use App\Models\SalesOrder;
use App\Models\SalesVisit;
use App\Models\Shipment;
use App\Models\ShipmentEvent;
use App\Models\ShipmentOperationCost;
use App\Models\ShippingVendor;
use App\Models\SystemSetting;
use App\Models\Todo;
use App\Models\TodoChecklist;
use App\Models\User;
use App\Models\VendorBill;
use App\Models\VendorPayment;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\UploadedFile;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Tests\Feature\E2E\E2ETestCase;

/**
 * Tier 4 - Real-World Application Scenarios (T4-09 .. T4-16).
 *
 * Full multi-role operational, financial governance, security containment,
 * vendor AP lifecycle, and disaster-recovery verification scenarios per spec_matrix.md §4.
 */
class RealWorldOpsGovernanceTest extends E2ETestCase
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
     * @return array<int, string>
     */
    private function snapshotRelativeFiles(string $dir): array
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

    /**
     * @param  array<int, string>  $args
     * @return array{exit_code: int, output: string, elapsed: float}
     */
    private function runPhpunitSubprocess(array $args, int $timeoutSeconds = 120): array
    {
        $cmd = array_merge(
            [PHP_BINARY, base_path('vendor/phpunit/phpunit/phpunit'), '--do-not-cache-result'],
            $args
        );

        $process = new Process($cmd, base_path(), [
            'APP_ENV' => 'testing',
            'DB_CONNECTION' => 'sqlite',
            'DB_DATABASE' => ':memory:',
            'CACHE_STORE' => 'array',
            'QUEUE_CONNECTION' => 'sync',
            'MAIL_MAILER' => 'array',
            'SESSION_DRIVER' => 'array',
        ], null, $timeoutSeconds);

        $start = microtime(true);
        $process->run();
        $elapsed = microtime(true) - $start;

        $output = $process->getOutput() . "\n" . $process->getErrorOutput();

        return [
            'exit_code' => $process->getExitCode() ?? 1,
            'output' => trim($output),
            'elapsed' => $elapsed,
        ];
    }

    /**
     * @testdox T4-09: Master Data & Commercial Failure-Recovery Workflow (Surat Kuasa Expiry -> Renewal -> Sales Visit -> SO -> Project)
     */
    public function test_t4_09_commercial_failure_recovery_surat_kuasa_renewal_sales_visit_so_project(): void
    {
        $this->seedRolesAndPermissions(true);

        $amUser = $this->createUserWithRole('R-AM', ['name' => 'AM Recovery T4-09']);
        $docUser = $this->createUserWithRole('R-DOC', ['name' => 'Doc Recovery T4-09']);
        $ownUser = $this->createUserWithRole('R-OWN', ['name' => 'Owner Recovery T4-09']);

        // ---------------------------------------------------------------------
        // Step 1: Client has Surat Kuasa < 30 days (+10d) -> Quotation rejected (BR-03)
        // ---------------------------------------------------------------------
        $client = $this->createEligibleClient(10, [
            'name' => 'PT KLIEN KUASA HAMPIR HABIS T409',
            'npwp' => '0199988877766655',
            'nib' => '912000999888777',
            'pic_name' => 'Ibu Ratna',
            'phone' => '021-5550409',
            'email' => 'ratna@klien-t409.test',
            'address' => 'Kawasan Industri Jababeka Blok C-9',
        ]);

        if (Schema::hasColumns('clients', ['latitude', 'longitude'])) {
            DB::table('clients')->where('id', $client->id)->update([
                'latitude' => -6.2088,
                'longitude' => 106.8456,
            ]);
        }

        $this->actingAs($amUser);

        $blockedQuoRes = $this->post('/crm/quotations/store', [
            'client_id' => $client->id,
            'origin_port' => 'CNSHA',
            'destination_port' => 'IDTPP',
            'lines' => [
                [
                    'description' => 'Jasa Pengurusan Kepabeanan PIB BC 2.0',
                    'quantity' => 1,
                    'unit' => 'SHIPMENT',
                    'unit_price_idr' => 10000000,
                    'discount_percent' => 0,
                ],
            ],
        ]);
        $this->assertNotEquals(200, $blockedQuoRes->getStatusCode());
        $this->assertSame(
            0,
            Quotation::where('client_id', $client->id)->count(),
            'BR-03 must reject Quotation when Surat Kuasa expires in < 30 days (+10d).'
        );

        // ---------------------------------------------------------------------
        // Step 2: R-AM renews Surat Kuasa (+365d) & uploads legal PDF to private disk
        // ---------------------------------------------------------------------
        $renewedDate = now()->addDays(365)->toDateString();
        $updateClientRes = $this->put("/crm/clients/{$client->id}", [
            'name' => $client->name,
            'npwp' => $client->npwp,
            'nib' => $client->nib,
            'pic_name' => $client->pic_name,
            'phone' => $client->phone,
            'email' => $client->email,
            'address' => $client->address,
            'surat_kuasa_expired_at' => $renewedDate,
            'is_active' => true,
        ]);
        $updateClientRes->assertStatus(302);
        $this->assertSame($renewedDate, $client->fresh()->surat_kuasa_expired_at?->toDateString());

        $kuasaPdf = $this->makeFakePdfUpload('surat_kuasa_renewed_t409.pdf', 'SURAT KUASA PPJK 365 HARI T4-09');
        $uploadRes = $this->post("/crm/clients/{$client->id}/upload-legal", [
            'doc_type' => 'SURAT_KUASA',
            'file' => $kuasaPdf,
        ]);
        $uploadRes->assertStatus(302);

        $privateFiles = Storage::disk('private')->allFiles("clients/{$client->id}");
        $this->assertCount(1, $privateFiles, 'Renewed Surat Kuasa PDF must be stored on private disk.');
        $this->assertEmpty(Storage::disk('public')->allFiles("clients/{$client->id}"));
        $this->assertTrue(
            AuditLog::where('object_type', 'Client')->where('object_id', $client->id)->exists()
        );

        // ---------------------------------------------------------------------
        // Step 3: Out-of-radius Sales Visit (>200m), openCheckOutModal() check, & 20% discount Quotation
        // ---------------------------------------------------------------------
        $this->assertTrue(
            Schema::hasColumns('clients', ['latitude', 'longitude']),
            'clients table must store client coordinates to enforce 200m geofence.'
        );

        // Missing justification >200m must be blocked
        $noReasonVisit = $this->post('/crm/sales-visits/check-in', [
            'client_id' => $client->id,
            'latitude' => -6.2538,
            'longitude' => 106.8456,
        ]);
        $noReasonVisit->assertSessionHas('error');
        $this->assertSame(0, SalesVisit::where('client_id', $client->id)->count());

        // With written justification >200m succeeds
        $this->post('/crm/sales-visits/check-in', [
            'client_id' => $client->id,
            'latitude' => -6.2538,
            'longitude' => 106.8456,
            'out_of_radius_reason' => 'Meeting perpanjangan Surat Kuasa di kantor cabang Jababeka',
            'notes' => 'Kunjungan pemulihan klien T4-09',
        ])->assertStatus(302);

        $visit = SalesVisit::where('client_id', $client->id)->where('sales_user_id', $amUser->id)->firstOrFail();
        $this->assertTrue((bool) $visit->is_out_of_radius);
        $this->assertGreaterThan(200.0, (float) $visit->distance_meters);

        $visitsPage = $this->get('/crm/sales-visits');
        $visitsPage->assertStatus(200);
        $visitsPage->assertSee('function openCheckOutModal', false);

        $this->post("/crm/sales-visits/{$visit->id}/check-out", [
            'result_status' => 'DEAL_CLOSE',
            'notes' => 'Surat Kuasa diperbarui 365 hari; klien setuju penawaran diskon 20%.',
        ])->assertStatus(302);
        $this->assertNotNull($visit->fresh()->check_out_time);
        $this->assertSame('DEAL_CLOSE', $visit->fresh()->result_status);

        // Create Quotation with 20% discount (>10% -> PENDING_APPROVAL, PPN 1.1% PMK 71/2022)
        $this->post('/crm/quotations/store', [
            'client_id' => $client->id,
            'origin_port' => 'CNSHA',
            'destination_port' => 'IDTPP',
            'lines' => [
                [
                    'description' => 'Jasa Pengurusan Kepabeanan & Forwarding PIB BC 2.0',
                    'quantity' => 1,
                    'unit' => 'SHIPMENT',
                    'unit_price_idr' => 10000000,
                    'discount_percent' => 20,
                ],
            ],
        ])->assertStatus(302);

        $quotation = Quotation::where('client_id', $client->id)->latest('created_at')->firstOrFail();
        $this->assertSame('PENDING_APPROVAL', $quotation->discount_approval_status);
        $this->assertSame('DRAFT', $quotation->status);
        $this->assertEqualsWithDelta(8000000.0, (float) $quotation->subtotal_idr, 0.01);
        $this->assertEqualsWithDelta(88000.0, (float) $quotation->ppn_idr, 0.01, 'Quotation PPN must be 1.1% (88,000), not 11%.');
        $this->assertEqualsWithDelta(8088000.0, (float) $quotation->total_idr, 0.01);

        // Blocked from converting to SO before R-OWN approves 20% discount
        $blockedSoRes = $this->post("/crm/quotations/{$quotation->id}/convert-to-so");
        $blockedSoRes->assertSessionHas('error');
        $this->assertSame(0, SalesOrder::where('quotation_id', $quotation->id)->count());

        // ---------------------------------------------------------------------
        // Step 4: R-OWN approves discount -> R-AM converts to SO & Shipment Project
        // ---------------------------------------------------------------------
        $this->actingAs($ownUser);
        $this->post("/crm/quotations/{$quotation->id}/approve-discount", [
            'action' => 'APPROVE',
            'notes' => 'Disetujui R-OWN untuk klien prioritas 365 hari.',
        ])->assertStatus(302);

        $quotation->refresh();
        $this->assertSame('APPROVED', $quotation->discount_approval_status);
        $this->assertSame('SENT', $quotation->status);
        $this->assertSame($ownUser->id, $quotation->approved_by_user_id);

        $this->actingAs($amUser);
        $this->post("/crm/quotations/{$quotation->id}/convert-to-so")->assertStatus(302);
        $salesOrder = SalesOrder::where('quotation_id', $quotation->id)->firstOrFail();
        $this->assertSame('CONFIRMED', $salesOrder->status);
        $this->assertEqualsWithDelta(8088000.0, (float) $salesOrder->total_amount_idr, 0.01);

        $this->post("/crm/quotations/{$quotation->id}/convert-to-project", [
            'nomor_bl_awb' => 'BL-T409-RECOVERED-01',
            'eta_date' => now()->addDays(4)->toDateString(),
            'jenis_layanan' => 'IMPORT_BC20',
        ])->assertStatus(302);

        $shipment = Shipment::where('nomor_bl_awb', 'BL-T409-RECOVERED-01')->firstOrFail();
        $this->assertSame('DOC_COLLECTING', $shipment->status_tahap);
        $this->assertSame($client->id, $shipment->client_id);

        $this->actingAs($docUser);
        $this->get("/core/document/{$shipment->id}")->assertStatus(200);
    }

    /**
     * @testdox T4-10: Pre-Funding Escrow Bypass & Multi-Deposit Partial Settlement Workflow
     */
    public function test_t4_10_pre_funding_escrow_bypass_and_multi_deposit_partial_settlement(): void
    {
        $this->seedRolesAndPermissions(true);
        $this->seedAccountingDefaults();

        $finUser = $this->createUserWithRole('R-FIN');
        $ownUser = $this->createUserWithRole('R-OWN');
        $spvUser = $this->createUserWithRole('R-DOC-SPV');
        $trfUser = $this->createUserWithRole('R-TRF');

        $client = $this->createEligibleClient(120, ['name' => 'PT ESCROW VIP T410']);
        $ceisaDoc = $this->createCeisaDocument([
            'kode_billing' => '820261128000410',
            'total_billing' => 45000000.00,
            'status' => 'BILLING',
            'status_billing' => 'UNPAID',
        ]);
        $shipment = $this->createRealisticShipment($client, null, [
            'ceisa_document_id' => $ceisaDoc->id,
            'status_tahap' => 'BILLING_ISSUED',
            'status_do' => 'DO_RELEASED',
            'nomor_do' => 'DO-T410-001',
        ]);
        $this->assignShipmentPic($shipment, $finUser, 'bill');
        $this->assignShipmentPic($shipment, $finUser, 'inv');
        $this->assignShipmentPic($shipment, $trfUser, 'pod');

        // ---------------------------------------------------------------------
        // Step 1: Client has Rp 20M FUNDS_CLEARED + Rp 25M PENDING deposits (< Rp 45M billing)
        // ---------------------------------------------------------------------
        $clearedDeposit = $this->createClientDeposit($client, 20000000, [
            'status' => 'FUNDS_CLEARED',
            'deposit_no' => 'DEP-T410-CLEARED',
        ]);
        $this->createClientDeposit($client, 25000000, [
            'status' => 'PENDING',
            'deposit_no' => 'DEP-T410-PENDING',
        ]);

        $mandiri = CashBankAccount::where('bank', 'like', '%Mandiri%')->firstOrFail();
        $bca = CashBankAccount::where('bank', 'like', '%BCA%')->firstOrFail();

        // ---------------------------------------------------------------------
        // Step 2: R-FIN attempts billing payment -> blocked (only 20M cleared < 45M)
        // ---------------------------------------------------------------------
        $this->actingAs($finUser);
        $blockedPayRes = $this->post($this->resolveCustomsBillingPayUrl($shipment), [
            'account_id' => $mandiri->id,
            'paid_date' => now()->toDateString(),
            'amount' => 45000000,
        ]);
        $this->assertNotEquals(200, $blockedPayRes->getStatusCode());
        $this->assertSame('BILLING_ISSUED', $shipment->fresh()->status_tahap);
        $this->assertSame(
            0,
            JournalEntry::where('source_type', 'CUSTOMS_BILLING')->where('source_id', $shipment->id)->count(),
            'BR-05 must block R-FIN customs billing payment when cleared escrow (20M) < billing (45M).'
        );

        // ---------------------------------------------------------------------
        // Step 3: R-OWN grants bypass -> MPN G3 payment executes (BILLING_PAID) + GL + AuditLog
        // ---------------------------------------------------------------------
        $this->actingAs($ownUser);
        $bypassPayRes = $this->post($this->resolveCustomsBillingPayUrl($shipment), [
            'account_id' => $mandiri->id,
            'paid_date' => now()->toDateString(),
            'amount' => 45000000,
            'bypass_escrow' => true,
            'bypass_reason' => 'Otorisasi Direksi: kliring Rp 25M sedang diproses bank',
        ]);
        $this->assertContains($bypassPayRes->getStatusCode(), [200, 302]);
        $bypassPayRes->assertSessionHasNoErrors();

        $this->assertSame('BILLING_PAID', $shipment->fresh()->status_tahap);
        $billingJournal = JournalEntry::where('source_type', 'CUSTOMS_BILLING')
            ->where('source_id', $shipment->id)
            ->firstOrFail();
        $this->assertJournalBalanced($billingJournal);
        $this->assertEqualsWithDelta(45000000.0, (float) $billingJournal->lines()->sum('debit'), 0.01);

        $this->assertTrue(
            AuditLog::where('actor_id', $ownUser->id)->exists(),
            'R-OWN escrow bypass must be recorded in audit_logs.'
        );

        // ---------------------------------------------------------------------
        // Step 4: SPPB -> Gate-Out -> POD generates P19 invoice (48M actuals) -> 20M deposit -> 28M final pay
        // ---------------------------------------------------------------------
        $this->actingAs($spvUser);
        $shipment->update(['status_tahap' => 'GATE_OUT', 'sppb_received' => true]);

        ShipmentOperationCost::create([
            'shipment_id' => $shipment->id,
            'cost_category' => 'LOLO',
            'vendor_name' => 'PT TPS Koja',
            'amount' => 3000000,
            'status' => 'PAID',
            'cost_date' => now()->toDateString(),
            'created_by' => $trfUser->id,
        ]);

        $this->actingAs($trfUser);
        $podRes = $this->post("/core/traffic/{$shipment->id}/deliver-pod", [
            'receiver_name' => 'Kepala Gudang T4-10',
        ]);
        $this->assertContains($podRes->getStatusCode(), [200, 302]);
        $podRes->assertSessionHasNoErrors();

        $invoice = ClientInvoice::where('shipment_id', $shipment->id)->firstOrFail();
        $this->assertEqualsWithDelta(45000000.0, (float) $invoice->talangan_pabean_idr, 0.01);
        $this->assertGreaterThanOrEqual(48000000.0, (float) $invoice->total_tagihan_idr);
        $this->assertEqualsWithDelta((float) $invoice->total_tagihan_idr, (float) $invoice->sisa_tagihan_idr, 0.01);
        $this->assertNull($shipment->fresh()->closed_at, 'Shipment must remain open until P19 invoice is settled.');

        // Deduct Rp 20,000,000 cleared deposit -> PARTIALLY_PAID, sisa_tagihan_idr reduced by 20M, closed_at still null
        $this->actingAs($finUser);
        $expectedRemaining = round((float) $invoice->total_tagihan_idr - 20000000.0, 2);

        $deductRes = $this->post('/finance/deposits/deduct', [
            'client_deposit_id' => $clearedDeposit->id,
            'invoice_id' => $invoice->id,
            'shipment_id' => $shipment->id,
            'nominal' => 20000000,
            'keterangan' => 'Potongan deposit escrow tahap 1 P19',
        ]);
        $this->assertContains($deductRes->getStatusCode(), [200, 302]);
        $deductRes->assertSessionHasNoErrors();

        $invoice->refresh();
        $this->assertSame('PARTIALLY_PAID', $invoice->status);
        $this->assertEqualsWithDelta(20000000.0, (float) $invoice->deposit_deducted_idr, 0.01);
        $this->assertEqualsWithDelta($expectedRemaining, (float) $invoice->sisa_tagihan_idr, 0.01);
        $this->assertSame(0.0, (float) $clearedDeposit->fresh()->saldo_sisa);
        $this->assertNull($shipment->fresh()->closed_at, 'Partial deposit settlement must NOT close shipment.');
        $this->assertDatabaseHas('client_deposit_usages', [
            'client_deposit_id' => $clearedDeposit->id,
            'client_invoice_id' => $invoice->id,
            'nominal_terpakai' => 20000000,
        ]);

        // Settle remaining balance via Cash/Bank -> PAID, sisa_tagihan_idr = 0, closed_at set
        $bcaBefore = (float) $bca->current_balance;
        $finalPayRes = $this->post("/finance/invoices/{$invoice->id}/pay", [
            'payment_date' => now()->toDateString(),
            'account_id' => $bca->id,
            'notes' => 'Pelunasan sisa P19 T4-10',
        ]);
        $this->assertContains($finalPayRes->getStatusCode(), [200, 302]);
        $finalPayRes->assertSessionHasNoErrors();

        $invoice->refresh();
        $this->assertSame('PAID', $invoice->status);
        $this->assertEqualsWithDelta(0.0, (float) $invoice->sisa_tagihan_idr, 0.01);
        $this->assertNotNull($shipment->fresh()->closed_at, 'Full P19 settlement must close shipment.');
        $this->assertEqualsWithDelta(
            $bcaBefore + $expectedRemaining,
            (float) $bca->fresh()->current_balance,
            0.01,
            'Final settlement must post only remaining unpaid balance (not full total again) into Cash/Bank.'
        );

        $this->assertAllJournalsBalanced();
    }

    /**
     * @testdox T4-11: Live Radar Telemetry, Vessel Delay & Multi-Channel Division Notification Workflow
     */
    public function test_t4_11_live_radar_telemetry_vessel_delay_and_multi_channel_division_notification(): void
    {
        $this->seedRolesAndPermissions(true);
        $this->seedAccountingDefaults();
        $this->fakeAllExternalApis();
        $this->fakeMailAndNotifications();

        $trfUser = $this->createUserWithRole('R-TRF', ['name' => 'Traffic Radar T4-11']);
        $mgrUser = $this->createUserWithRole('R-MGR', ['name' => 'Manager Radar T4-11']);
        $this->createUserWithRole('R-CS', ['name' => 'CS Radar T4-11']);
        $this->createUserWithRole('R-ADM', ['name' => 'Admin Radar T4-11']);

        $client = $this->createEligibleClient(120, [
            'name' => 'PT RADAR MONITOR T411',
            'email' => 'ops@radarmonitor-t411.test',
        ]);

        // ---------------------------------------------------------------------
        // Step 1: Air & Sea shipments run tracking:sync-live-eta + live-detect
        // ---------------------------------------------------------------------
        $airShipment = $this->createRealisticShipment($client, null, [
            'project_no' => 'SHP-T411-AIR-01',
            'status_tahap' => 'DO_PROCESSING',
            'nomor_bl_awb' => '126-88114411',
            'nama_kapal' => 'Garuda Indonesia Cargo',
            'voyage_no' => 'GA881',
            'pelabuhan_muat' => 'SIN',
            'pelabuhan_bongkar' => 'CGK',
            'eta_date' => null,
            'actual_arrival_date' => null,
        ]);

        $seaShipment = $this->createRealisticShipment($client, null, [
            'project_no' => 'SHP-T411-SEA-02',
            'status_tahap' => 'DO_PROCESSING',
            'nomor_bl_awb' => 'COSU-T411-SEA-02',
            'nama_kapal' => 'MV COSCO PRIOK',
            'voyage_no' => 'V.2611E',
            'pelabuhan_muat' => 'CNSHA',
            'pelabuhan_bongkar' => 'IDTPP',
            'eta_date' => now()->addDays(2),
            'free_time_expired_at' => now()->addDays(1),
            'actual_arrival_date' => null,
        ]);

        $this->artisan('tracking:sync-live-eta')->assertExitCode(0);

        $this->actingAs($trfUser);
        $airDetect = $this->postJson("/core/traffic/{$airShipment->id}/live-detect");
        $airDetect->assertStatus(200)->assertJsonPath('data.mode', 'AIR');
        $this->assertMatchesRegularExpression('/(Live Telemetry|OpenSky)/i', (string) $airDetect->json('data.source'));

        $seaDetect = $this->postJson("/core/traffic/{$seaShipment->id}/live-detect");
        $seaDetect->assertStatus(200)->assertJsonPath('data.mode', 'SEA');
        $seaSource = (string) $seaDetect->json('data.source');
        $this->assertStringContainsStringIgnoringCase('Estimated', $seaSource);
        $this->assertStringNotContainsStringIgnoringCase('Global Marine AIS', $seaSource);

        // ---------------------------------------------------------------------
        // Step 2: ShipmentEvent records persisted for both Air and Sea
        // ---------------------------------------------------------------------
        $this->assertGreaterThanOrEqual(1, ShipmentEvent::where('shipment_id', $airShipment->id)->count());
        $this->assertGreaterThanOrEqual(1, ShipmentEvent::where('shipment_id', $seaShipment->id)->count());

        // ---------------------------------------------------------------------
        // Step 3: Vessel ETA slips past free-time window -> R-TRF previews & sends Traffic ETA notice
        // ---------------------------------------------------------------------
        $seaShipment->update([
            'eta_date' => now()->addDays(5),
            'free_time_expired_at' => now()->addDays(2),
            'catatan' => 'Kapal mengalami keterlambatan sandar (delay) melebihi jendela free time.',
        ]);

        $previewRes = $this->get("/emails/preview/traffic/{$seaShipment->id}");
        $previewRes->assertStatus(200);
        $previewRes->assertSee($seaShipment->project_no);

        $sendRes = $this->postJson("/core/traffic/{$seaShipment->id}/send-eta-email", [
            'recipient_email' => 'ops@radarmonitor-t411.test',
            'custom_notes' => 'Pemberitahuan keterlambatan ETA kapal melebihi batas free time.',
        ]);
        $sendRes->assertStatus(200)->assertJsonPath('success', true);

        $sentCount = count(Mail::sent(Mailable::class)) + count(Mail::queued(Mailable::class));
        $this->assertGreaterThanOrEqual(1, $sentCount, 'Traffic ETA email must be dispatched.');

        // ---------------------------------------------------------------------
        // Step 4: R-MGR inspects /core/tracking (real sla_rate & on_leave) and /reports/division
        // ---------------------------------------------------------------------
        $leaveOfficer = $this->createUserWithRole('R-DOC', ['name' => 'Officer Cuti T4-11']);
        $leaveEmp = $this->createEmployeeForUser($leaveOfficer);
        LeaveRequest::create([
            'employee_id' => $leaveEmp->id,
            'kind' => 'TAHUNAN',
            'from_date' => now()->subDay()->toDateString(),
            'to_date' => now()->addDay()->toDateString(),
            'status' => 'APPROVED',
        ]);

        $slaOfficer = $this->createUserWithRole('R-DOC', ['name' => 'Officer SLA T4-11']);
        $this->createEmployeeForUser($slaOfficer);
        DB::table('shipments')->where('id', $seaShipment->id)->update(['updated_at' => now()->subHours(12)]);
        $this->assignShipmentPic($seaShipment, $slaOfficer, 'doc');
        $this->assignShipmentPic($airShipment, $slaOfficer, 'doc');

        $this->actingAs($mgrUser);
        $trackingRes = $this->get('/core/tracking?mode=matrix');
        $trackingRes->assertStatus(200);
        $workloads = collect($trackingRes->viewData('workloads'));

        $leaveEntry = $workloads->first(fn ($w) => $w['user']->id === $leaveOfficer->id);
        $slaEntry = $workloads->first(fn ($w) => $w['user']->id === $slaOfficer->id);

        $this->assertNotNull($leaveEntry);
        $this->assertTrue((bool) $leaveEntry['on_leave'], 'Officer on APPROVED leave must have on_leave=true.');
        $this->assertNotNull($slaEntry);
        $this->assertEquals(50, (int) round((float) $slaEntry['sla_rate']), 'SLA rate must be computed (50%), not hardcoded 95.');

        $divisionRes = $this->get('/reports/division');
        $divisionRes->assertStatus(200);
        $this->assertGreaterThanOrEqual(2, (int) $divisionRes->viewData('totalShipments'));
    }

    /**
     * @testdox T4-12: Task Delegation (To-Do F23) & Division Reporting Operational Loop
     */
    public function test_t4_12_task_delegation_todo_f23_and_division_reporting_operational_loop(): void
    {
        $this->seedRolesAndPermissions(true);
        $this->seedAccountingDefaults();

        $mgrUser = $this->createUserWithRole('R-MGR', ['name' => 'Manager Todo T4-12']);
        $docUser = $this->createUserWithRole('R-DOC', ['name' => 'Doc Todo T4-12']);
        $doUser = $this->createUserWithRole('R-DO', ['name' => 'DO Todo T4-12']);
        $ownUser = $this->createUserWithRole('R-OWN', ['name' => 'Owner Todo T4-12']);

        $shipment = $this->createRealisticShipment(null, null, [
            'project_no' => 'SHP-T412-TODO-01',
            'status_tahap' => 'DO_PROCESSING',
            'status_do' => 'DO_REQUESTED',
        ]);

        // ---------------------------------------------------------------------
        // Step 1: R-MGR creates URGENT To-Do linked to Shipment with checklist items
        // ---------------------------------------------------------------------
        $this->actingAs($mgrUser);
        $this->get('/todos')->assertStatus(200);

        $this->post('/todos/store', [
            'title' => 'Tebus & Rilis DO Prioritas T4-12',
            'description' => 'Verifikasi BL & rilis Delivery Order sebelum cut-off pelayaran',
            'priority' => 'URGENT',
            'category' => 'DO',
            'due_date' => now()->addDay()->toDateString(),
            'assigned_to_user_id' => $docUser->id,
            'shipment_id' => $shipment->id,
            'checklist_items' => [
                'Verifikasi kelengkapan B/L & surat kuasa',
                'Konfirmasi bukti bayar DO pelayaran',
            ],
        ])->assertStatus(302);

        $todo = Todo::where('shipment_id', $shipment->id)->where('priority', 'URGENT')->firstOrFail();
        $this->assertSame($docUser->id, $todo->assigned_to_user_id);
        $this->assertSame('TODO', $todo->status);
        $checklists = TodoChecklist::where('todo_id', $todo->id)->get();
        $this->assertCount(2, $checklists);

        // ---------------------------------------------------------------------
        // Step 2: R-DOC toggles checklist item & delegates To-Do to R-DO
        // ---------------------------------------------------------------------
        $this->actingAs($docUser);
        $todoPage = $this->get('/todos?scope=my_tasks');
        $todoPage->assertStatus(200);
        $todoPage->assertSee('/toggle-checklist');
        $todoPage->assertSee('/delegate');

        $firstChecklist = $checklists->first();
        $this->postJson("/todos/{$firstChecklist->id}/toggle-checklist")
            ->assertStatus(200)
            ->assertJson(['success' => true, 'is_completed' => true]);
        $this->assertTrue((bool) $firstChecklist->fresh()->is_completed);

        $this->post("/todos/{$todo->id}/delegate", [
            'assigned_to_user_id' => $doUser->id,
            'reason' => 'BL sudah terverifikasi, lanjut penebusan DO oleh Tim DO',
        ])->assertStatus(302);

        $this->assertSame($doUser->id, $todo->fresh()->assigned_to_user_id);

        // ---------------------------------------------------------------------
        // Step 3: R-DO completes To-Do (DONE) & releases DO with private PDF
        // ---------------------------------------------------------------------
        $this->actingAs($doUser);
        $this->postJson("/todos/{$todo->id}/status", ['status' => 'DONE'])
            ->assertStatus(200)
            ->assertJson(['success' => true, 'status' => 'DONE']);
        $this->assertSame('DONE', $todo->fresh()->status);
        $this->assertNotNull($todo->fresh()->completed_at);

        $doPdf = $this->makeFakePdfUpload('do_released_t412.pdf', 'DELIVERY ORDER DO-T412-999');
        $releaseRes = $this->post("/core/do/{$shipment->id}/release-do", [
            'do_number' => 'DO-T412-999',
            'do_expired_at' => now()->addDays(7)->toDateString(),
            'do_file' => $doPdf,
        ]);
        $releaseRes->assertStatus(302);
        $releaseRes->assertSessionHasNoErrors();

        $freshShipment = $shipment->fresh();
        $this->assertSame('DO_RELEASED', $freshShipment->status_do);
        $this->assertSame('DO-T412-999', $freshShipment->nomor_do);

        // ---------------------------------------------------------------------
        // Step 4: R-OWN reviews /reports/division & exports CSV
        // ---------------------------------------------------------------------
        $this->actingAs($ownUser);
        $reportRes = $this->get('/reports/division');
        $reportRes->assertStatus(200);

        $exportDoc = $this->get('/reports/division/export?division=document');
        $exportDoc->assertStatus(200);
        $csvDoc = $exportDoc->streamedContent();
        $this->assertStringContainsString('SHP-T412-TODO-01', $csvDoc);

        $exportTraffic = $this->get('/reports/division/export?division=traffic');
        $exportTraffic->assertStatus(200);
        $this->assertStringContainsString('SHP-T412-TODO-01', $exportTraffic->streamedContent());
    }

    /**
     * @testdox T4-13: Rollback Draft & Post-CEISA Edit Governance (workflow.rollback_stage & document.edit_after_ceisa)
     */
    public function test_t4_13_rollback_draft_and_post_ceisa_edit_governance(): void
    {
        $this->seedRolesAndPermissions(true);
        $this->fakeCeisa([
            'config' => ['mock_mode' => false, 'read_only' => false],
        ]);

        $docUser = $this->createUserWithRole('R-DOC', ['name' => 'Doc T4-13']);
        $spvUser = $this->createUserWithRole('R-DOC-SPV', ['name' => 'SPV T4-13']);
        $finUser = $this->createUserWithRole('R-FIN', ['name' => 'Fin T4-13']);

        $this->seedHsCodeWithRegulation('8452.29.00', ['description' => 'Mesin jahit industri']);
        $this->seedHsCodeWithRegulation('8452.90.00', ['description' => 'Suku cadang mesin jahit']);

        $client = $this->createEligibleClient(120, ['name' => 'PT GOVERNANCE T413']);
        $shipment = $this->createRealisticShipment($client, null, [
            'status_tahap' => 'DRAFT_REVIEW',
        ]);
        $this->assignShipmentPic($shipment, $finUser, 'bill');

        // ---------------------------------------------------------------------
        // Step 1: R-DOC drafts BC 2.0, R-DOC-SPV submits to CEISA (SUBMITTED, pre-billing)
        // ---------------------------------------------------------------------
        $this->actingAs($docUser);
        $this->post('/bc-20', [
            'shipment_id' => $shipment->id,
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
            'invoice_no' => 'INV-T413-001',
            'invoice_date' => now()->toDateString(),
            'nama_sarana_pengangkut' => 'MV COSCO PRIOK',
            'pelabuhan_muat' => 'CNSHA',
            'pelabuhan_bongkar' => 'IDTPP',
            'barang' => [
                [
                    'hs_code' => '84522900',
                    'uraian' => 'Mesin jahit industri',
                    'jumlah' => 50,
                    'satuan' => 'UNIT',
                    'netto' => 7800,
                    'cif' => 25550,
                ],
            ],
        ])->assertStatus(302);

        $bc20 = $shipment->fresh()->ceisaDocument;
        $this->assertNotNull($bc20);
        $this->assertSame('DRAFT', $bc20->status);

        $this->actingAs($spvUser);
        $this->post("/bc-20/{$bc20->id}/submit")->assertStatus(302);
        $bc20->refresh();
        $this->assertSame('SUBMITTED', $bc20->status);
        $this->assertFalse($bc20->isBillingLocked(), 'Pre-billing SUBMITTED document must NOT be billing-locked.');
        $shipment->update(['status_tahap' => 'CEISA_SUBMITTED']);

        // ---------------------------------------------------------------------
        // Step 2: R-DOC & R-FIN blocked (403) from rollback-stage and reopen-draft
        // ---------------------------------------------------------------------
        $this->actingAs($docUser);
        $this->post("/core/document/{$shipment->id}/rollback-stage", [
            'target_stage' => 'DRAFT_REVIEW',
            'alasan' => 'Percobaan tanpa izin rollback',
        ])->assertStatus(403);
        $this->post("/bc-20/{$bc20->id}/reopen-draft")->assertStatus(403);

        $this->actingAs($finUser);
        $this->post("/core/document/{$shipment->id}/rollback-stage", [
            'target_stage' => 'DRAFT_REVIEW',
        ])->assertStatus(403);

        // ---------------------------------------------------------------------
        // Step 3: R-DOC-SPV rolls back stage, reopens draft, edits HS/weight, and re-submits
        // ---------------------------------------------------------------------
        $this->actingAs($spvUser);
        $this->post("/core/document/{$shipment->id}/rollback-stage", [
            'target_stage' => 'DRAFT_REVIEW',
            'alasan' => 'Koreksi pos tarif HS dan berat netto sebelum terbit billing',
            'reopen_ceisa_draft' => true,
        ])->assertStatus(302)->assertSessionHas('success');

        $this->assertSame('DRAFT_REVIEW', $shipment->fresh()->status_tahap);
        $this->assertSame('DRAFT', $bc20->fresh()->status);

        // Verify explicit reopen-draft endpoint also succeeds after a SUBMITTED transition
        $bc20->update(['status' => 'SUBMITTED']);
        $this->post("/bc-20/{$bc20->id}/reopen-draft")->assertStatus(302)->assertSessionHas('success');
        $this->assertSame('DRAFT', $bc20->fresh()->status);

        $this->put("/bc-20/{$bc20->id}", [
            'kode_kantor' => '040300',
            'ndbm_kurs' => 15850,
            'kode_valuta' => 'USD',
            'fob' => 25000,
            'freight' => 500,
            'asuransi' => 50,
            'bruto' => 8650,
            'netto' => 7950,
            'supplier_nama' => 'SHENZHEN EXPORT CO LTD',
            'supplier_negara' => 'CN',
            'invoice_no' => 'INV-T413-001',
            'invoice_date' => now()->toDateString(),
            'nama_sarana_pengangkut' => 'MV COSCO PRIOK',
            'pelabuhan_muat' => 'CNSHA',
            'pelabuhan_bongkar' => 'IDTPP',
            'barang' => [
                [
                    'hs_code' => '84529000',
                    'uraian' => 'Suku cadang mesin jahit industri',
                    'jumlah' => 50,
                    'satuan' => 'KGM',
                    'netto' => 7950,
                    'cif' => 25550,
                ],
            ],
        ])->assertStatus(302);

        $this->assertEqualsWithDelta(8650.0, (float) $bc20->fresh()->total_bruto, 0.01);
        $this->assertEqualsWithDelta(7950.0, (float) $bc20->fresh()->total_netto, 0.01);

        $this->post("/bc-20/{$bc20->id}/submit")->assertStatus(302);
        $this->assertSame('SUBMITTED', $bc20->fresh()->status);

        // ---------------------------------------------------------------------
        // Step 4: After BILLING_ISSUED, DELETE and pre-billing rollback are blocked (isBillingLocked() == true)
        // ---------------------------------------------------------------------
        $bc20->update([
            'status' => 'BILLING',
            'kode_billing' => '820261128000413',
            'total_billing' => 42000000,
        ]);
        $shipment->update([
            'status_tahap' => 'BILLING_ISSUED',
            'billing_code' => '820261128000413',
        ]);

        $this->assertTrue($bc20->fresh()->isBillingLocked());

        $delRes = $this->deleteJson("/core/document/{$shipment->id}");
        $this->assertContains($delRes->getStatusCode(), [403, 422]);
        $this->assertNotNull(Shipment::find($shipment->id), 'Billing-locked shipment must NEVER be deleted.');
        $this->assertNotNull(CeisaDocument::find($bc20->id), 'Billing-locked CeisaDocument must NEVER be deleted.');

        $lockedRollbackRes = $this->post("/core/document/{$shipment->id}/rollback-stage", [
            'target_stage' => 'DRAFT_REVIEW',
            'alasan' => 'Harus ditolak karena sudah BILLING_ISSUED',
        ]);
        $lockedRollbackRes->assertSessionHas('error');
        $this->assertSame('BILLING_ISSUED', $shipment->fresh()->status_tahap);
    }

    /**
     * @testdox T4-14: Security Incident Containment & Multi-Vector Attack Resistance Journey
     */
    public function test_t4_14_security_incident_containment_and_multi_vector_attack_resistance(): void
    {
        $this->seedRolesAndPermissions(true);

        $admUser = $this->createUserWithRole('R-ADM', ['name' => 'SecAdmin T4-14']);
        $fldUser = $this->createUserWithRole('R-FLD', ['name' => 'Compromised FLD T4-14']);
        $victimUser = $this->createUserWithRole('R-DOC', ['name' => 'Victim DOC T4-14']);

        $victimEmployee = $this->createEmployeeForUser($victimUser, ['full_name' => 'Korban IDOR T4-14']);
        $this->createEmployeeForUser($fldUser, ['full_name' => 'Akun FLD T4-14']);

        Storage::disk('private')->put('shipment_docs/confidential_t414.pdf', $this->makeFakePdfBytes('CONFIDENTIAL'));
        Storage::disk('private')->put('biometrics/victim_face_t414.png', $this->makeFakePngBytes());

        $client = $this->createEligibleClient(120, ['name' => 'PT TARGET PORTAL SECRET T414']);
        $shipment = $this->createRealisticShipment($client, null, [
            'project_no' => 'SHP-SECRET-T414-001',
            'nomor_bl_awb' => 'BL-SECRET-T414-001',
        ]);
        $shipment->generatePortalToken(7);

        $bill = VendorBill::create([
            'vendor_type' => 'TRUCKING',
            'shipment_id' => $shipment->id,
            'ref_no' => 'VB-SEC-T414',
            'amount' => 15000000,
            'due_date' => now()->addDays(5)->toDateString(),
            'status' => 'PENDING',
        ]);
        $quotation = Quotation::create([
            'quotation_no' => 'QUO-SEC-T414',
            'client_id' => $client->id,
            'tanggal' => now()->toDateString(),
            'valid_until' => now()->addDays(15)->toDateString(),
            'pelabuhan_asal' => 'CNSHA',
            'pelabuhan_tujuan' => 'IDTPP',
            'rincian_biaya' => [['description' => 'Jasa PPJK Security Probe', 'amount' => 10000000]],
            'subtotal_idr' => 10000000,
            'ppn_idr' => 110000,
            'total_idr' => 10110000,
            'status' => 'ACCEPTED',
            'created_by_user_id' => $victimUser->id,
        ]);

        // ---------------------------------------------------------------------
        // Step 1: Unauthenticated external probes
        // ---------------------------------------------------------------------
        auth()->logout();

        $portalRes = $this->get('/portal');
        $this->assertContains($portalRes->getStatusCode(), [200, 404]);
        $portalRes->assertDontSee('SHP-SECRET-T414-001');
        $portalRes->assertDontSee('BL-SECRET-T414-001');
        $portalRes->assertDontSee('PT TARGET PORTAL SECRET T414');

        $uuidUploadProbe = $this->post("/portal/{$shipment->id}/upload", [
            'document_type' => 'INVOICE',
            'document_file' => $this->makeFakePdfUpload('rogue.pdf', 'ROGUE'),
        ]);
        $this->assertContains($uuidUploadProbe->getStatusCode(), [401, 403, 404, 405]);

        $this->postJson('/api/mcp/execute', ['tool' => 'customs_check_hs_code', 'arguments' => ['query' => '8452']])
            ->assertStatus(401);

        $this->getJson('/api/v1/ceisa/kurs/USD')->assertStatus(401);

        $ceisaWebhookNoSecret = $this->postJson('/api/v1/ceisa/webhook', ['nomorAju' => '04032001234520261128000999']);
        $this->assertContains($ceisaWebhookNoSecret->getStatusCode(), [401, 403]);

        $waBadHmac = $this->postJson('/api/webhook/whatsapp', ['entry' => []], [
            'X-Hub-Signature-256' => 'sha256=' . str_repeat('0', 64),
        ]);
        $this->assertContains($waBadHmac->getStatusCode(), [401, 403]);

        $privateStorageProbe = $this->get('/storage/shipment_docs/confidential_t414.pdf');
        $this->assertContains($privateStorageProbe->getStatusCode(), [403, 404]);
        $this->get("/private/biometrics/{$victimEmployee->id}")->assertStatus(302);

        // ---------------------------------------------------------------------
        // Step 2: Compromised low-privilege R-FLD horizontal & vertical escalation probes
        // ---------------------------------------------------------------------
        $this->actingAs($fldUser);

        // IDOR + spoofed face_match on victim employee
        $this->post('/hrm/attendance/clock', [
            'employee_id' => $victimEmployee->id,
            'kind' => 'CLOCK_IN',
            'lat' => -6.2297,
            'lng' => 106.8294,
            'face_match' => 0.99,
        ])->assertStatus(403);
        $this->assertSame(0, AttendanceLog::where('employee_id', $victimEmployee->id)->count());

        // Vertical privilege escalations
        $this->post("/finance/bills/{$bill->id}/approve")->assertStatus(403);
        $this->assertSame('PENDING', $bill->fresh()->status);

        $this->post("/crm/quotations/{$quotation->id}/convert-to-invoice")->assertStatus(403);
        $this->assertSame(0, ClientInvoice::where('quotation_id', $quotation->id)->count());

        $this->get('/reports/division')->assertStatus(403);

        $this->post('/settings/templates', [
            'name' => 'Rogue Template',
            'category' => 'EMAIL',
        ])->assertStatus(403);

        // Executable PHP upload attempt to batch import
        $phpShell = UploadedFile::fake()->create('shell.php', 4, 'application/x-php');
        $phpUploadRes = $this->post('/core/import/store', [
            'type' => 'IMPORT',
            'files' => [$phpShell],
        ]);
        $this->assertContains($phpUploadRes->getStatusCode(), [302, 403, 422]);
        $this->assertSame(0, ImportBatch::count());

        // ---------------------------------------------------------------------
        // Step 3: R-ADM inspects audit_logs & runs session:reset-weekly-monday --force
        // ---------------------------------------------------------------------
        if (Schema::hasTable('sessions')) {
            DB::table('sessions')->insert([
                [
                    'id' => 'compromised-sess-t414-a',
                    'user_id' => $fldUser->id,
                    'ip_address' => '203.0.113.55',
                    'user_agent' => 'AttackerBot/1.0',
                    'payload' => base64_encode('session-payload'),
                    'last_activity' => now()->timestamp,
                ],
                [
                    'id' => 'compromised-sess-t414-b',
                    'user_id' => $victimUser->id,
                    'ip_address' => '203.0.113.56',
                    'user_agent' => 'Mozilla/5.0',
                    'payload' => base64_encode('session-payload'),
                    'last_activity' => now()->timestamp,
                ],
            ]);
            $this->assertGreaterThanOrEqual(2, DB::table('sessions')->count());
        }

        $this->actingAs($admUser);
        $this->assertTrue(AuditLog::count() >= 1, 'Security-sensitive events must persist in audit_logs.');

        $this->artisan('session:reset-weekly-monday', ['--force' => true])->assertExitCode(0);
        if (Schema::hasTable('sessions')) {
            $this->assertSame(0, DB::table('sessions')->count(), 'Forced weekly reset must wipe all active sessions.');
        }
    }

    /**
     * @testdox T4-15: Vendor Bill AP Lifecycle Across All 4 Categories (SHIPPING_LINE, TRUCKING, TPS, CUSTOMS) + Cash/Bank Reconciliation
     */
    public function test_t4_15_vendor_bill_ap_lifecycle_all_four_categories_and_cash_bank_reconciliation(): void
    {
        $this->seedRolesAndPermissions(true);
        $this->seedAccountingDefaults();

        $doUser = $this->createUserWithRole('R-DO', ['name' => 'DO Vendor T4-15']);
        $finUser = $this->createUserWithRole('R-FIN', ['name' => 'FIN AP T4-15']);
        $ownUser = $this->createUserWithRole('R-OWN', ['name' => 'OWN AP T4-15']);

        // ---------------------------------------------------------------------
        // Step 1: R-DO registers Shipping Line & Trucking vendors
        // ---------------------------------------------------------------------
        $this->actingAs($doUser);
        $this->post('/vendors', [
            'name' => 'PT PELAYARAN NUSANTARA T415',
            'pic_name' => 'Budi Line',
            'pic_email' => 'line@t415.test',
        ])->assertStatus(302);

        $this->post('/vendors', [
            'name' => 'PT TRUCKING PRIOK T415',
            'pic_name' => 'Andi Truck',
            'pic_email' => 'truck@t415.test',
        ])->assertStatus(302);

        $lineVendor = ShippingVendor::where('name', 'PT PELAYARAN NUSANTARA T415')->firstOrFail();
        $shipment = $this->createRealisticShipment(null, $lineVendor);
        $this->assignShipmentPic($shipment, $finUser, 'bill');

        // ---------------------------------------------------------------------
        // Step 2: R-FIN records 4 vendor bills across all 4 categories
        // ---------------------------------------------------------------------
        $this->actingAs($finUser);
        $dueDate = now()->addDays(7)->toDateString();

        $billsSpec = [
            ['vendor_type' => 'SHIPPING_LINE', 'ref_no' => 'VB-T415-LINE', 'amount' => 8500000, 'expected_status' => 'APPROVED'],
            ['vendor_type' => 'TPS', 'ref_no' => 'VB-T415-TPS', 'amount' => 4000000, 'expected_status' => 'APPROVED'],
            ['vendor_type' => 'TRUCKING', 'ref_no' => 'VB-T415-TRUCK', 'amount' => 15000000, 'expected_status' => 'PENDING'],
            ['vendor_type' => 'CUSTOMS', 'ref_no' => 'VB-T415-CUST', 'amount' => 2000000, 'expected_status' => 'APPROVED'],
        ];

        $bills = [];
        foreach ($billsSpec as $spec) {
            $res = $this->post('/finance/bills/store', [
                'vendor_type' => $spec['vendor_type'],
                'shipment_id' => $shipment->id,
                'ref_no' => $spec['ref_no'],
                'amount' => $spec['amount'],
                'due_date' => $dueDate,
            ]);
            $this->assertContains($res->getStatusCode(), [200, 302]);
            $res->assertSessionHasNoErrors();

            $bill = VendorBill::where('ref_no', $spec['ref_no'])->firstOrFail();
            $this->assertSame($spec['expected_status'], $bill->status);
            $bills[$spec['vendor_type']] = $bill;
        }

        // ---------------------------------------------------------------------
        // Step 3: R-FIN blocked (403) approving >10M Trucking bill; R-OWN approves (APPROVED)
        // ---------------------------------------------------------------------
        $truckBill = $bills['TRUCKING'];
        $this->post("/finance/bills/{$truckBill->id}/approve")->assertStatus(403);
        $this->assertSame('PENDING', $truckBill->fresh()->status);

        $this->actingAs($ownUser);
        $this->post("/finance/bills/{$truckBill->id}/approve", [
            'reason' => 'Disetujui R-OWN sesuai BR-01',
        ])->assertStatus(302);
        $this->assertSame('APPROVED', $truckBill->fresh()->status);
        $this->assertSame($ownUser->id, $truckBill->fresh()->approved_by_id);

        // ---------------------------------------------------------------------
        // Step 4: R-FIN pays all 4 bills, executes inter-bank transfer, and reconciles statement
        // ---------------------------------------------------------------------
        $this->actingAs($finUser);
        $bca = CashBankAccount::where('bank', 'like', '%BCA%')->firstOrFail();
        $mandiri = CashBankAccount::where('bank', 'like', '%Mandiri%')->firstOrFail();
        $bcaStart = (float) $bca->current_balance;
        $mandiriStart = (float) $mandiri->current_balance;

        $totalBillsPaid = 0.0;
        foreach ($bills as $category => $bill) {
            $payRes = $this->post("/finance/bills/{$bill->id}/pay", [
                'account_id' => $bca->id,
                'paid_at' => now()->toDateString(),
                'payment_ref' => "TRF-{$category}-T415",
            ]);
            $this->assertContains($payRes->getStatusCode(), [200, 302]);
            $payRes->assertSessionHasNoErrors();
            $this->assertSame('PAID', $bill->fresh()->status);
            $this->assertDatabaseHas('vendor_payments', [
                'bill_id' => $bill->id,
                'account_id' => $bca->id,
                'amount' => $bill->amount,
            ]);
            $totalBillsPaid += (float) $bill->amount;
        }
        $this->assertEqualsWithDelta(29500000.0, $totalBillsPaid, 0.01);

        // Inter-bank transfer Rp 10,000,000 from Mandiri -> BCA
        $transferRes = $this->post('/finance/cash-bank/transfer', [
            'from_account_id' => $mandiri->id,
            'to_account_id' => $bca->id,
            'amount' => 10000000,
            'transfer_date' => now()->toDateString(),
            'notes' => 'Replenish rekening operasional BCA',
        ]);
        $transferRes->assertStatus(302);
        $transferRes->assertSessionHasNoErrors();

        $this->assertEqualsWithDelta($mandiriStart - 10000000.0, (float) $mandiri->fresh()->current_balance, 0.01);
        $this->assertEqualsWithDelta($bcaStart - 29500000.0 + 10000000.0, (float) $bca->fresh()->current_balance, 0.01);

        // Record manual bank statement adjustment and reconcile it
        $this->post('/finance/cash-bank/transactions', [
            'account_id' => $bca->id,
            'type' => 'IN',
            'amount' => 500000,
            'trx_date' => now()->toDateString(),
            'description' => 'Bunga giro bank T4-15',
        ])->assertStatus(302);

        $unreconciledTrx = CashBankTransaction::where('account_id', $bca->id)
            ->where('description', 'Bunga giro bank T4-15')
            ->firstOrFail();
        $this->assertFalse((bool) $unreconciledTrx->reconciled);

        $this->post("/finance/cash-bank/transactions/{$unreconciledTrx->id}/reconcile")->assertStatus(302);
        $this->assertTrue((bool) $unreconciledTrx->fresh()->reconciled);

        $this->assertAllJournalsBalanced();
    }

    /**
     * @testdox T4-16: Disaster Recovery, Clean Migration, Timezone Scheduling & Full Test Gate Verification
     */
    public function test_t4_16_disaster_recovery_clean_migration_timezone_scheduling_and_full_test_gate(): void
    {
        // ---------------------------------------------------------------------
        // Step 1: Clean migration & seeding on isolated SQLite connection + FK check
        // ---------------------------------------------------------------------
        $this->withIsolatedSqliteConnection('sqlite_t4_16_recovery', function (string $conn): void {
            $exitCode = Artisan::call('migrate:fresh', [
                '--seed' => true,
                '--database' => $conn,
                '--force' => true,
            ]);

            $this->assertSame(0, $exitCode, 'migrate:fresh --seed must exit 0. Output: ' . Artisan::output());
            $this->assertSame(12, Role::count(), 'All 12 official roles must be seeded.');
            $this->assertGreaterThanOrEqual(37, Permission::count(), 'All 37+ permissions must be seeded.');
            $this->assertGreaterThan(0, SystemSetting::count());
            $this->assertGreaterThanOrEqual(5, HsCode::count());

            foreach (['shipments', 'ceisa_documents', 'client_invoices', 'vendor_bills', 'todos', 'sales_orders', 'sales_visits', 'employees'] as $table) {
                $this->assertTrue(Schema::hasTable($table), "Consolidated table '{$table}' must exist after fresh migration.");
            }
        });

        // ---------------------------------------------------------------------
        // Step 2: Verify Asia/Jakarta WIB timezone & all 5 scheduled commands
        // ---------------------------------------------------------------------
        $this->assertSame('Asia/Jakarta', config('app.timezone'));

        $envExamplePath = base_path('.env.example');
        $this->assertFileExists($envExamplePath, '.env.example must exist at repository root.');
        $this->assertMatchesRegularExpression(
            '/^APP_TIMEZONE\s*=\s*["\']?Asia\/Jakarta["\']?/m',
            (string) file_get_contents($envExamplePath)
        );

        $schedule = $this->app->make(Schedule::class);
        $events = collect($schedule->events());

        $expectedSchedules = [
            'session:reset-weekly-monday' => '1 0 * * 1',
            'backup:archive-10yr' => '0 1 * * *',
            'biometric:purge-expired' => '0 2 * * *',
            'shipment:check-demurrage' => '30 7 * * *',
            'tracking:sync-live-eta' => '0 * * * *',
        ];

        foreach ($expectedSchedules as $cmd => $cronExpr) {
            $event = $events->first(fn ($e) => str_contains((string) $e->command, $cmd));
            $this->assertNotNull($event, "Scheduled command '{$cmd}' must be registered.");
            $this->assertSame($cronExpr, $event->expression, "Cron expression mismatch for '{$cmd}'.");
            $this->assertSame('Asia/Jakarta', $event->timezone, "Timezone for '{$cmd}' must be Asia/Jakarta.");
        }

        Artisan::call('schedule:list', ['--json' => true]);
        $scheduleOutput = str_replace('\\/', '/', Artisan::output());
        $this->assertStringContainsString('Asia/Jakarta', $scheduleOutput);

        // ---------------------------------------------------------------------
        // Step 3: Run backup:archive-10yr --type=all on Laravel 13 (no getDoctrineSchemaManager)
        // ---------------------------------------------------------------------
        $backupSource = (string) file_get_contents(app_path('Console/Commands/BackupSystemArchiveCommand.php'));
        $this->assertStringNotContainsString('getDoctrineSchemaManager', $backupSource);

        $archiveBase = storage_path('app/backups/archive_10yr');
        $beforeFiles = $this->snapshotRelativeFiles($archiveBase);
        $manifestExistedBefore = file_exists($archiveBase . '/manifest_retention_10yr.json');
        $manifestBackup = $manifestExistedBefore ? file_get_contents($archiveBase . '/manifest_retention_10yr.json') : null;

        Storage::disk('private')->put('shipment_docs/t416_dr_probe.pdf', $this->makeFakePdfBytes('T4-16 DISASTER RECOVERY'));

        try {
            $backupExit = Artisan::call('backup:archive-10yr', ['--type' => 'all']);
            $backupOut = Artisan::output();
            $this->assertSame(0, $backupExit, "backup:archive-10yr --type=all must exit 0. Output:\n{$backupOut}");
            $this->assertStringNotContainsString('[ERR]', $backupOut);

            $manifestPath = $archiveBase . '/manifest_retention_10yr.json';
            $this->assertFileExists($manifestPath);
            $manifest = json_decode((string) file_get_contents($manifestPath), true);
            $this->assertIsArray($manifest);
            $this->assertSame('VERIFIED_ACTIVE', $manifest[0]['status'] ?? null);

            $newDbFiles = array_values(array_diff($this->snapshotRelativeFiles($archiveBase . '/database'), $beforeFiles));
            $this->assertNotEmpty($newDbFiles, '10-year archive must create a database dump file.');
            $this->assertGreaterThan(0, filesize($newDbFiles[0]));
        } finally {
            $afterAll = $this->snapshotRelativeFiles($archiveBase);
            foreach (array_diff($afterAll, $beforeFiles) as $created) {
                @unlink($created);
            }
            if ($manifestExistedBefore && $manifestBackup !== null) {
                @file_put_contents($archiveBase . '/manifest_retention_10yr.json', $manifestBackup);
            }
        }

        // ---------------------------------------------------------------------
        // Step 4: Non-E2E PHPUnit gate via temp config excluding tests/Feature/E2E + Http::preventStrayRequests()
        // ---------------------------------------------------------------------
        $this->assertTrue($this->preventStrayHttp, 'Http::preventStrayRequests() must remain active during E2E gate.');

        $tempConfig = storage_path('framework/testing/t4_16_non_e2e_phpunit.xml');
        $phpunitXml = (string) file_get_contents(base_path('phpunit.xml'));

        $scopedXml = str_replace(
            '<directory>tests/Feature</directory>',
            "<directory>tests/Feature</directory>\n            <exclude>tests/Feature/E2E</exclude>",
            $phpunitXml
        );
        $scopedXml = str_replace('bootstrap="vendor/autoload.php"', 'bootstrap="../../../vendor/autoload.php"', $scopedXml);
        $scopedXml = str_replace('<directory>tests/Unit</directory>', '<directory>../../../tests/Unit</directory>', $scopedXml);
        $scopedXml = str_replace('<directory>tests/Feature</directory>', '<directory>../../../tests/Feature</directory>', $scopedXml);
        $scopedXml = str_replace('<exclude>tests/Feature/E2E</exclude>', '<exclude>../../../tests/Feature/E2E</exclude>', $scopedXml);
        $scopedXml = str_replace('<directory>app</directory>', '<directory>../../../app</directory>', $scopedXml);

        file_put_contents($tempConfig, $scopedXml);

        try {
            $result = $this->runPhpunitSubprocess(['-c', $tempConfig], 360);
            $this->assertSame(0, $result['exit_code'], "Non-E2E PHPUnit suite must pass 100%. Output:\n{$result['output']}");
            $this->assertStringNotContainsString('FAILURES!', $result['output']);
            $this->assertStringNotContainsString('ERRORS!', $result['output']);
            $this->assertLessThan(
                300.0,
                $result['elapsed'],
                sprintf('Full non-E2E PHPUnit suite must finish in < 300s (took %.2fs).', $result['elapsed'])
            );
        } finally {
            @unlink($tempConfig);
        }

        // Verify zero leftover debug/dump artifacts at repository root
        foreach (['dump.sql', 'debug.log', 'test_output.txt'] as $dirtyFile) {
            $this->assertFileDoesNotExist(base_path($dirtyFile));
        }
    }
}

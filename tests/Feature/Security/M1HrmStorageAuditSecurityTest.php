<?php

namespace Tests\Feature\Security;

use App\Domain\Mcp\Tools\HrmGetPayrollSummaryTool;
use App\Models\AttendanceLog;
use App\Models\AuditLog;
use App\Models\BiometricConsent;
use App\Models\CashAdvance;
use App\Models\CashBankAccount;
use App\Models\CashBankTransaction;
use App\Models\CeisaDocument;
use App\Models\Client;
use App\Models\ClientDeposit;
use App\Models\Employee;
use App\Models\ImportBatch;
use App\Models\ImportDocument;
use App\Models\ImportFile;
use App\Models\InspectionPhoto;
use App\Models\LeaveBalance;
use App\Models\LeaveRequest;
use App\Models\Permission;
use App\Models\Role;
use App\Models\RolePermission;
use App\Models\SalesVisit;
use App\Models\Shipment;
use App\Models\ShipmentDocument;
use App\Models\ShipmentItem;
use App\Models\ShipmentItemDocument;
use App\Models\SystemSetting;
use App\Models\User;
use App\Models\UserRole;
use App\Models\VendorBill;
use App\Models\VendorPayment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class M1HrmStorageAuditSecurityTest extends TestCase
{
    use RefreshDatabase;

    protected User $hrUser;
    protected User $docUser;
    protected User $finUser;
    protected User $doUser;
    protected User $trfUser;
    protected User $csUser;
    protected User $amUser;

    protected Employee $docEmployee;
    protected Employee $otherEmployee;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();

        $this->hrUser = User::where('email', 'hr@agungtrans.co.id')->firstOrFail();
        $this->docUser = User::where('email', 'doc.staff@agungtrans.co.id')->firstOrFail();
        $this->finUser = User::where('email', 'finance@agungtrans.co.id')->firstOrFail();
        $this->doUser = User::where('email', 'do.staff@agungtrans.co.id')->firstOrFail();
        $this->trfUser = User::where('email', 'traffic.staff@agungtrans.co.id')->firstOrFail();
        $this->csUser = User::where('email', 'cs@agungtrans.co.id')->firstOrFail();
        $this->amUser = User::where('email', 'am@agungtrans.co.id')->firstOrFail();

        $this->docEmployee = Employee::where('user_id', $this->docUser->id)->firstOrFail();
        $this->otherEmployee = Employee::where('nik', 'PATS-2023-0104')->firstOrFail();
    }

    public function test_gap_sec_04_hrm_four_idor_endpoints_enforce_ownership_and_hrm_manage(): void
    {
        $fromDate = now()->addDays(3)->toDateString();
        $toDate = now()->addDays(4)->toDateString();

        // 1. Guest -> 302 login
        $this->post(route('hrm.attendance.clock'), ['employee_id' => $this->otherEmployee->id])->assertRedirect(route('login'));
        $this->post(route('hrm.attendance.consent'), ['employee_id' => $this->otherEmployee->id])->assertRedirect(route('login'));
        $this->post(route('hrm.leaves.store'), ['employee_id' => $this->otherEmployee->id])->assertRedirect(route('login'));
        $this->post(route('hrm.overtime.store'), ['employee_id' => $this->otherEmployee->id])->assertRedirect(route('login'));

        // 2. R-DOC targeting another employee's employee_id -> 403 IDOR block on all 4
        $this->actingAs($this->docUser)->post(route('hrm.attendance.clock'), [
            'employee_id' => $this->otherEmployee->id,
            'kind' => 'CLOCK_IN',
            'lat' => -6.2297,
            'lng' => 106.8294,
        ])->assertStatus(403);

        $this->actingAs($this->docUser)->post(route('hrm.attendance.consent'), [
            'employee_id' => $this->otherEmployee->id,
            'agree' => '1',
        ])->assertStatus(403);

        $this->actingAs($this->docUser)->post(route('hrm.leaves.store'), [
            'employee_id' => $this->otherEmployee->id,
            'kind' => 'TAHUNAN',
            'from_date' => $fromDate,
            'to_date' => $toDate,
        ])->assertStatus(403);

        $this->actingAs($this->docUser)->post(route('hrm.overtime.store'), [
            'employee_id' => $this->otherEmployee->id,
            'work_date' => now()->toDateString(),
            'hours' => 2.5,
        ])->assertStatus(403);

        // 3. R-DOC targeting own employee_id -> 302 success
        $this->actingAs($this->docUser)->post(route('hrm.attendance.consent'), [
            'employee_id' => $this->docEmployee->id,
            'agree' => '1',
        ])->assertRedirect(route('hrm.index', ['tab' => 'attendance']));

        $this->actingAs($this->docUser)->post(route('hrm.attendance.clock'), [
            'employee_id' => $this->docEmployee->id,
            'kind' => 'CLOCK_IN',
            'lat' => -6.2297,
            'lng' => 106.8294,
        ])->assertRedirect(route('hrm.index', ['tab' => 'attendance']));

        $this->actingAs($this->docUser)->post(route('hrm.leaves.store'), [
            'employee_id' => $this->docEmployee->id,
            'kind' => 'TAHUNAN',
            'from_date' => $fromDate,
            'to_date' => $toDate,
        ])->assertRedirect(route('hrm.index', ['tab' => 'leaves']));

        $this->actingAs($this->docUser)->post(route('hrm.overtime.store'), [
            'employee_id' => $this->docEmployee->id,
            'work_date' => now()->toDateString(),
            'hours' => 2.0,
        ])->assertRedirect(route('hrm.index', ['tab' => 'overtime']));

        // 4. R-HR (has hrm.manage) targeting another employee -> 302 success
        $this->actingAs($this->hrUser)->post(route('hrm.attendance.consent'), [
            'employee_id' => $this->otherEmployee->id,
            'agree' => '1',
        ])->assertRedirect(route('hrm.index', ['tab' => 'attendance']));

        $this->actingAs($this->hrUser)->post(route('hrm.attendance.clock'), [
            'employee_id' => $this->otherEmployee->id,
            'kind' => 'CLOCK_IN',
            'lat' => -6.2297,
            'lng' => 106.8294,
        ])->assertRedirect(route('hrm.index', ['tab' => 'attendance']));

        $this->actingAs($this->hrUser)->post(route('hrm.leaves.store'), [
            'employee_id' => $this->otherEmployee->id,
            'kind' => 'SAKIT',
            'from_date' => $fromDate,
            'to_date' => $toDate,
        ])->assertRedirect(route('hrm.index', ['tab' => 'leaves']));

        $this->actingAs($this->hrUser)->post(route('hrm.overtime.store'), [
            'employee_id' => $this->otherEmployee->id,
            'work_date' => now()->toDateString(),
            'hours' => 3.0,
        ])->assertRedirect(route('hrm.index', ['tab' => 'overtime']));
    }

    public function test_gap_sec_04_clock_attendance_ignores_face_match_input_and_fails_closed(): void
    {
        $enrolledVector = array_fill(0, 128, 0.5);
        $this->docEmployee->update([
            'face_data' => json_encode($enrolledVector),
        ]);

        BiometricConsent::updateOrCreate(
            ['employee_id' => $this->docEmployee->id],
            ['consent_at' => now()->subDay(), 'revoked_at' => null, 'retention_until' => now()->addYear()->toDateString()]
        );

        // 1. Spoofed face_match=1.0 without face_photo/face_descriptor -> fails closed (0.0, valid=false)
        $this->actingAs($this->hrUser)->post(route('hrm.attendance.clock'), [
            'employee_id' => $this->docEmployee->id,
            'kind' => 'CLOCK_IN',
            'lat' => -6.2297,
            'lng' => 106.8294,
            'face_match' => 1.0,
            'notes' => 'SEC04_SPOOFED_FACE_MATCH_ONLY',
        ])->assertRedirect();

        $hrLog = AttendanceLog::where('employee_id', $this->docEmployee->id)
            ->where('notes', 'SEC04_SPOOFED_FACE_MATCH_ONLY')
            ->latest('created_at')
            ->firstOrFail();

        $this->assertSame(0.0, (float) $hrLog->face_match);
        $this->assertFalse((bool) $hrLog->valid);

        // 2. Staff portal clock-in with spoofed face_match=1.0 and mismatched 128-D descriptor -> valid=false, score < 0.75
        $mismatchedVector = array_map(fn (int $i) => $i % 2 === 0 ? 1.0 : -1.0, range(0, 127));
        $this->actingAs($this->docUser)->postJson(route('hrm.portal.clock-in'), [
            'lat' => -6.2297,
            'lng' => 106.8294,
            'face_match' => 1.0,
            'face_descriptor' => json_encode($mismatchedVector),
        ])->assertStatus(200);

        $portalLog = AttendanceLog::where('employee_id', $this->docEmployee->id)
            ->where('notes', 'Clock-In Mandiri via Portal Staf')
            ->latest('created_at')
            ->firstOrFail();

        $this->assertFalse((bool) $portalLog->valid);
        $this->assertLessThan(0.75, (float) $portalLog->face_match);
    }

    public function test_gap_sec_04_approve_leave_deducts_balance_and_rolls_back_on_insufficient_balance(): void
    {
        $start = now()->addDays(5)->startOfDay();
        $targetYear = (int) $start->year;

        $balance = LeaveBalance::updateOrCreate(
            ['employee_id' => $this->docEmployee->id, 'year' => $targetYear, 'kind' => 'TAHUNAN'],
            ['balance' => 2.0]
        );

        $leave5Days = LeaveRequest::create([
            'employee_id' => $this->docEmployee->id,
            'kind' => 'TAHUNAN',
            'from_date' => $start->toDateString(),
            'to_date' => $start->copy()->addDays(4)->toDateString(),
            'status' => 'PENDING',
        ]);

        // 5 days > 2.0 balance -> 422, rollback, balance unchanged
        $this->actingAs($this->hrUser)
            ->postJson(route('hrm.leaves.approve', $leave5Days->id))
            ->assertStatus(422);

        $this->assertSame('PENDING', $leave5Days->fresh()->status);
        $this->assertSame(2.0, (float) $balance->fresh()->balance);

        // 2 days <= 2.0 balance -> approved and deducted to 0.0
        $leave2Days = LeaveRequest::create([
            'employee_id' => $this->docEmployee->id,
            'kind' => 'TAHUNAN',
            'from_date' => $start->toDateString(),
            'to_date' => $start->copy()->addDays(1)->toDateString(),
            'status' => 'PENDING',
        ]);

        $this->actingAs($this->hrUser)
            ->postJson(route('hrm.leaves.approve', $leave2Days->id))
            ->assertStatus(200);

        $this->assertSame('APPROVED', $leave2Days->fresh()->status);
        $this->assertSame(0.0, (float) $balance->fresh()->balance);
    }

    public function test_gap_sec_04_cash_advance_starts_pending_approval_and_requires_hrm_manage_to_process(): void
    {
        $this->assertIsInt(CashAdvance::pendingApproval()->count());

        // Staff portal kasbon submission -> PENDING_APPROVAL
        $this->actingAs($this->docUser)->post(route('hrm.portal.cash-advances.store'), [
            'amount' => 750000,
            'installments' => 3,
        ])->assertRedirect();

        $portalLoan = CashAdvance::where('employee_id', $this->docEmployee->id)
            ->where('amount', 750000)
            ->latest('created_at')
            ->firstOrFail();
        $this->assertSame('PENDING_APPROVAL', $portalLoan->status);

        // HRM store kasbon submission -> PENDING_APPROVAL
        $this->actingAs($this->hrUser)->post(route('hrm.cash-advances.store'), [
            'employee_id' => $this->otherEmployee->id,
            'amount' => 900000,
            'installments' => 2,
        ])->assertRedirect();

        $hrmLoan = CashAdvance::where('employee_id', $this->otherEmployee->id)
            ->where('amount', 900000)
            ->latest('created_at')
            ->firstOrFail();
        $this->assertSame('PENDING_APPROVAL', $hrmLoan->status);

        // Non-HR user blocked from approve/reject -> 403
        $this->actingAs($this->docUser)
            ->postJson(route('hrm.loans.approve', $portalLoan->id))
            ->assertStatus(403);
        $this->actingAs($this->docUser)
            ->postJson(route('hrm.loans.reject', $hrmLoan->id))
            ->assertStatus(403);

        // R-HR approve -> ACTIVE; repeating approve -> 422
        $this->actingAs($this->hrUser)
            ->postJson(route('hrm.loans.approve', $portalLoan->id))
            ->assertStatus(200);
        $this->assertSame('ACTIVE', $portalLoan->fresh()->status);

        $this->actingAs($this->hrUser)
            ->postJson(route('hrm.loans.approve', $portalLoan->id))
            ->assertStatus(422);

        // R-HR reject -> REJECTED & balance = 0
        $this->actingAs($this->hrUser)
            ->postJson(route('hrm.loans.reject', $hrmLoan->id))
            ->assertStatus(200);
        $this->assertSame('REJECTED', $hrmLoan->fresh()->status);
        $this->assertSame(0.0, (float) $hrmLoan->fresh()->balance);
    }

    public function test_gap_sec_04_register_face_requires_accepted_consent_and_uses_canonical_private_biometric_path(): void
    {
        Storage::fake('private');

        $tinyPngBase64 = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=';

        // Missing or unaccepted consent_agreed -> 422
        $this->actingAs($this->docUser)
            ->postJson(route('hrm.portal.face-register'), [
                'face_photo' => $tinyPngBase64,
            ])
            ->assertStatus(422);

        $this->actingAs($this->docUser)
            ->postJson(route('hrm.portal.face-register'), [
                'face_photo' => $tinyPngBase64,
                'consent_agreed' => '0',
            ])
            ->assertStatus(422);

        // Accepted consent -> stored on private disk under biometrics/ + valid consent
        $this->actingAs($this->docUser)
            ->postJson(route('hrm.portal.face-register'), [
                'face_photo' => $tinyPngBase64,
                'consent_agreed' => '1',
            ])
            ->assertStatus(200)
            ->assertJsonPath('success', true);

        $this->docEmployee->refresh();
        $this->assertNotNull($this->docEmployee->photo_url);
        $this->assertStringStartsWith('biometrics/', $this->docEmployee->photo_url);
        Storage::disk('private')->assertExists($this->docEmployee->photo_url);
        $this->assertTrue($this->docEmployee->hasValidBiometricConsent());

        // Authorized streaming checks
        $bioUrl = route('private.biometric', $this->docEmployee->id);
        auth()->logout();
        $this->app['auth']->forgetGuards();
        $this->get($bioUrl)->assertRedirect(route('login'));
        $this->actingAs($this->csUser)->get($bioUrl)->assertStatus(403);

        $ownerResp = $this->actingAs($this->docUser)->get($bioUrl);
        $ownerResp->assertStatus(200);
        $this->assertStringContainsString('no-store', (string) $ownerResp->headers->get('Cache-Control'));

        $hrResp = $this->actingAs($this->hrUser)->get($bioUrl);
        $hrResp->assertStatus(200);
        $this->assertStringContainsString('no-store', (string) $hrResp->headers->get('Cache-Control'));
    }

    public function test_gap_sec_09_sensitive_uploads_use_private_disk_and_enforce_mime_allowlists(): void
    {
        Storage::fake('private');
        Storage::fake('public');

        $client = Client::firstOrFail();
        $shipment = Shipment::withoutGlobalScopes()->firstOrFail();
        $shipmentItem = ShipmentItem::where('shipment_id', $shipment->id)->first()
            ?? ShipmentItem::create([
                'shipment_id' => $shipment->id,
                'nomor_urut' => 1,
                'uraian_barang' => 'Industrial Valve',
                'kode_hs' => '84818099',
                'negara_asal' => 'CN',
                'jumlah_kemasan' => 5,
                'jenis_kemasan' => 'CTN',
                'berat_netto' => 100,
                'berat_bruto' => 120,
                'nilai_fob' => 1500,
            ]);

        $badPhp = fn (string $name = 'shell.php') => UploadedFile::fake()->create($name, 10, 'application/x-php');

        // 1. crm.clients.upload-legal
        $this->actingAs($this->amUser)
            ->postJson(route('crm.clients.upload-legal', $client->id), [
                'doc_type' => 'NPWP',
                'file' => $badPhp(),
            ])->assertStatus(422);

        $this->actingAs($this->amUser)
            ->postJson(route('crm.clients.upload-legal', $client->id), [
                'doc_type' => 'NPWP',
                'file' => UploadedFile::fake()->create('npwp.pdf', 50, 'application/pdf'),
            ])->assertStatus(200);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'UPLOAD_CLIENT_LEGAL',
            'object_type' => 'Client',
            'object_id' => $client->id,
        ]);

        // 2. finance.deposits.store
        $this->actingAs($this->finUser)
            ->postJson(route('finance.deposits.store'), [
                'client_id' => $client->id,
                'tanggal' => now()->toDateString(),
                'nominal' => 5000000,
                'metode_pembayaran' => 'TRANSFER_BCA',
                'bukti_bayar' => $badPhp(),
            ])->assertStatus(422);

        $this->actingAs($this->finUser)
            ->post(route('finance.deposits.store'), [
                'client_id' => $client->id,
                'tanggal' => now()->toDateString(),
                'nominal' => 5000000,
                'metode_pembayaran' => 'TRANSFER_BCA',
                'bukti_bayar' => UploadedFile::fake()->create('bukti_deposit.pdf', 50, 'application/pdf'),
            ])->assertRedirect();

        // 3. core.do.release-do
        $this->actingAs($this->doUser)
            ->postJson(route('core.do.release-do', $shipment->id), [
                'do_number' => 'DO-SEC-01',
                'do_expired_at' => now()->addDays(5)->toDateString(),
                'do_file' => $badPhp(),
            ])->assertStatus(422);

        $this->actingAs($this->doUser)
            ->post(route('core.do.release-do', $shipment->id), [
                'do_number' => 'DO-SEC-01',
                'do_expired_at' => now()->addDays(5)->toDateString(),
                'do_file' => UploadedFile::fake()->create('do_resmi.pdf', 50, 'application/pdf'),
            ])->assertRedirect();

        // 4. core.traffic.deliver-pod
        $this->actingAs($this->trfUser)
            ->postJson(route('core.traffic.deliver-pod', $shipment->id), [
                'receiver_name' => 'Gudang Penerima',
                'pod_file' => $badPhp(),
            ])->assertStatus(422);

        $this->actingAs($this->trfUser)
            ->post(route('core.traffic.deliver-pod', $shipment->id), [
                'receiver_name' => 'Gudang Penerima',
                'pod_file' => UploadedFile::fake()->create('pod.pdf', 50, 'application/pdf'),
            ])->assertRedirect();

        // 5. core.traffic.inspection-photos.store
        $this->actingAs($this->trfUser)
            ->postJson(route('core.traffic.inspection-photos.store', $shipment->id), [
                'stage' => 'BEFORE_UNLOAD',
                'photos' => [$badPhp()],
            ])->assertStatus(422);

        $this->actingAs($this->trfUser)
            ->post(route('core.traffic.inspection-photos.store', $shipment->id), [
                'stage' => 'BEFORE_UNLOAD',
                'photos' => [UploadedFile::fake()->image('kontainer.jpg')],
            ])->assertRedirect();

        // 6. core.import.store
        $this->actingAs($this->docUser)
            ->postJson(route('core.import.store'), [
                'type' => 'IMPORT',
                'files' => [$badPhp()],
            ])->assertStatus(422);

        $this->actingAs($this->docUser)
            ->post(route('core.import.store'), [
                'type' => 'IMPORT',
                'files' => [UploadedFile::fake()->create('invoice_batch.txt', 10, 'text/plain')],
            ])->assertRedirect();

        // 7. core.document.upload-document & core.document.item-document.store
        $this->actingAs($this->docUser)
            ->postJson(route('core.document.upload-document', $shipment->id), [
                'document_type' => 'INVOICE',
                'document_file' => $badPhp(),
            ])->assertStatus(422);

        $this->actingAs($this->docUser)
            ->post(route('core.document.upload-document', $shipment->id), [
                'document_type' => 'INVOICE',
                'document_file' => UploadedFile::fake()->create('commercial_invoice.pdf', 50, 'application/pdf'),
            ])->assertRedirect();

        $this->actingAs($this->docUser)
            ->postJson(route('core.document.item-document.store', $shipment->id), [
                'shipment_item_id' => $shipmentItem->id,
                'kode_dokumen' => '861',
                'nama_dokumen' => 'LS Surveyor',
                'document_file' => $badPhp(),
            ])->assertStatus(422);

        $this->actingAs($this->docUser)
            ->post(route('core.document.item-document.store', $shipment->id), [
                'shipment_item_id' => $shipmentItem->id,
                'kode_dokumen' => '861',
                'nama_dokumen' => 'LS Surveyor',
                'document_file' => UploadedFile::fake()->create('ls_surveyor.pdf', 50, 'application/pdf'),
            ])->assertRedirect();

        // Ensure NOTHING was written to public disk and multiple artifacts exist on private disk
        $this->assertEmpty(Storage::disk('public')->allFiles());
        $this->assertNotEmpty(Storage::disk('private')->allFiles());
    }

    public function test_gap_sec_09_private_download_preview_routes_enforce_rbac_and_model_urls(): void
    {
        Storage::fake('private');

        $client = Client::firstOrFail();
        $shipment = Shipment::withoutGlobalScopes()->firstOrFail();
        $shipmentItem = ShipmentItem::where('shipment_id', $shipment->id)->first()
            ?? ShipmentItem::create([
                'shipment_id' => $shipment->id,
                'nomor_urut' => 1,
                'uraian_barang' => 'Steel Pipe',
                'kode_hs' => '73041900',
                'negara_asal' => 'CN',
                'jumlah_kemasan' => 10,
                'jenis_kemasan' => 'BDL',
                'berat_netto' => 500,
                'berat_bruto' => 550,
                'nilai_fob' => 2000,
            ]);

        // Seed private files
        Storage::disk('private')->put("clients/{$client->id}/nib_test.pdf", '%PDF-1.4 nib');
        Storage::disk('private')->put('deposits/proof_test.pdf', '%PDF-1.4 deposit');
        Storage::disk('private')->put('visits/visit_am_test.jpg', 'fake-jpeg-bytes');
        Storage::disk('private')->put("shipments/{$shipment->id}/inspection_photos/BEFORE_UNLOAD/photo.jpg", 'fake-jpeg-bytes');
        Storage::disk('private')->put('import_batches/batch-1/doc.pdf', '%PDF-1.4 import');
        Storage::disk('private')->put("shipment_docs/{$shipment->id}/inv.pdf", '%PDF-1.4 inv');
        Storage::disk('private')->put('shipment_item_docs/lartas.pdf', '%PDF-1.4 item');

        $deposit = ClientDeposit::create([
            'deposit_no' => 'DEP-SEC-001',
            'client_id' => $client->id,
            'tanggal' => now()->toDateString(),
            'nominal' => 1000000,
            'saldo_sisa' => 1000000,
            'metode_pembayaran' => 'TRANSFER',
            'bukti_bayar_path' => 'deposits/proof_test.pdf',
            'status' => 'CONFIRMED',
            'created_by_user_id' => $this->finUser->id,
        ]);

        $visit = SalesVisit::create([
            'sales_user_id' => $this->amUser->id,
            'client_id' => $client->id,
            'check_in_time' => now(),
            'latitude' => -6.2,
            'longitude' => 106.8,
            'distance_meters' => 10,
            'is_out_of_radius' => false,
            'photo_path' => 'visits/visit_am_test.jpg',
            'result_status' => 'FOLLOW_UP_REQUIRED',
        ]);

        $photo = InspectionPhoto::create([
            'shipment_id' => $shipment->id,
            'flow_type' => 'IMPORT',
            'stage' => 'BEFORE_UNLOAD',
            'file_path' => "shipments/{$shipment->id}/inspection_photos/BEFORE_UNLOAD/photo.jpg",
            'file_name' => 'photo.jpg',
            'file_size_kb' => 10,
            'mime_type' => 'image/jpeg',
            'taken_at' => now(),
            'uploaded_by' => $this->trfUser->id,
        ]);

        $batch = ImportBatch::create([
            'batch_no' => 'BATCH-SEC-001',
            'uploaded_by_id' => $this->docUser->id,
            'client_id' => $client->id,
            'type' => 'IMPORT',
            'status' => 'COMPLETED',
            'total_files' => 1,
            'processed_files' => 1,
            'success_count' => 1,
            'error_count' => 0,
        ]);

        $importFile = ImportFile::create([
            'batch_id' => $batch->id,
            'original_name' => 'doc.pdf',
            'file_path' => 'import_batches/batch-1/doc.pdf',
            'file_size_kb' => 10,
            'file_hash' => hash('sha256', 'batch-sec-001'),
            'mime_type' => 'application/pdf',
            'status' => 'EXTRACTED',
        ]);

        $importDoc = ImportDocument::create([
            'file_id' => $importFile->id,
            'batch_id' => $batch->id,
            'document_type' => 'INVOICE',
            'page_range' => '1',
            'language' => 'id',
            'review_status' => 'PENDING',
        ]);

        $shipDoc = ShipmentDocument::create([
            'shipment_id' => $shipment->id,
            'jenis_dokumen' => 'INVOICE',
            'nama_file' => 'inv.pdf',
            'file_path' => "shipment_docs/{$shipment->id}/inv.pdf",
            'file_size_kb' => 10,
            'status' => 'UPLOADED',
            'version' => 1,
            'is_current' => true,
        ]);

        $itemDoc = ShipmentItemDocument::create([
            'shipment_id' => $shipment->id,
            'shipment_item_id' => $shipmentItem->id,
            'kode_dokumen' => '861',
            'nama_dokumen' => 'LS',
            'file_name' => 'lartas.pdf',
            'file_path' => 'shipment_item_docs/lartas.pdf',
            'status' => 'UPLOADED',
        ]);

        $cases = [
            [
                'url' => route('crm.clients.legal-download', ['id' => $client->id, 'filename' => 'nib_test.pdf']),
                'unauthorized' => $this->hrUser,
                'authorized' => $this->amUser,
                'noStore' => false,
            ],
            [
                'url' => route('finance.deposits.proof', $deposit->id),
                'unauthorized' => $this->hrUser,
                'authorized' => $this->finUser,
                'noStore' => false,
            ],
            [
                'url' => route('crm.sales-visits.photo', $visit->id),
                'unauthorized' => $this->csUser, // has crm.view, NOT owner of visit
                'authorized' => $this->amUser,   // owner of visit
                'noStore' => true,
            ],
            [
                'url' => route('core.traffic.inspection-photos.show', ['id' => $shipment->id, 'photoId' => $photo->id]),
                'unauthorized' => $this->hrUser,
                'authorized' => $this->trfUser,
                'noStore' => true,
            ],
            [
                'url' => route('core.import.doc.preview', $importDoc->id),
                'unauthorized' => $this->hrUser,
                'authorized' => $this->docUser,
                'noStore' => true,
            ],
            [
                'url' => route('core.document.preview-doc', ['id' => $shipment->id, 'docId' => $shipDoc->id]),
                'unauthorized' => $this->hrUser,
                'authorized' => $this->docUser,
                'noStore' => true,
            ],
            [
                'url' => route('core.document.download-doc', ['id' => $shipment->id, 'docId' => $shipDoc->id]),
                'unauthorized' => $this->hrUser,
                'authorized' => $this->docUser,
                'noStore' => false,
            ],
            [
                'url' => route('core.document.item-document.preview', ['id' => $shipment->id, 'docId' => $itemDoc->id]),
                'unauthorized' => $this->hrUser,
                'authorized' => $this->docUser,
                'noStore' => true,
            ],
        ];

        foreach ($cases as $case) {
            auth()->logout();
            $this->app['auth']->forgetGuards();

            $this->get($case['url'])->assertRedirect(route('login'));
            $this->actingAs($case['unauthorized'])->get($case['url'])->assertStatus(403);

            $ok = $this->actingAs($case['authorized'])->get($case['url']);
            $ok->assertStatus(200);
            if ($case['noStore']) {
                $this->assertStringContainsString('no-store', (string) $ok->headers->get('Cache-Control'));
            }
        }

        // Model route URL accessors point to controller routes, never /storage/
        $this->assertSame(route('core.document.preview-doc', ['id' => $shipment->id, 'docId' => $shipDoc->id]), $shipDoc->file_url);
        $this->assertStringNotContainsString('/storage/', (string) $shipDoc->file_url);

        $this->assertSame(route('core.document.item-document.preview', ['id' => $shipment->id, 'docId' => $itemDoc->id]), $itemDoc->file_url);
        $this->assertStringNotContainsString('/storage/', (string) $itemDoc->file_url);

        $this->assertSame(route('core.traffic.inspection-photos.show', ['id' => $shipment->id, 'photoId' => $photo->id]), $photo->url);
        $this->assertStringNotContainsString('/storage/', (string) $photo->url);
    }

    public function test_gap_sec_10_employee_base_salary_encrypted_at_rest_and_migration_idempotent(): void
    {
        $emp1 = Employee::create([
            'nik' => 'PATS-ENC-001',
            'full_name' => 'Encrypted Salary Tester 1',
            'position' => 'Staff',
            'team' => 'DOCUMENT',
            'start_date' => now()->toDateString(),
            'status' => 'ACTIVE',
            'base_salary' => 15500000,
        ]);

        $rawEncrypted = DB::table('employees')->where('id', $emp1->id)->value('base_salary');
        $this->assertNotSame('15500000', (string) $rawEncrypted);
        $this->assertSame('15500000', Crypt::decryptString((string) $rawEncrypted));
        $this->assertSame(15500000.0, (float) $emp1->fresh()->base_salary);

        // Simulate legacy plaintext row and run migration up() idempotently
        $emp2 = Employee::create([
            'nik' => 'PATS-ENC-002',
            'full_name' => 'Plaintext Salary Tester 2',
            'position' => 'Staff',
            'team' => 'DOCUMENT',
            'start_date' => now()->toDateString(),
            'status' => 'ACTIVE',
            'base_salary' => 9250000,
        ]);
        DB::table('employees')->where('id', $emp2->id)->update(['base_salary' => '9250000']);

        $migration = require base_path('database/migrations/2026_11_27_000002_encrypt_employees_base_salary.php');
        $migration->up();

        $rawEmp2 = DB::table('employees')->where('id', $emp2->id)->value('base_salary');
        $this->assertNotSame('9250000', (string) $rawEmp2);
        $this->assertSame('9250000', Crypt::decryptString((string) $rawEmp2));

        // Already encrypted row remains readable and intact
        $this->assertSame(15500000.0, (float) $emp1->fresh()->base_salary);
        $this->assertSame(9250000.0, (float) $emp2->fresh()->base_salary);

        // Verify HrmController::index and HrmGetPayrollSummaryTool compute accurate decrypted sums
        $expectedActiveSum = (float) Employee::active()->get()->sum(fn ($e) => (float) ($e->base_salary ?? 0));
        $expectedAllSum = (float) Employee::all()->sum(fn ($e) => (float) ($e->base_salary ?? 0));

        $hrmResp = $this->actingAs($this->hrUser)->get(route('hrm.index'));
        $hrmResp->assertStatus(200);
        $this->assertSame($expectedActiveSum, (float) $hrmResp->viewData('totalBaseSalary'));

        $toolResult = app(HrmGetPayrollSummaryTool::class)->execute(['period' => now()->format('Y-m')]);
        $this->assertTrue($toolResult['success']);
        $this->assertSame($expectedAllSum, (float) $toolResult['payroll_summary']['total_gaji_pokok_idr']);
    }

    public function test_gap_sec_10_all_9_critical_models_log_auditable_events_and_redact_secrets(): void
    {
        $this->actingAs($this->hrUser);
        AuditLog::query()->delete();

        $account = CashBankAccount::first() ?? CashBankAccount::create([
            'name' => 'BCA Operasional',
            'bank' => 'BCA',
            'account_no' => '1234567890',
        ]);
        $shipment = Shipment::withoutGlobalScopes()->firstOrFail();
        $bill = VendorBill::create([
            'vendor_type' => 'TPS',
            'shipment_id' => $shipment->id,
            'ref_no' => 'VB-AUD-01',
            'amount' => 1500000,
            'due_date' => now()->addDays(7)->toDateString(),
            'status' => 'APPROVED',
        ]);

        // 1. Employee (also verifies base_salary redaction + face_data omission)
        $emp = Employee::create([
            'nik' => 'PATS-AUD-01',
            'full_name' => 'Audit Employee',
            'position' => 'Staff',
            'team' => 'DOCUMENT',
            'start_date' => now()->toDateString(),
            'status' => 'ACTIVE',
            'base_salary' => 12000000,
            'face_data' => 'SECRET_BIOMETRIC_VECTOR',
        ]);
        $emp->update(['base_salary' => 13000000]);

        // 2. CeisaDocument
        $ceisa = CeisaDocument::create([
            'nomor_aju' => '04030001234520261128000001',
            'jenis_dokumen' => '20',
            'kode_kantor' => '040300',
            'status' => 'DRAFT',
        ]);
        $ceisa->update(['status' => 'SUBMITTED']);

        // 3. Client
        $client = Client::create([
            'code' => 'CL-AUD-01',
            'name' => 'PT Audit Log Jaya',
        ]);
        $client->update(['name' => 'PT Audit Log Jaya Updated']);

        // 4. ClientDeposit
        $deposit = ClientDeposit::create([
            'deposit_no' => 'DEP-AUD-001',
            'client_id' => $client->id,
            'tanggal' => now()->toDateString(),
            'nominal' => 2500000,
            'saldo_sisa' => 2500000,
            'metode_pembayaran' => 'TRANSFER',
            'status' => 'CONFIRMED',
        ]);
        $deposit->update(['saldo_sisa' => 2000000]);

        // 5. CashBankTransaction
        $trx = CashBankTransaction::create([
            'account_id' => $account->id,
            'trx_date' => now()->toDateString(),
            'amount' => 500000,
            'description' => 'Audit cash trx',
            'reconciled' => false,
        ]);
        $trx->update(['reconciled' => true]);

        // 6. VendorPayment
        $vp = VendorPayment::create([
            'bill_id' => $bill->id,
            'account_id' => $account->id,
            'amount' => 1500000,
            'paid_at' => now()->toDateString(),
        ]);
        $vp->update(['amount' => 1400000]);

        // 7. BiometricConsent
        $consent = BiometricConsent::create([
            'employee_id' => $emp->id,
            'consent_at' => now(),
            'retention_until' => now()->addYears(2)->toDateString(),
        ]);
        $consent->update(['revoked_at' => now()]);

        // 8. Role
        $role = Role::create([
            'code' => 'R-AUD-TEST',
            'name' => 'Audit Role',
            'description' => 'Before',
        ]);
        $role->update(['description' => 'After']);

        // 9. SystemSetting (secret vs non-secret)
        $secretSetting = SystemSetting::create([
            'key' => 'ceisa_webhook_secret',
            'value' => json_encode('super-secret-webhook-123'),
            'group' => 'ceisa',
        ]);
        $secretSetting->update(['value' => json_encode('rotated-secret-456')]);

        $publicSetting = SystemSetting::create([
            'key' => 'company_profile_test',
            'value' => json_encode('PT Agung Trans Solusindo'),
            'group' => 'company',
        ]);
        $publicSetting->update(['value' => json_encode('PT Agung Trans Solusindo Tbk')]);

        $expectedTypes = [
            'Employee',
            'CeisaDocument',
            'Client',
            'ClientDeposit',
            'CashBankTransaction',
            'VendorPayment',
            'BiometricConsent',
            'Role',
            'SystemSetting',
        ];

        foreach ($expectedTypes as $type) {
            $this->assertDatabaseHas('audit_logs', ['object_type' => $type, 'action' => 'CREATE']);
            $this->assertDatabaseHas('audit_logs', ['object_type' => $type, 'action' => 'UPDATE']);
        }

        // Verify Employee secret redaction
        $empAuditCreate = AuditLog::where('object_type', 'Employee')
            ->where('object_id', $emp->id)
            ->where('action', 'CREATE')
            ->firstOrFail();
        $this->assertSame('[REDACTED]', $empAuditCreate->new_value['base_salary'] ?? null);
        $this->assertArrayNotHasKey('face_data', $empAuditCreate->new_value ?? []);

        $empAuditUpdate = AuditLog::where('object_type', 'Employee')
            ->where('object_id', $emp->id)
            ->where('action', 'UPDATE')
            ->firstOrFail();
        $this->assertSame('[REDACTED]', $empAuditUpdate->new_value['base_salary'] ?? null);

        // Verify SystemSetting redaction
        $secretAudit = AuditLog::where('object_type', 'SystemSetting')
            ->where('object_id', $secretSetting->id)
            ->where('action', 'UPDATE')
            ->firstOrFail();
        $this->assertSame('[REDACTED]', $secretAudit->new_value['value'] ?? null);

        $publicAudit = AuditLog::where('object_type', 'SystemSetting')
            ->where('object_id', $publicSetting->id)
            ->where('action', 'UPDATE')
            ->firstOrFail();
        $this->assertSame(json_encode('PT Agung Trans Solusindo Tbk'), $publicAudit->new_value['value'] ?? null);
    }

    public function test_gap_sec_10_pivot_models_guard_mass_assignment_while_preserving_sync(): void
    {
        $this->assertSame(['role_id', 'permission_id'], (new RolePermission())->getFillable());
        $this->assertSame(['user_id', 'role_id'], (new UserRole())->getFillable());

        $role = Role::create(['code' => 'R-PIVOT-TEST', 'name' => 'Pivot Guard Role']);
        $perm = Permission::firstOrFail();

        $forgedRpId = '00000000-0000-0000-0000-000000000999';
        $rp = RolePermission::create([
            'id' => $forgedRpId,
            'role_id' => $role->id,
            'permission_id' => $perm->id,
        ]);
        $this->assertNotSame($forgedRpId, $rp->id);
        $this->assertDatabaseMissing('role_permissions', ['id' => $forgedRpId]);

        $forgedUrId = '00000000-0000-0000-0000-000000000888';
        $ur = UserRole::create([
            'id' => $forgedUrId,
            'user_id' => $this->docUser->id,
            'role_id' => $role->id,
        ]);
        $this->assertNotSame($forgedUrId, $ur->id);
        $this->assertDatabaseMissing('user_roles', ['id' => $forgedUrId]);

        // BelongsToMany::sync() still works cleanly
        $role->permissions()->sync([$perm->id]);
        $this->assertTrue($role->permissions()->where('permissions.id', $perm->id)->exists());

        $this->docUser->roles()->syncWithoutDetaching([$role->id]);
        $this->assertTrue($this->docUser->roles()->where('roles.id', $role->id)->exists());
    }

    public function test_zip_bundle_enforces_mime_allowlist_and_preview_blocks_inline_xss(): void
    {
        Storage::fake('private');

        $client = Client::firstOrFail();

        $zipPath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'sec_bundle_' . uniqid('', true) . '.zip';
        $zip = new \ZipArchive();
        $this->assertTrue($zip->open($zipPath, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) === true);
        $zip->addFromString('invoice_evil.html', '<html><body><script>alert("XSS")</script></body></html>');
        $zip->addFromString('shell.php', '');
        $zip->addFromString('xss.svg', '<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"></svg>');
        $zip->addFromString('invoice_valid.pdf', "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\n%%EOF");
        $zip->close();

        try {
            $zipUpload = new UploadedFile($zipPath, 'bundle_mixed.zip', 'application/zip', null, true);

            $resp = $this->actingAs($this->docUser)->post(route('core.document.store'), [
                'client_id' => $client->id,
                'type' => 'IMPORT',
                'use_ai' => '0',
                'after_action' => 'project',
                'bl_number' => 'BL-ZIP-SEC-001',
                'bundle_files' => [$zipUpload],
            ]);
            $resp->assertRedirect();
        } finally {
            @unlink($zipPath);
        }

        $shipment = Shipment::withoutGlobalScopes()
            ->where('nomor_bl_awb', 'BL-ZIP-SEC-001')
            ->latest('created_at')
            ->firstOrFail();

        $storedNames = $shipment->documents()->pluck('nama_file')->all();
        $this->assertContains('invoice_valid.pdf', $storedNames);
        $this->assertNotContains('invoice_evil.html', $storedNames);
        $this->assertNotContains('shell.php', $storedNames);
        $this->assertNotContains('xss.svg', $storedNames);

        foreach (Storage::disk('private')->allFiles("shipment_docs/{$shipment->id}") as $storedPath) {
            $ext = strtolower(pathinfo($storedPath, PATHINFO_EXTENSION));
            $this->assertNotContains($ext, ['html', 'htm', 'php', 'svg', 'js']);
        }

        // Direct previewDocument & previewItemDocument inline XSS guard
        $shipmentItem = ShipmentItem::create([
            'shipment_id' => $shipment->id,
            'nomor_urut' => 1,
            'uraian_barang' => 'XSS Guard Item',
            'kode_hs' => '73041900',
            'negara_asal' => 'CN',
            'jumlah_kemasan' => 1,
            'jenis_kemasan' => 'CTN',
            'berat_netto' => 10,
            'berat_bruto' => 12,
            'nilai_fob' => 100,
        ]);

        Storage::disk('private')->put("shipment_docs/{$shipment->id}/legacy_evil.html", '<html><script>alert(1)</script></html>');
        Storage::disk('private')->put("shipment_docs/{$shipment->id}/legacy_evil.svg", '<svg onload="alert(1)"></svg>');
        Storage::disk('private')->put("shipment_docs/{$shipment->id}/spoofed.pdf", '<html><script>alert(1)</script></html>');
        Storage::disk('private')->put("shipment_docs/{$shipment->id}/safe.pdf", "%PDF-1.4\n%%EOF");
        Storage::disk('private')->put("shipment_item_docs/item_evil.html", '<html><script>alert(2)</script></html>');

        $htmlDoc = ShipmentDocument::create([
            'shipment_id' => $shipment->id,
            'jenis_dokumen' => 'ETC',
            'nama_file' => 'legacy_evil.html',
            'file_path' => "shipment_docs/{$shipment->id}/legacy_evil.html",
            'status' => 'UPLOADED',
            'version' => 1,
            'is_current' => true,
        ]);

        $svgDoc = ShipmentDocument::create([
            'shipment_id' => $shipment->id,
            'jenis_dokumen' => 'ETC',
            'nama_file' => 'legacy_evil.svg',
            'file_path' => "shipment_docs/{$shipment->id}/legacy_evil.svg",
            'status' => 'UPLOADED',
            'version' => 1,
            'is_current' => true,
        ]);

        $spoofedPdfDoc = ShipmentDocument::create([
            'shipment_id' => $shipment->id,
            'jenis_dokumen' => 'ETC',
            'nama_file' => 'spoofed.pdf',
            'file_path' => "shipment_docs/{$shipment->id}/spoofed.pdf",
            'status' => 'UPLOADED',
            'version' => 1,
            'is_current' => true,
        ]);

        $safePdfDoc = ShipmentDocument::create([
            'shipment_id' => $shipment->id,
            'jenis_dokumen' => 'INVOICE',
            'nama_file' => 'safe.pdf',
            'file_path' => "shipment_docs/{$shipment->id}/safe.pdf",
            'status' => 'UPLOADED',
            'version' => 1,
            'is_current' => true,
        ]);

        $evilItemDoc = ShipmentItemDocument::create([
            'shipment_id' => $shipment->id,
            'shipment_item_id' => $shipmentItem->id,
            'kode_dokumen' => '861',
            'nama_dokumen' => 'HTML Item',
            'file_name' => 'item_evil.html',
            'file_path' => 'shipment_item_docs/item_evil.html',
            'status' => 'UPLOADED',
        ]);

        foreach ([$htmlDoc, $svgDoc, $spoofedPdfDoc] as $unsafeDoc) {
            $r = $this->actingAs($this->docUser)->get(route('core.document.preview-doc', [
                'id' => $shipment->id,
                'docId' => $unsafeDoc->id,
            ]));
            $r->assertStatus(200);
            $this->assertStringContainsString('application/octet-stream', (string) $r->headers->get('Content-Type'));
            $this->assertStringStartsWith('attachment;', (string) $r->headers->get('Content-Disposition'));
            $this->assertSame('nosniff', (string) $r->headers->get('X-Content-Type-Options'));
        }

        $safeResp = $this->actingAs($this->docUser)->get(route('core.document.preview-doc', [
            'id' => $shipment->id,
            'docId' => $safePdfDoc->id,
        ]));
        $safeResp->assertStatus(200);
        $this->assertStringContainsString('application/pdf', (string) $safeResp->headers->get('Content-Type'));
        $this->assertStringStartsWith('inline;', (string) $safeResp->headers->get('Content-Disposition'));

        $itemResp = $this->actingAs($this->docUser)->get(route('core.document.item-document.preview', [
            'id' => $shipment->id,
            'docId' => $evilItemDoc->id,
        ]));
        $itemResp->assertStatus(200);
        $this->assertStringContainsString('application/octet-stream', (string) $itemResp->headers->get('Content-Type'));
        $this->assertStringStartsWith('attachment;', (string) $itemResp->headers->get('Content-Disposition'));
        $this->assertSame('nosniff', (string) $itemResp->headers->get('X-Content-Type-Options'));
    }
}

<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\ClientInvoice;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Shipment;
use App\Models\ShippingVendor;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class Bc20CompleteLifecycleTest extends TestCase
{
    use RefreshDatabase;

    protected User $operator;
    protected Client $client;
    protected ShippingVendor $vendor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();

        Storage::fake('public');
        Storage::fake('private');
        config([
            'ceisa.api.read_only' => false,
            'ceisa.api.mock_mode' => true,
        ]);

        // Create Permissions required for all modules
        $permissions = [
            'document.view', 'document.create', 'document.edit', 'document.verify', 'document.submit', 'document.manage',
            'do.view', 'do.process', 'do.release', 'do.manage',
            'traffic.view', 'traffic.process', 'traffic.gateout', 'traffic.manage',
            'ceisa.submit', 'ceisa.view',
        ];

        $permissionIds = [];
        foreach ($permissions as $code) {
            $p = Permission::firstOrCreate(['code' => $code], ['name' => $code, 'module' => 'core']);
            $permissionIds[] = $p->id;
        }

        $superRole = Role::firstOrCreate(['code' => 'R-SUPER-ADMIN'], ['name' => 'Super Administrator']);
        $superRole->permissions()->syncWithoutDetaching($permissionIds);

        $this->operator = User::factory()->create(['name' => 'Operasional Test User']);
        $this->operator->roles()->sync([$superRole->id]);

        $this->client = Client::firstOrCreate(
            ['code' => 'CL-TEST-BC20'],
            [
                'name' => 'PT INDO JAYA MAKMUR',
                'npwp' => '012345678901000',
                'nib' => '9120001234567',
                'email' => 'import@indojaya.co.id',
                'phone' => '021-5551234',
                'address' => 'Kawasan Industri Pulogadung, Jakarta Timur',
                'surat_kuasa_expired_at' => now()->addDays(90),
            ]
        );

        $this->vendor = ShippingVendor::firstOrCreate(
            ['code' => 'MAEU'],
            [
                'name' => 'MAERSK LINE INDONESIA',
                'email' => 'import.cs@maersk.com',
                'pic_email' => 'import.cs@maersk.com',
                'phone' => '021-30001122',
                'is_active' => true,
            ]
        );
    }

    /**
     * Test alur lengkap BC 2.0 (PIB):
     * Create Project -> Verifikasi 3 Berkas -> Generate & Submit CEISA 4.0 (Billing) ->
     * Handoff Tim DO (Email Pelayaran & Rilis DO) -> Handoff Tim Traffic (Jalur Hijau SPPB, Gate Out TPS, POD) -> Invoicing Finance
     */
    public function test_bc20_full_lifecycle_from_creation_to_pod(): void
    {
        // ------------------------------------------------------------------
        // TAHAP 1: Tim Dokumen - Registrasi Proyek Impor (BC 2.0)
        // ------------------------------------------------------------------
        $blFile = UploadedFile::fake()->create('BL-MSK-202610.pdf', 300, 'application/pdf');
        $invFile = UploadedFile::fake()->create('INV-EXP-202610.pdf', 250, 'application/pdf');
        $plFile = UploadedFile::fake()->create('PL-EXP-202610.pdf', 250, 'application/pdf');

        $responseCreate = $this->actingAs($this->operator)
            ->post(route('core.document.store'), [
                'client_id' => $this->client->id,
                'shipping_vendor_id' => $this->vendor->id,
                'type' => 'IMPORT',
                'bl_number' => 'MSKU9821739',
                'vessel_name' => 'MAERSK MC-KINNEY MOLLER',
                'voyage_number' => 'V.2610N',
                'port_of_loading' => 'CNSHA',
                'port_of_discharge' => 'IDTPP',
                'total_kontainer' => 1,
                'nomor_kontainer' => 'MSKU1234567',
                'total_kemasan' => 200,
                'jenis_kemasan' => 'CTN',
                'total_bruto' => 8500,
                'total_netto' => 8000,
                'total_cif' => 35000,
                'currency' => 'USD',
                'ndbm_kurs' => 16200,
                'bl_file' => $blFile,
                'invoice_file' => $invFile,
                'packing_list_file' => $plFile,
            ]);

        $responseCreate->assertRedirect();
        $shipment = Shipment::where('nomor_bl_awb', 'MSKU9821739')->first();
        $this->assertNotNull($shipment, 'Shipment BC 2.0 gagal dibuat di database');
        $this->assertEquals('IMPORT', $shipment->type);
        $this->assertEquals(11, $shipment->documents()->count(), '11 slot checklist aktif (3 terunggah + 8 belum) harus terinisialisasi');
        $this->assertEquals(14, $shipment->allDocuments()->count(), '11 slot awal + 3 dokumen terunggah versi v1 harus tersimpan');

        // Pastikan berkas inti tersimpan di dokumen
        $docBL = $shipment->documents()->where('jenis_dokumen', 'BL_AWB')->first();
        $docInv = $shipment->documents()->where('jenis_dokumen', 'INVOICE')->first();
        $docPL = $shipment->documents()->where('jenis_dokumen', 'PACKING_LIST')->first();

        $this->assertNotNull($docBL);
        $this->assertNotNull($docInv);
        $this->assertNotNull($docPL);

        // ------------------------------------------------------------------
        // TAHAP 2: Verifikasi Three-Way Match (Audit Berkas) & Pos Tarif HS Code
        // ------------------------------------------------------------------
        // Set berkas wajib menjadi VERIFIED
        $this->actingAs($this->operator)->post(route('core.document.verify-document', [$shipment->id, $docBL->id]));
        $this->actingAs($this->operator)->post(route('core.document.verify-document', [$shipment->id, $docInv->id]));
        $this->actingAs($this->operator)->post(route('core.document.verify-document', [$shipment->id, $docPL->id]));

        $shipment->refresh();
        $this->assertTrue($shipment->is_all_mandatory_documents_verified, 'Semua berkas wajib (BL, Invoice, PL) harus berstatus VERIFIED');

        // Pastikan minimal ada item barang untuk PIB
        if ($shipment->items()->count() === 0) {
            $shipment->items()->create([
                'nomor_urut' => 1,
                'uraian_barang' => 'STATIC CONVERTER POWER SUPPLY UNIT',
                'kode_hs' => '8504.40.90',
                'jumlah_kemasan' => 200,
                'jenis_kemasan' => 'CTN',
                'berat_bruto' => 8500,
                'berat_netto' => 8000,
                'nilai_fob' => 35000,
                'tarif_bm_persen' => 5.0,
                'tarif_ppn_persen' => 11.0,
                'tarif_pph_persen' => 2.5,
            ]);
        }

        // ------------------------------------------------------------------
        // TAHAP 3: Submit ke Host-to-Host CEISA 4.0 & Penerbitan Billing MPN G3
        // ------------------------------------------------------------------
        $responseCeisa = $this->actingAs($this->operator)
            ->post(route('core.document.submit-ceisa', $shipment->id));

        $responseCeisa->assertSessionHas('success');
        $shipment->refresh();

        $this->assertNotNull($shipment->ceisaDocument, 'CeisaDocument harus terhubung ke Shipment');
        $this->assertEquals('20', $shipment->ceisaDocument->jenis_dokumen, 'Jenis dokumen harus BC 2.0');
        $this->assertNotEmpty($shipment->ceisaDocument->raw_payload, 'Payload JSON CEISA 4.0 tidak boleh kosong');
        $this->assertNotNull($shipment->ceisaDocument->kode_billing, 'Kode Billing MPN G3 harus terbit');
        $this->assertEquals('BILLING_ISSUED', $shipment->status_tahap, 'Status shipment harus BILLING_ISSUED');

        // ------------------------------------------------------------------
        // TAHAP 4: Tim DO (Delivery Order Pelayaran)
        // ------------------------------------------------------------------
        // 4A. Halaman Tim DO memuat antrian shipment
        $responseDoIndex = $this->actingAs($this->operator)->get(route('core.do.index'));
        $responseDoIndex->assertStatus(200);
        $responseDoIndex->assertSee($shipment->shipment_number);

        // 4B. Tim DO mengirim email permintaan invoice THC/DO ke pelayaran
        $responseSendEmail = $this->actingAs($this->operator)
            ->post(route('core.do.send-email', $shipment->id), [
                'notes' => 'Mohon terbitkan invoice THC & Ocean Freight untuk B/L MSKU9821739.',
            ]);
        $responseSendEmail->assertSessionHas('success');
        $shipment->refresh();
        $this->assertEquals('EMAIL_SENT', $shipment->status_do);

        // 4C. Tim DO menginput nomor rilis DO pelayaran
        $responseReleaseDo = $this->actingAs($this->operator)
            ->post(route('core.do.release-do', $shipment->id), [
                'do_number' => 'DO-MSK-202610-8812',
                'do_expired_at' => now()->addDays(7)->format('Y-m-d'),
            ]);
        $responseReleaseDo->assertSessionHas('success');
        $shipment->refresh();

        $this->assertTrue($shipment->do_is_released, 'DO harus berstatus rilis');
        $this->assertEquals('DO_RELEASED', $shipment->status_do);
        $this->assertEquals('DO-MSK-202610-8812', $shipment->nomor_do);
        // Rilis DO tidak mendorong/menimpa status_tahap ke Traffic karena berjalan paralel
        $this->assertEquals('DO_PROCESSING', $shipment->status_tahap);

        // ------------------------------------------------------------------
        // TAHAP 5: Tim Traffic & Lapangan Pelabuhan (Penjaluran, Gate Out, POD)
        // ------------------------------------------------------------------
        // 5A. Halaman Tim Traffic memuat kargo yang siap dikeluarkan
        $responseTrafficIndex = $this->actingAs($this->operator)->get(route('core.traffic.index'));
        $responseTrafficIndex->assertStatus(200);
        $responseTrafficIndex->assertSee($shipment->shipment_number);

        // 5B. Update respon penjaluran pabean (Jalur Hijau / SPPB)
        $responseCustoms = $this->actingAs($this->operator)
            ->post(route('core.traffic.customs-status', $shipment->id), [
                'channel' => 'HIJAU',
                'notes' => 'SPPB resmi terbit dari DJBC. Kargo siap dikeluarkan dari TPS.',
            ]);
        $responseCustoms->assertSessionHas('success');
        $shipment->refresh();
        $this->assertEquals('HIJAU', $shipment->customs_channel);
        $this->assertEquals('TRAFFIC_SPPB', $shipment->status_tahap);

        // 5C. Gate Out TPS Pelabuhan (Truk & Supir Ekspedisi)
        $responseGateOut = $this->actingAs($this->operator)
            ->post(route('core.traffic.gate-out', $shipment->id), [
                'truck_plate_number' => 'B 9281 UEM',
                'driver_name' => 'Joko Susilo',
                'surat_jalan_number' => 'SJ-ATS-202610-0081',
            ]);
        $responseGateOut->assertSessionHas('success');
        $shipment->refresh();
        $this->assertEquals('GATE_OUT', $shipment->status_tahap);

        // 5D. Konfirmasi Penerimaan di Gudang Klien (Proof of Delivery / POD)
        $podFile = UploadedFile::fake()->create('POD_TTD_BASAH.jpg', 400, 'image/jpeg');
        $responsePod = $this->actingAs($this->operator)
            ->post(route('core.traffic.deliver-pod', $shipment->id), [
                'receiver_name' => 'Bpk. Bambang Pamungkas (Kepala Gudang Klien)',
                'pod_file' => $podFile,
            ]);
        $responsePod->assertSessionHas('success');
        $shipment->refresh();

        // ------------------------------------------------------------------
        // VALIDASI AKHIR: Kargo Sukses Terkirim & Invoice Penagihan Otomatis Terbit
        // ------------------------------------------------------------------
        $this->assertEquals('INVOICED_P19', $shipment->status_tahap);
        $this->assertNotNull($shipment->pod_signed_at, 'Waktu serah terima POD harus tercatat');

        // Pastikan invoice penagihan terbit di modul finance
        $invoice = ClientInvoice::where('shipment_id', $shipment->id)->first();
        $this->assertNotNull($invoice, 'Invoice penagihan klien (P19) harus otomatis dibuat di Finance');
        $this->assertGreaterThan(0, (float) $invoice->total_amount, 'Nilai tagihan invoice harus lebih dari 0');
    }

    /**
     * Test paralel: Tim DO dan Tim Traffic berjalan bersamaan tanpa saling menunggu Rilis DO
     */
    public function test_do_and_traffic_run_in_parallel_without_waiting_for_do_release(): void
    {
        $shipment = Shipment::create([
            'project_no' => Shipment::generateProjectNo(),
            'client_id' => $this->client->id,
            'shipping_vendor_id' => $this->vendor->id,
            'jenis_layanan' => 'IMPORT_BC20',
            'nomor_bl_awb' => 'BL-PARALLEL-001',
            'status_tahap' => 'BILLING_ISSUED',
            'status_do' => 'PENDING_REQUEST',
            'nomor_do' => null, // DO belum rilis
        ]);

        // 1. Shipment impor muncul bersamaan di Dashboard DO maupun Radar Traffic, dengan popup double konfirmasi tanpa form input
        $this->actingAs($this->operator)
            ->get(route('core.do.index'))
            ->assertOk()
            ->assertSee($shipment->project_no)
            ->assertSee('Konfirmasi Rilis DO (Tahap 1 dari 2)')
            ->assertSee('Konfirmasi Akhir Rilis DO (Tahap 2 dari 2)')
            ->assertSee('Ya, Rilis DO Sekarang')
            ->assertDontSee('id="do_release_number"', false);

        $this->actingAs($this->operator)
            ->get(route('core.traffic.index'))
            ->assertOk()
            ->assertSee($shipment->project_no)
            ->assertSee('PARALEL (DO PROSES)')
            ->assertDontSee('Wajib rilis DO terlebih dahulu');

        // 2. Tim Traffic dapat mengeksekusi Gate Out secara paralel walau DO belum dirilis di sistem
        $response = $this->actingAs($this->operator)
            ->post(route('core.traffic.gate-out', $shipment->id), [
                'truck_plate_number' => 'B 1234 XYZ',
                'driver_name' => 'Supir Paralel',
                'surat_jalan_number' => 'SJ-PAR-001',
            ]);

        $response->assertSessionHas('success');
        $shipment->refresh();
        $this->assertEquals('GATE_OUT', $shipment->status_tahap);

        // 3. Ketika Tim DO menekan konfirmasi Rilis DO (tanpa form input), status_do menjadi DO_RELEASED tanpa mengubah status_tahap Traffic
        $this->actingAs($this->operator)
            ->post(route('core.do.release-do', $shipment->id))
            ->assertSessionHas('success');

        $shipment->refresh();
        $this->assertTrue($shipment->do_is_released);
        $this->assertEquals('DO_RELEASED', $shipment->status_do);
        $this->assertEquals('GATE_OUT', $shipment->status_tahap);
    }

    /**
     * Test validasi: Submit CEISA DITOLAK jika 3 berkas wajib belum diverifikasi
     */
    public function test_submit_ceisa_is_rejected_if_documents_not_verified(): void
    {
        $shipment = Shipment::create([
            'project_no' => Shipment::generateProjectNo(),
            'client_id' => $this->client->id,
            'shipping_vendor_id' => $this->vendor->id,
            'jenis_layanan' => 'IMPORT_BC20',
            'nomor_bl_awb' => 'BL-UNVERIFIED-001',
            'status_tahap' => 'DOC_COLLECTING',
        ]);

        // Buat 3 dokumen status MISSING
        $shipment->documents()->create(['jenis_dokumen' => 'INVOICE', 'status' => 'MISSING']);
        $shipment->documents()->create(['jenis_dokumen' => 'PACKING_LIST', 'status' => 'MISSING']);
        $shipment->documents()->create(['jenis_dokumen' => 'BL_AWB', 'status' => 'MISSING']);

        $response = $this->actingAs($this->operator)
            ->post(route('core.document.submit-ceisa', $shipment->id));

        $response->assertSessionHas('error');
        $this->assertStringContainsString('Dokumen wajib (Invoice, Packing List, B/L) belum 100% diverifikasi', session('error'));
    }

    public function test_eta_management_and_request_email_are_centralized_in_do_with_api_sync_and_removed_from_traffic_ui(): void
    {
        $shipment = Shipment::create([
            'project_no' => Shipment::generateProjectNo(),
            'client_id' => $this->client->id,
            'shipping_vendor_id' => $this->vendor->id,
            'jenis_layanan' => 'IMPORT_BC20',
            'nomor_bl_awb' => 'BL-ETA-DO-001',
            'nama_kapal' => 'MV PACIFIC HARMONY',
            'status_tahap' => 'DO_PROCESSING',
            'status_do' => 'PENDING_REQUEST',
        ]);

        // 1. Traffic UI tidak lagi memiliki tombol/modal Kirim Email ETA
        $this->actingAs($this->operator)
            ->get(route('core.traffic.index'))
            ->assertOk()
            ->assertDontSee('Kirim Email ETA')
            ->assertDontSee('Preview Email ETA')
            ->assertDontSee('id="modal-send-traffic-email"', false);

        // 2. DO UI menyediakan update ETA manual, Sync API ETA, serta template email permintaan Invoice & ETA
        $this->actingAs($this->operator)
            ->get(route('core.do.index'))
            ->assertOk()
            ->assertSee('Sync API ETA')
            ->assertSee('Simpan ETA Manual')
            ->assertSee('Permintaan Invoice DO & Konfirmasi ETA', false)
            ->assertSee('Konfirmasi / update jadwal ETA', false);

        // 3. Mock Sistem API ETA dan verifikasi syncEtaFromApi di modul DO
        $syncedAt = now()->addDays(4)->setTime(14, 30);
        $mockRadar = $this->mock(\App\Services\Tracking\LiveRadarTrackingService::class);
        $mockRadar->shouldReceive('detectArrival')
            ->once()
            ->andReturn([
                'eta_date' => $syncedAt->format('Y-m-d H:i'),
                'eta_display' => $syncedAt->format('d/m/Y H:i'),
                'actual_arrival_date' => null,
                'source' => 'AISHub Maritime API',
                'explanation' => 'ETA kapal diperbarui otomatis dari satelit AIS.',
            ]);

        $syncRes = $this->actingAs($this->operator)
            ->postJson(route('core.do.eta.sync', $shipment->id));

        $syncRes->assertOk()
            ->assertJson([
                'success' => true,
                'data' => [
                    'eta_date' => $syncedAt->format('Y-m-d H:i'),
                    'eta_input' => $syncedAt->format('Y-m-d\TH:i'),
                    'source' => 'AISHub Maritime API',
                ],
            ]);

        $shipment->refresh();
        $this->assertSame($syncedAt->format('Y-m-d H:i'), $shipment->eta_date?->format('Y-m-d H:i'));
        $this->assertNotNull($shipment->free_time_expired_at);
        $this->assertDatabaseHas('shipment_events', [
            'shipment_id' => $shipment->id,
            'process_code' => 'DO_ETA_SYNCED',
        ]);
    }

    public function test_do_and_traffic_display_medium_and_high_eta_alerts_and_h_minus_1_enters_todo_list(): void
    {
        $highH1Shipment = Shipment::create([
            'project_no' => 'SHP-ETA-HIGH-01',
            'client_id' => $this->client->id,
            'shipping_vendor_id' => $this->vendor->id,
            'jenis_layanan' => 'IMPORT_BC20',
            'nomor_bl_awb' => 'BL-HIGH-H1',
            'nama_kapal' => 'MV HIGH PRIORITY',
            'status_tahap' => 'DO_PROCESSING',
            'status_do' => 'PENDING_REQUEST',
            'eta_date' => now()->addDay()->setTime(10, 0), // H-1 => HIGH + To-Do List
        ]);

        $mediumH2Shipment = Shipment::create([
            'project_no' => 'SHP-ETA-MED-02',
            'client_id' => $this->client->id,
            'shipping_vendor_id' => $this->vendor->id,
            'jenis_layanan' => 'IMPORT_BC20',
            'nomor_bl_awb' => 'BL-MED-H2',
            'nama_kapal' => 'MV MEDIUM SCHEDULE',
            'status_tahap' => 'DO_PROCESSING',
            'status_do' => 'PENDING_REQUEST',
            'eta_date' => now()->addDays(2)->setTime(10, 0), // H-2 => MEDIUM only
        ]);

        // 1. Model accessor membedakan HIGH (H-1, in_todo = true) vs MEDIUM (H-2, in_todo = false)
        $this->assertSame('HIGH', $highH1Shipment->eta_status_info['alert_level']);
        $this->assertTrue($highH1Shipment->eta_status_info['in_todo']);
        $this->assertSame('H-1', $highH1Shipment->eta_status_info['h_label']);

        $this->assertSame('MEDIUM', $mediumH2Shipment->eta_status_info['alert_level']);
        $this->assertFalse($mediumH2Shipment->eta_status_info['in_todo']);
        $this->assertSame('H-2', $mediumH2Shipment->eta_status_info['h_label']);

        // 2. Dashboard DO & Traffic keduanya menampilkan 2 tipe alert (HIGH & MEDIUM) beserta filter masing-masing
        foreach (['core.do.index', 'core.traffic.index'] as $routeName) {
            $this->actingAs($this->operator)
                ->get(route($routeName))
                ->assertOk()
                ->assertSee('ALERT HIGH')
                ->assertSee('ALERT MEDIUM')
                ->assertSee('SHP-ETA-HIGH-01')
                ->assertSee('SHP-ETA-MED-02')
                ->assertSee('Masuk To-Do List');

            $this->actingAs($this->operator)
                ->get(route($routeName, ['eta_alert' => 'HIGH']))
                ->assertOk()
                ->assertSee('SHP-ETA-HIGH-01')
                ->assertDontSee('BL-MED-H2');

            $this->actingAs($this->operator)
                ->get(route($routeName, ['eta_alert' => 'MEDIUM']))
                ->assertOk()
                ->assertSee('SHP-ETA-MED-02')
                ->assertDontSee('BL-HIGH-H1');
        }

        // 3. DailyRoleTodoService & halaman To-Do otomatis memasukkan ETA H-1 (HIGH) ke To-Do List DO & Traffic, sedangkan H-2 tidak masuk
        $todoService = app(\App\Services\Todo\DailyRoleTodoService::class);
        $tasks = $todoService->collectTasksForUser($this->operator, ['do.view', 'do.process', 'traffic.view', 'traffic.process'], now());
        $etaLabelsText = collect($tasks)->where('category', 'Alert ETA (HIGH)')->pluck('label')->implode("\n");
        $this->assertStringContainsString('SHP-ETA-HIGH-01', $etaLabelsText);
        $this->assertStringNotContainsString('SHP-ETA-MED-02', $etaLabelsText);

        $this->actingAs($this->operator)
            ->get(route('todos.index'))
            ->assertOk()
            ->assertSee('SHP-ETA-HIGH-01');

        $this->assertDatabaseHas('todos', [
            'shipment_id' => $highH1Shipment->id,
            'category' => 'ETA_ALERT_HIGH',
            'priority' => 'HIGH',
        ]);
        $this->assertDatabaseMissing('todos', [
            'shipment_id' => $mediumH2Shipment->id,
            'category' => 'ETA_ALERT_HIGH',
        ]);

        // 4. Jika ETA H-1 diundur ke H-3 lewat Edit ETA DO, kartu To-Do HIGH otomatis dibersihkan (turun ke MEDIUM)
        $this->actingAs($this->operator)
            ->post(route('core.do.eta.update', $highH1Shipment->id), [
                'eta_date' => now()->addDays(3)->format('Y-m-d\TH:i'),
                'notes' => 'Jadwal sandar bergeser ke H-3',
            ])
            ->assertRedirect();

        $highH1Shipment->refresh();
        $this->assertSame('MEDIUM', $highH1Shipment->eta_status_info['alert_level']);
        $this->assertSoftDeleted('todos', [
            'shipment_id' => $highH1Shipment->id,
            'category' => 'ETA_ALERT_HIGH',
        ]);
    }
}

<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\DoDocument;
use App\Models\DoPaymentRequest;
use App\Models\ExpenseRequest;
use App\Models\Shipment;
use App\Models\ShippingVendor;
use App\Models\SuratTugasPengeluaran;
use App\Models\TruckingPortalToken;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class DoAndTrafficEnterpriseOptimizationTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;
    protected Client $client;
    protected ShippingVendor $shippingVendor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();

        $this->admin = User::where('email', 'admin@agungtrans.co.id')->firstOrFail();
        $this->client = Client::create([
            'code' => 'CLI-DT-ENT-01',
            'name' => 'PT Uji Enterprise DO Traffic',
            'address' => 'Kawasan Industri MM2100 Blok C-4, Bekasi',
            'pic_name' => 'Budi Santoso',
            'phone' => '021-89901234',
            'npwp' => '0123456789012345',
            'nib' => '9120001234567',
            'surat_kuasa_expired_at' => now()->addMonths(6)->toDateString(),
            'is_active' => true,
        ]);

        $this->shippingVendor = ShippingVendor::create([
            'code' => 'SHP-ENT-01',
            'name' => 'COSCO Shipping Lines',
            'vendor_type' => 'SHIPPING_LINE',
            'pic_email' => 'do@cosco-test.local',
            'is_active' => true,
        ]);
    }

    public function test_traffic_gate_out_persists_driver_phone_and_renders_on_index_and_pdfs(): void
    {
        $shipment = Shipment::create([
            'project_no' => 'SHP-TRF-PHONE-01',
            'client_id' => $this->client->id,
            'shipping_vendor_id' => $this->shippingVendor->id,
            'jenis_layanan' => 'IMPORT_BC20',
            'nomor_bl_awb' => 'COSU63918273',
            'nomor_kontainer' => 'CSNU6091823',
            'nama_kapal' => 'MV COSCO HARMONY',
            'voyage_no' => '081S',
            'pelabuhan_muat' => 'CNSHA',
            'pelabuhan_bongkar' => 'IDTPP',
            'tps_location' => 'NPCT 1 Tanjung Priok',
            'customs_channel' => 'HIJAU',
            'status_tahap' => 'SPPB_RELEASED',
            'status_do' => 'DO_RELEASED',
            'nomor_do' => 'DO-COSCO-0091',
            'created_by_user_id' => $this->admin->id,
        ]);

        // 1. Gate Out form UI contains driver_phone input
        $this->actingAs($this->admin)
            ->get(route('core.traffic.index'))
            ->assertOk()
            ->assertSee('name="driver_phone"', false)
            ->assertSee('Nomor HP / WA Supir')
            ->assertSee('Total Antrian Aktif')
            ->assertSee('Jalur Hijau (SPPB)');

        // 2. Submit Gate Out with driver_phone & trucking_vendor_name + slash in SJ number
        $this->actingAs($this->admin)
            ->post(route('core.traffic.gate-out', $shipment->id), [
                'trucking_vendor_name' => 'PT Armada Prima Express',
                'destination_address' => 'Gudang MM2100 Blok C-4 Bekasi',
                'truck_plate_number' => 'b 9445 uex',
                'driver_name' => 'Slamet Riyadi',
                'driver_phone' => '0812-9876-5432',
                'surat_jalan_number' => 'SJ/ATS/2026/0091',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $fresh = $shipment->fresh();
        $this->assertSame('GATE_OUT', $fresh->status_tahap);
        $this->assertSame('PT Armada Prima Express', $fresh->trucking_vendor_name);
        $this->assertSame('B 9445 UEX', $fresh->truck_plate_number);
        $this->assertSame('Slamet Riyadi', $fresh->driver_name);
        $this->assertSame('0812-9876-5432', $fresh->driver_phone);
        $this->assertSame('SJ/ATS/2026/0091', $fresh->surat_jalan_number);

        // 3. Index renders driver_phone, WhatsApp link (6281298765432), and search works by driver_phone
        $this->actingAs($this->admin)
            ->get(route('core.traffic.index', ['search' => '0812-9876-5432', 'stage' => 'GATE_OUT']))
            ->assertOk()
            ->assertSee($shipment->project_no)
            ->assertSee('B 9445 UEX')
            ->assertSee('Slamet Riyadi')
            ->assertSee('0812-9876-5432')
            ->assertSee('https://wa.me/6281298765432', false);

        // 4. All 4 Surat Jalan templates render 200, display driver_phone, and contain zero fake dummy defaults
        foreach (['fcl', 'lcl', 'inter_factory', 'empty_depo'] as $tpl) {
            $preview = $this->actingAs($this->admin)
                ->get(route('pdf.surat-jalan', $shipment->id) . "?template={$tpl}");
            $preview->assertOk()
                ->assertSee('Slamet Riyadi')
                ->assertSee('0812-9876-5432')
                ->assertSee('B 9445 UEX')
                ->assertDontSee('TCLU-8821092')
                ->assertDontSee('ONE-99821')
                ->assertDontSee('B 9182 UEX');

            // Safe PDF download even when surat_jalan_number contains "/"
            $download = $this->actingAs($this->admin)
                ->get(route('pdf.surat-jalan', $shipment->id) . "?template={$tpl}&download=1");
            $download->assertOk();
            $this->assertStringContainsString('application/pdf', (string) $download->headers->get('content-type'));
        }
    }

    public function test_do_index_traffic_ops_surat_tugas_and_trucking_portal_enterprise_flows(): void
    {
        $shipment = Shipment::create([
            'project_no' => 'SHP-DO-ENT-01',
            'client_id' => $this->client->id,
            'shipping_vendor_id' => $this->shippingVendor->id,
            'jenis_layanan' => 'IMPORT_BC20',
            'nomor_bl_awb' => 'COSU77889900',
            'nomor_kontainer' => 'CSNU7788991',
            'nama_kapal' => 'MV COSCO PRIDE',
            'voyage_no' => '104E',
            'pelabuhan_muat' => 'CNSHA',
            'pelabuhan_bongkar' => 'IDTPP',
            'customs_channel' => 'MERAH',
            'spjm_received' => true,
            'status_tahap' => 'DO_PROCESSING',
            'status_do' => 'DO_REQUESTED',
            'do_email_sent_at' => now(),
            'driver_name' => 'Hendra Wijaya',
            'driver_phone' => '081344556677',
            'truck_plate_number' => 'B 9888 XYZ',
            'created_by_user_id' => $this->admin->id,
        ]);

        // DO Index KPI Strip + Search + Filter
        $this->actingAs($this->admin)
            ->get(route('core.do.index', ['search' => 'COSU77889900', 'status_do' => 'SPJM']))
            ->assertOk()
            ->assertSee('Total Antrian DO Aktif')
            ->assertSee('SHP-DO-ENT-01')
            ->assertSee('COSU77889900');

        // DO Request, Surat Tugas DO, and Surat Tugas SPJM previews & PDF downloads
        $this->actingAs($this->admin)
            ->get(route('pdf.do-request', $shipment->id))
            ->assertOk()
            ->assertDontSee('PT MITRA MAKMUR SENTOSA')
            ->assertSee('Download PDF');

        $this->actingAs($this->admin)
            ->get(route('pdf.surat-tugas-do', $shipment->id) . '?download=1')
            ->assertOk();

        $this->actingAs($this->admin)
            ->get(route('pdf.surat-tugas-spjm', $shipment->id) . '?download=1')
            ->assertOk();

        // Traffic Ops & Surat Tugas Pengeluaran PDF (including slash-safe filename + driver phone)
        $surat = SuratTugasPengeluaran::create([
            'shipment_id' => $shipment->id,
            'surat_no' => 'ST-OUT/2026/0077',
            'container_no' => $shipment->nomor_kontainer,
            'bl_number' => $shipment->nomor_bl_awb,
            'client_name' => $this->client->name,
            'transport_mode' => 'SEA',
            'vessel_flight_name' => $shipment->nama_kapal,
            'cargo_type' => 'FCL',
            'tonnage_kg' => 18500,
            'warehouse_name' => 'NPCT 1 Priok',
            'created_by_user_id' => $this->admin->id,
        ]);

        $token = TruckingPortalToken::create([
            'shipment_id' => $shipment->id,
            'vendor_name' => 'PT Armada Prima Express',
            'token' => Str::random(36),
            'driver_name' => 'Hendra Wijaya',
            'driver_phone' => '081344556677',
            'truck_plate_number' => 'B 9888 XYZ',
            'expires_at' => now()->addDays(7),
        ]);

        $this->actingAs($this->admin)
            ->get(route('core.traffic.ops'))
            ->assertOk()
            ->assertSee('ST-OUT/2026/0077')
            ->assertSee('081344556677')
            ->assertSee('Salin Link');

        $this->actingAs($this->admin)
            ->get(route('core.traffic.ops.surat-tugas.print', ['suratId' => $surat->id]))
            ->assertOk()
            ->assertSee('Hendra Wijaya')
            ->assertSee('081344556677')
            ->assertSee('B 9888 XYZ');

        $stPdf = $this->actingAs($this->admin)
            ->get(route('core.traffic.ops.surat-tugas.print', ['suratId' => $surat->id, 'download' => 1]));
        $stPdf->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $stPdf->headers->get('content-type'));

        // Public Trucking Vendor Portal renders and syncs updated driver phone
        $this->get(route('trucking.portal.show', $token->token))
            ->assertOk()
            ->assertSee('GENIE Trucking Vendor Portal')
            ->assertSee('No. HP / WhatsApp Driver');

        $this->post(route('trucking.portal.submit', $token->token), [
            'driver_name' => 'Dedi Kurniawan',
            'driver_phone' => '081900112233',
            'truck_plate_number' => 'b 9111 pqr',
            'event_type' => 'DISPATCH',
        ])->assertRedirect();

        $this->assertSame('081900112233', $shipment->fresh()->driver_phone);
        $this->assertSame('B 9111 PQR', $shipment->fresh()->truck_plate_number);
    }

    public function test_do_and_traffic_show_all_work_with_draft_proses_selesai_statuses_and_all_column_filters(): void
    {
        $otherClient = Client::create([
            'code' => 'CLI-DT-FILTER-02',
            'name' => 'PT Nusantara Logistik Raya',
            'address' => 'Kawasan Jababeka Cikarang',
            'pic_name' => 'Andi Wijaya',
            'phone' => '021-77889900',
            'npwp' => '0987654321098765',
            'nib' => '9120007654321',
            'is_active' => true,
        ]);

        $otherVendor = ShippingVendor::create([
            'code' => 'SHP-ENT-02',
            'name' => 'Evergreen Marine Line',
            'vendor_type' => 'SHIPPING_LINE',
            'pic_email' => 'release@evergreen-test.local',
            'is_active' => true,
        ]);

        $etaEarly = now()->addDays(2)->startOfHour();
        $etaLate = now()->addDays(12)->startOfHour();

        // 1. Shipment DRAFT (belum ada aktivitas DO maupun Traffic)
        $draftShipment = Shipment::create([
            'project_no' => 'SHP-WORK-DRAFT-01',
            'client_id' => $this->client->id,
            'shipping_vendor_id' => $this->shippingVendor->id,
            'jenis_layanan' => 'IMPORT_BC20',
            'nomor_bl_awb' => 'BL-DRAFT-1001',
            'nomor_kontainer' => 'CONT-DRAFT-01',
            'nama_kapal' => 'MV DRAFT PIONEER',
            'voyage_no' => '10A',
            'tps_location' => 'KOJA TPK',
            'eta_date' => $etaEarly,
            'status_tahap' => 'DOC_COLLECTING',
            'status_do' => 'PENDING_REQUEST',
            'customs_channel' => 'HIJAU',
            'created_by_user_id' => $this->admin->id,
        ]);

        // 2. Shipment DI PROSES (DO & Traffic sedang dikerjakan)
        $prosesShipment = Shipment::create([
            'project_no' => 'SHP-WORK-PROSES-02',
            'client_id' => $otherClient->id,
            'shipping_vendor_id' => $otherVendor->id,
            'jenis_layanan' => 'EKSPORT_BC30',
            'nomor_bl_awb' => 'BL-PROSES-2002',
            'nomor_kontainer' => 'CONT-PROSES-02',
            'nama_kapal' => 'MV EVERGREEN STAR',
            'voyage_no' => '22B',
            'tps_location' => 'JICT Priok',
            'eta_date' => $etaLate,
            'status_tahap' => 'INSPECTION_CUSTOMS',
            'status_do' => 'EMAIL_SENT',
            'do_email_recipient' => 'ops@evergreen-test.local',
            'do_email_sent_at' => now(),
            'customs_channel' => 'MERAH',
            'spjm_received' => true,
            'driver_name' => 'Bambang Pamungkas',
            'driver_phone' => '081777888999',
            'truck_plate_number' => 'B 7777 TRF',
            'trucking_vendor_name' => 'PT Truk Cepat Mandiri',
            'surat_jalan_number' => 'SJ/ATS/PROSES/002',
            'created_by_user_id' => $this->admin->id,
        ]);

        DoDocument::create([
            'shipment_id' => $prosesShipment->id,
            'title' => 'Invoice DO Evergreen',
            'doc_category' => DoDocument::CATEGORY_INVOICE_DO,
            'original_filename' => 'inv_do_evergreen.pdf',
            'file_path' => 'do_docs/inv_do_evergreen.pdf',
            'mime_type' => 'application/pdf',
            'file_size_kb' => 120,
            'uploaded_by_user_id' => $this->admin->id,
        ]);

        DoPaymentRequest::create([
            'shipment_id' => $prosesShipment->id,
            'request_no' => 'DPR-ENT-002',
            'payment_option' => DoPaymentRequest::OPTION_FINANCE_PAY,
            'amount_idr' => 3500000,
            'vendor_name' => 'Evergreen Marine Line',
            'status' => 'APPROVED',
            'requested_by_user_id' => $this->admin->id,
        ]);

        ExpenseRequest::create([
            'request_no' => 'EXP-TRF-002',
            'shipment_id' => $prosesShipment->id,
            'requester_division' => 'TRAFFIC',
            'category' => 'BEHANDLE',
            'description' => 'Biaya buruh behandle JICT',
            'amount_idr' => 750000,
            'status' => 'PAID',
            'requested_by_user_id' => $this->admin->id,
        ]);

        // 3. Shipment SELESAI (termasuk INVOICED_P19 / COMPLETED & closed_at terisi)
        $selesaiShipment = Shipment::create([
            'project_no' => 'SHP-WORK-SELESAI-03',
            'client_id' => $this->client->id,
            'shipping_vendor_id' => $this->shippingVendor->id,
            'jenis_layanan' => 'IMPORT_BC20',
            'nomor_bl_awb' => 'BL-SELESAI-3003',
            'nomor_kontainer' => 'CONT-SELESAI-03',
            'nama_kapal' => 'MV COSCO FINISH',
            'voyage_no' => '99Z',
            'tps_location' => 'NPCT 1',
            'eta_date' => $etaEarly,
            'status_tahap' => 'INVOICED_P19',
            'status_do' => 'DO_RELEASED',
            'nomor_do' => 'DO-FINAL-9903',
            'customs_channel' => 'HIJAU',
            'sppb_received' => true,
            'driver_name' => 'Rudi Hartono',
            'driver_phone' => '081555666777',
            'truck_plate_number' => 'B 9999 FIN',
            'surat_jalan_number' => 'SJ/ATS/FINAL/003',
            'closed_at' => now(),
            'created_by_user_id' => $this->admin->id,
        ]);

        $executedSql = [];
        DB::listen(static function ($query) use (&$executedSql): void {
            $executedSql[] = strtolower($query->sql);
        });

        // A. Semua 3 pekerjaan (Draft, Di Proses, Selesai termasuk closed_at) tampil di /core/do
        $doAll = $this->actingAs($this->admin)->get(route('core.do.index', ['per_page' => 100]));
        $doAll->assertOk()
            ->assertSee('SHP-WORK-DRAFT-01')
            ->assertSee('SHP-WORK-PROSES-02')
            ->assertSee('SHP-WORK-SELESAI-03')
            ->assertSee('Draft')
            ->assertSee('Di Proses')
            ->assertSee('Selesai');

        $doCounts = $doAll->viewData('doWorkStatusCounts');
        $this->assertGreaterThanOrEqual(1, $doCounts['draft']);
        $this->assertGreaterThanOrEqual(1, $doCounts['proses']);
        $this->assertGreaterThanOrEqual(1, $doCounts['selesai']);
        $this->assertSame($doCounts['all'], $doCounts['draft'] + $doCounts['proses'] + $doCounts['selesai']);

        // Filter work_status di /core/do
        $this->assertContains($draftShipment->id, $this->actingAs($this->admin)->get(route('core.do.index', ['work_status' => 'DRAFT', 'per_page' => 100]))->viewData('shipments')->pluck('id')->all());
        $this->assertContains($prosesShipment->id, $this->actingAs($this->admin)->get(route('core.do.index', ['work_status' => 'PROSES', 'per_page' => 100]))->viewData('shipments')->pluck('id')->all());
        $this->assertContains($selesaiShipment->id, $this->actingAs($this->admin)->get(route('core.do.index', ['work_status' => 'SELESAI', 'per_page' => 100]))->viewData('shipments')->pluck('id')->all());

        // Uji seluruh filter per-kolom /core/do
        $doFilterChecks = [
            [['filter_project' => 'BL-DRAFT-1001'], $draftShipment->id],
            [['filter_client' => 'Nusantara Logistik'], $prosesShipment->id],
            [['jenis' => 'EXPORT'], $prosesShipment->id],
            [['vendor_id' => $otherVendor->id], $prosesShipment->id],
            [['filter_vessel_email' => 'ops@evergreen-test.local'], $prosesShipment->id],
            [['eta_from' => $etaLate->toDateString(), 'eta_to' => $etaLate->toDateString()], $prosesShipment->id],
            [['filter_nomor_do' => 'DO-FINAL-9903'], $selesaiShipment->id],
            [['filter_do_docs' => 'INVOICE_DO'], $prosesShipment->id],
            [['filter_payment_status' => 'APPROVED'], $prosesShipment->id],
        ];
        foreach ($doFilterChecks as [$params, $expectedId]) {
            $ids = $this->actingAs($this->admin)->get(route('core.do.index', $params))->assertOk()->viewData('shipments')->pluck('id')->all();
            $this->assertContains($expectedId, $ids, 'DO filter failed for: ' . json_encode($params));
        }

        // B. Semua 3 pekerjaan (Draft, Di Proses, Selesai termasuk closed_at) tampil di /core/traffic
        $trfAll = $this->actingAs($this->admin)->get(route('core.traffic.index', ['per_page' => 100]));
        $trfAll->assertOk()
            ->assertSee('SHP-WORK-DRAFT-01')
            ->assertSee('SHP-WORK-PROSES-02')
            ->assertSee('SHP-WORK-SELESAI-03')
            ->assertSee('Draft')
            ->assertSee('Di Proses')
            ->assertSee('Selesai')
            ->assertSee('Kargo Selesai (POD)');

        $trfCounts = $trfAll->viewData('trafficWorkStatusCounts');
        $this->assertGreaterThanOrEqual(1, $trfCounts['draft']);
        $this->assertGreaterThanOrEqual(1, $trfCounts['proses']);
        $this->assertGreaterThanOrEqual(1, $trfCounts['selesai']);
        $this->assertSame($trfCounts['all'], $trfCounts['draft'] + $trfCounts['proses'] + $trfCounts['selesai']);

        // Filter work_status di /core/traffic
        $this->assertContains($draftShipment->id, $this->actingAs($this->admin)->get(route('core.traffic.index', ['work_status' => 'DRAFT', 'per_page' => 100]))->viewData('shipments')->pluck('id')->all());
        $this->assertContains($prosesShipment->id, $this->actingAs($this->admin)->get(route('core.traffic.index', ['work_status' => 'PROSES', 'per_page' => 100]))->viewData('shipments')->pluck('id')->all());
        $this->assertContains($selesaiShipment->id, $this->actingAs($this->admin)->get(route('core.traffic.index', ['work_status' => 'SELESAI', 'per_page' => 100]))->viewData('shipments')->pluck('id')->all());

        // Uji seluruh filter per-kolom /core/traffic
        $trfFilterChecks = [
            [['filter_shipment' => 'CONT-DRAFT-01'], $draftShipment->id],
            [['jenis' => 'EXPORT'], $prosesShipment->id],
            [['filter_client' => 'Jababeka'], $prosesShipment->id],
            [['filter_armada' => '081777888999'], $prosesShipment->id],
            [['filter_vessel' => 'JICT Priok'], $prosesShipment->id],
            [['eta_from' => $etaLate->toDateString(), 'eta_to' => $etaLate->toDateString()], $prosesShipment->id],
            [['channel' => 'MERAH'], $prosesShipment->id],
            [['filter_response' => 'SPPB'], $selesaiShipment->id],
            [['filter_do_status' => 'RELEASED'], $selesaiShipment->id],
            [['filter_do_status' => 'NOT_RELEASED'], $draftShipment->id],
            [['filter_nomor_do' => 'DO-FINAL-9903'], $selesaiShipment->id],
            [['stage' => 'DELIVERED'], $selesaiShipment->id],
            [['filter_sj' => 'SJ/ATS/PROSES/002'], $prosesShipment->id],
            [['filter_expense_status' => 'PAID'], $prosesShipment->id],
        ];
        foreach ($trfFilterChecks as [$params, $expectedId]) {
            $ids = $this->actingAs($this->admin)->get(route('core.traffic.index', $params))->assertOk()->viewData('shipments')->pluck('id')->all();
            $this->assertContains($expectedId, $ids, 'Traffic filter failed for: ' . json_encode($params));
        }

        // Pastikan tidak ada query SQL yang menyebut accessor do_is_released
        foreach ($executedSql as $sql) {
            $this->assertStringNotContainsString('do_is_released', $sql);
        }
    }

    public function test_traffic_table_has_lihat_hasil_foto_button_slider_payload_and_serves_pod_and_inspection_photos(): void
    {
        \Illuminate\Support\Facades\Storage::fake('private');

        $shipment = Shipment::create([
            'project_no' => 'SHP-TRF-FOTO-01',
            'client_id' => $this->client->id,
            'shipping_vendor_id' => $this->shippingVendor->id,
            'jenis_layanan' => 'IMPORT_BC20',
            'nomor_bl_awb' => 'BL-FOTO-2026-01',
            'nomor_kontainer' => 'MSCU9988776',
            'customs_channel' => 'MERAH',
            'status_tahap' => 'TRAFFIC_SPPB',
        ]);

        // Upload 2 foto pemeriksaan fisik dengan keterangan berbeda
        $this->actingAs($this->admin)->post(route('core.traffic.inspection-photos.store', $shipment->id), [
            'stage' => 'BEFORE_UNLOAD',
            'seal_number' => 'SEAL-BC-001',
            'caption' => 'Segel awal kontainer utuh di TPS JICT',
            'photos' => [
                \Illuminate\Http\UploadedFile::fake()->image('segel_awal.jpg', 320, 240),
                \Illuminate\Http\UploadedFile::fake()->image('kondisi_pintu.png', 320, 240),
            ],
        ])->assertRedirect()->assertSessionHas('success');

        $photos = \App\Models\InspectionPhoto::where('shipment_id', $shipment->id)->get();
        $this->assertCount(2, $photos);

        // Unggah POD lewat endpoint nyata deliver-pod agar tersimpan sebagai foto POD di galeri
        $this->actingAs($this->admin)->post(route('core.traffic.deliver-pod', $shipment->id), [
            'receiver_name' => 'Kepala Gudang Bekasi',
            'pod_file' => \Illuminate\Http\UploadedFile::fake()->image('pod_gudang.jpg', 320, 240),
        ])->assertRedirect()->assertSessionHas('success');

        // Verifikasi halaman /core/traffic menampilkan tombol Lihat Hasil Foto + payload galeri + modal slider
        $res = $this->actingAs($this->admin)->get(route('core.traffic.index'));
        $res->assertOk()
            ->assertSee('Lihat Hasil Foto')
            ->assertSee('modal-traffic-photo-gallery', false)
            ->assertSee('tpg-prev-btn', false)
            ->assertSee('tpg-next-btn', false)
            ->assertSee('tpg-thumbs', false)
            ->assertSee('Segel awal kontainer utuh di TPS JICT')
            ->assertSee('SEAL-BC-001')
            ->assertSee('POD fisik diterima dari Kepala Gudang Bekasi')
            ->assertSee(route('core.traffic.inspection-photos.show', ['id' => $shipment->id, 'photoId' => $photos[0]->id]), false)
            ->assertSee(route('core.traffic.pod-file.show', $shipment->id), false);

        // Verifikasi endpoint foto pemeriksaan & POD dapat diakses langsung (200 OK)
        $this->actingAs($this->admin)
            ->get(route('core.traffic.inspection-photos.show', ['id' => $shipment->id, 'photoId' => $photos[0]->id]))
            ->assertOk();

        $this->actingAs($this->admin)
            ->get(route('core.traffic.pod-file.show', $shipment->id))
            ->assertOk();
    }

    public function test_traffic_without_routing_response_displays_belum_penjaluran_not_jalur_hijau(): void
    {
        $unrouted = Shipment::create([
            'project_no' => 'SHP-UNROUTED-01',
            'client_id' => $this->client->id,
            'jenis_layanan' => 'IMPORT_BC20',
            'nomor_bl_awb' => 'BL-UNROUTED-01',
            'customs_channel' => null,
            'status_tahap' => 'CEISA_SUBMITTED',
            'created_by_user_id' => $this->admin->id,
        ]);

        // Filter HIJAU tidak boleh menyertakan shipment yang belum penjaluran
        $this->actingAs($this->admin)
            ->get(route('core.traffic.index', ['channel' => 'HIJAU']))
            ->assertOk()
            ->assertDontSee('SHP-UNROUTED-01');

        // Filter BELUM_PENJALURAN menampilkan Belum Penjaluran, bukan JALUR HIJAU
        $this->actingAs($this->admin)
            ->get(route('core.traffic.index', ['channel' => 'BELUM_PENJALURAN']))
            ->assertOk()
            ->assertSee('SHP-UNROUTED-01')
            ->assertSee('Belum Penjaluran')
            ->assertDontSee('JALUR HIJAU');

        $this->assertNotNull($unrouted->id);
    }
}

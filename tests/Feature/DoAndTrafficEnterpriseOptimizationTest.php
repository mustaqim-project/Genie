<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Shipment;
use App\Models\ShippingVendor;
use App\Models\SuratTugasPengeluaran;
use App\Models\TruckingPortalToken;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
}

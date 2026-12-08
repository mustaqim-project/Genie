<?php

namespace Tests\Feature;

use App\Models\CeisaDocument;
use App\Models\Client;
use App\Models\Shipment;
use App\Models\ShipmentDocument;
use App\Models\ShipmentEvent;
use App\Models\ShippingVendor;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EditablePdfPreviewAndAutoDoTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;
    protected Client $client;
    protected ShippingVendor $vendor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();

        $this->admin = User::where('email', 'admin@agungtrans.co.id')->firstOrFail();
        $this->client = Client::create([
            'code' => 'CLI-PDF-DO-01',
            'name' => 'PT Uji Preview & DO',
            'npwp' => '0123456789012345',
            'nib' => '9120001234567',
            'address' => 'Jakarta Utara',
            'surat_kuasa_expired_at' => now()->addMonths(6)->toDateString(),
            'is_active' => true,
        ]);
        $this->vendor = ShippingVendor::create([
            'code' => 'SHP-EGL-01',
            'name' => 'Evergreen Marine Line',
            'vendor_type' => 'SHIPPING_LINE',
            'pic_email' => 'ops@evergreen-test.local',
            'is_active' => true,
        ]);
    }

    public function test_creating_pib_and_peb_projects_automatically_creates_do_and_shows_in_do_index(): void
    {
        // 1. Create PIB (IMPORT) project via /core/document
        $this->actingAs($this->admin)
            ->post(route('core.document.store'), [
                'client_id' => $this->client->id,
                'shipping_vendor_id' => $this->vendor->id,
                'type' => 'IMPORT',
                'bl_number' => 'BL-AUTO-DO-PIB-01',
                'nama_kapal' => 'EVER BEFIT',
                'voyage_number' => '1219-083A',
                'port_of_loading' => 'CNNSH',
                'port_of_discharge' => 'IDTPP',
                'eta' => now()->addDays(5)->toDateString(),
                'after_action' => 'project',
            ])
            ->assertRedirect();

        $pibShipment = Shipment::where('nomor_bl_awb', 'BL-AUTO-DO-PIB-01')->firstOrFail();
        $this->assertSame('PENDING_REQUEST', $pibShipment->status_do);
        $this->assertNotNull($pibShipment->free_time_expired_at);
        $this->assertSame('ops@evergreen-test.local', $pibShipment->do_email_recipient);
        $this->assertTrue(
            ShipmentDocument::where('shipment_id', $pibShipment->id)->where('jenis_dokumen', 'DO_ORIGINAL')->exists()
        );
        $this->assertTrue(
            ShipmentEvent::where('shipment_id', $pibShipment->id)->where('process_code', 'DO_AUTO_CREATED')->exists()
        );

        // 2. Create PEB (EXPORT) project via /core/document
        $this->actingAs($this->admin)
            ->post(route('core.document.store'), [
                'client_id' => $this->client->id,
                'shipping_vendor_id' => $this->vendor->id,
                'type' => 'EXPORT',
                'bl_number' => 'BL-AUTO-DO-PEB-01',
                'nama_kapal' => 'CMA CGM MARCO POLO',
                'voyage_number' => '099E',
                'port_of_loading' => 'IDTPP',
                'port_of_discharge' => 'SGSIN',
                'eta' => now()->addDays(4)->toDateString(),
                'after_action' => 'project',
            ])
            ->assertRedirect();

        $pebShipment = Shipment::where('nomor_bl_awb', 'BL-AUTO-DO-PEB-01')->firstOrFail();
        $this->assertSame('EKSPORT_BC30', $pebShipment->jenis_layanan);
        $this->assertSame('PENDING_REQUEST', $pebShipment->status_do);
        $this->assertNotNull($pebShipment->free_time_expired_at);
        $this->assertTrue(
            ShipmentDocument::where('shipment_id', $pebShipment->id)->where('jenis_dokumen', 'DO_ORIGINAL')->exists()
        );
        $this->assertTrue(
            ShipmentEvent::where('shipment_id', $pebShipment->id)->where('process_code', 'DO_AUTO_CREATED')->exists()
        );

        // Keduanya langsung tampil di antrian Tim DO
        $this->actingAs($this->admin)
            ->get(route('core.do.index'))
            ->assertOk()
            ->assertSee($pibShipment->project_no)
            ->assertSee($pebShipment->project_no)
            ->assertSee('BC 2.0 PIB')
            ->assertSee('BC 3.0 PEB');

        $this->actingAs($this->admin)
            ->get(route('core.do.index', ['jenis' => 'EXPORT']))
            ->assertOk()
            ->assertSee($pebShipment->project_no)
            ->assertDontSee($pibShipment->project_no);
    }

    public function test_creating_standalone_bc20_and_bc30_automatically_creates_shipment_and_do(): void
    {
        // Standalone BC 2.0 store without shipment_id
        $this->actingAs($this->admin)
            ->post(route('bc20.store'), [
                'kode_kantor' => '040300',
                'ndbm_kurs' => 15850,
                'kode_valuta' => 'USD',
                'fob' => 1000,
                'freight' => 100,
                'asuransi' => 10,
                'bruto' => 550,
                'netto' => 500,
                'supplier_nama' => 'OVERSEAS SUPPLIER CO',
                'supplier_negara' => 'CN',
                'invoice_no' => 'INV-STANDALONE-20',
                'invoice_date' => now()->toDateString(),
                'nama_sarana_pengangkut' => 'EVER BEFIT',
                'pelabuhan_muat' => 'CNNSH',
                'pelabuhan_bongkar' => 'IDTPP',
                'barang' => [[
                    'hs_code' => '84713090',
                    'uraian' => 'LAPTOP KOMPUTER',
                    'jumlah' => 10,
                    'satuan' => 'PCE',
                    'netto' => 500,
                    'fob' => 1000,
                ]],
            ])
            ->assertRedirect();

        $bc20 = CeisaDocument::where('jenis_dokumen', '20')->where('nama_mitra_luar_negeri', 'OVERSEAS SUPPLIER CO')->firstOrFail();
        $bc20Shipment = Shipment::where('ceisa_document_id', $bc20->id)->first();
        $this->assertNotNull($bc20Shipment);
        $this->assertSame('PENDING_REQUEST', $bc20Shipment->status_do);
        $this->assertTrue(
            ShipmentDocument::where('shipment_id', $bc20Shipment->id)->where('jenis_dokumen', 'DO_ORIGINAL')->exists()
        );

        // Standalone BC 3.0 store without shipment_id
        $this->actingAs($this->admin)
            ->post(route('bc30.store'), [
                'kode_kantor' => '040300',
                'ndbm_kurs' => 15850,
                'kode_valuta' => 'USD',
                'fob' => 2500,
                'bruto' => 800,
                'netto' => 750,
                'buyer_nama' => 'SINGAPORE BUYER PTE',
                'buyer_negara' => 'SG',
                'invoice_no' => 'INV-STANDALONE-30',
                'invoice_date' => now()->toDateString(),
                'nama_sarana_pengangkut' => 'MSC DANIT',
                'pelabuhan_muat' => 'IDTPP',
                'pelabuhan_bongkar' => 'SGSIN',
                'barang' => [[
                    'hs_code' => '40012220',
                    'uraian' => 'SIR 20 RUBBER',
                    'jumlah' => 50,
                    'satuan' => 'KGM',
                    'netto' => 750,
                    'fob' => 2500,
                ]],
            ])
            ->assertRedirect();

        $bc30 = CeisaDocument::where('jenis_dokumen', '30')->where('nama_mitra_luar_negeri', 'SINGAPORE BUYER PTE')->firstOrFail();
        $bc30Shipment = Shipment::where('ceisa_document_id', $bc30->id)->first();
        $this->assertNotNull($bc30Shipment);
        $this->assertSame('PENDING_REQUEST', $bc30Shipment->status_do);
        $this->assertTrue(
            ShipmentDocument::where('shipment_id', $bc30Shipment->id)->where('jenis_dokumen', 'DO_ORIGINAL')->exists()
        );

        $this->actingAs($this->admin)
            ->get(route('core.do.index'))
            ->assertOk()
            ->assertSee($bc20Shipment->project_no)
            ->assertSee($bc30Shipment->project_no);
    }

    public function test_bc20_and_bc30_edit_pages_include_inline_editable_pdf_previews(): void
    {
        $bc20 = CeisaDocument::create([
            'nomor_aju' => '00002004030020261208000001',
            'jenis_dokumen' => '20',
            'kode_kantor' => '040300',
            'nama_kantor' => 'KPU BC Tanjung Priok',
            'status' => 'DRAFT',
            'kode_valuta' => 'USD',
            'ndbm_kurs' => 15850,
            'raw_payload' => [
                'nomorAju' => '00002004030020261208000001',
                'entitas' => [],
                'dokumen' => [],
                'pengangkut' => [['kodeCaraAngkut' => '1', 'namaPengangkut' => 'EVER BEFIT']],
                'barang' => [['seriBarang' => 1, 'posTarif' => '84713090', 'uraian' => 'LAPTOP', 'jumlahSatuan' => 1, 'kodeSatuanBarang' => 'PCE', 'netto' => 10, 'fob' => 500]],
            ],
        ]);

        $bc30 = CeisaDocument::create([
            'nomor_aju' => '00003004030020261208000002',
            'jenis_dokumen' => '30',
            'kode_kantor' => '040300',
            'nama_kantor' => 'KPU BC Tanjung Priok',
            'status' => 'DRAFT',
            'kode_valuta' => 'USD',
            'ndbm_kurs' => 15850,
            'raw_payload' => [
                'nomorAju' => '00003004030020261208000002',
                'entitas' => [],
                'dokumen' => [],
                'pengangkut' => [['kodeCaraAngkut' => '1', 'namaPengangkut' => 'MSC DANIT']],
                'barang' => [['seriBarang' => 1, 'posTarif' => '40012220', 'uraian' => 'RUBBER', 'jumlahSatuan' => 10, 'kodeSatuanBarang' => 'KGM', 'netto' => 100, 'fob' => 800]],
            ],
        ]);

        $this->actingAs($this->admin)
            ->get(route('bc20.edit', $bc20->id))
            ->assertOk()
            ->assertSee('Preview PDF PIB')
            ->assertSee('PEMBERITAHUAN IMPOR BARANG (PIB)', false)
            ->assertSee('x-model="w.entitas.importir_nama"', false)
            ->assertSee('x-model="w.pengangkut.tanggal_tiba"', false);

        $this->actingAs($this->admin)
            ->get(route('bc30.edit', $bc30->id))
            ->assertOk()
            ->assertSee('Preview PDF PEB')
            ->assertSee('PEMBERITAHUAN EKSPOR BARANG (PEB)', false)
            ->assertSee('x-model="w.entitas.eksportir_nama"', false)
            ->assertSee('x-model="w.pengangkut.tanggal_ekspor"', false);
    }
}

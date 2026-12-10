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

    public function test_pib_column_33_syncs_with_form_e_and_is_editable_from_barang_tab_and_preview(): void
    {
        $bc20 = CeisaDocument::create([
            'nomor_aju' => '00002004030020261209000011',
            'jenis_dokumen' => '20',
            'kode_kantor' => '040300',
            'nama_kantor' => 'KPU BC Tanjung Priok',
            'status' => 'DRAFT',
            'kode_valuta' => 'USD',
            'ndbm_kurs' => 16000,
            'raw_payload' => \App\Services\Ceisa\DocumentBC20Service::buildPayload([
                'nomor_aju' => '00002004030020261209000011',
                'kode_kantor' => '040300',
                'ndbm_kurs' => 16000,
                'kode_valuta' => 'USD',
                'fob' => 10000,
                'freight' => 500,
                'asuransi' => 50,
                'bruto' => 1200,
                'netto' => 1000,
                'supplier_nama' => 'JIANGSU MATERIALS CO',
                'supplier_negara' => 'CN',
                'invoice_no' => 'INV-FE-001',
                'invoice_date' => '2026-12-01',
                'nama_sarana_pengangkut' => 'COSCO HOPE',
                'pelabuhan_muat' => 'CNSHA',
                'pelabuhan_bongkar' => 'IDTPP',
                'dokumen' => [
                    ['seriDokumen' => 1, 'kodeDokumen' => '380', 'nomorDokumen' => 'INV-FE-001', 'tanggalDokumen' => '2026-12-01'],
                    ['seriDokumen' => 2, 'kodeDokumen' => '705', 'nomorDokumen' => 'BL-FE-001', 'tanggalDokumen' => '2026-12-02'],
                    ['seriDokumen' => 3, 'kodeDokumen' => '861', 'nomorDokumen' => 'E26889900', 'tanggalDokumen' => '2026-12-02'],
                ],
                'barang' => [[
                    'hs_code' => '38244000',
                    'uraian' => 'PCE CONCRETE ADMIXTURE',
                    'jumlah' => 10,
                    'satuan' => 'TNE',
                    'netto' => 1000,
                    'bruto' => 1200,
                    'fob' => 10000,
                    'tarif_bm' => 0,
                    'kode_fasilitas_bm' => '4',
                ]],
            ]),
        ]);

        $shipment = Shipment::create([
            'project_no' => 'SHP-FE-COL33-01',
            'client_id' => $this->client->id,
            'ceisa_document_id' => $bc20->id,
            'jenis_layanan' => 'IMPORT_BC20',
            'nomor_bl_awb' => 'BL-FE-001',
            'status_tahap' => 'DRAFT_REVIEW',
        ]);

        // 1. Default Kolom 33 otomatis mengikuti Form E (861) No. E26889900 seri 3
        $pdfDefaultHtml = $this->actingAs($this->admin)
            ->get(route('pdf.pib', $shipment->id))
            ->assertOk()
            ->getContent();
        $this->assertStringContainsString('FORM E NO. E26889900 (3)', $pdfDefaultHtml);

        // 2. Halaman Edit PIB menyediakan editor Kolom 33 di Tab Barang & Preview PDF PIB
        $this->actingAs($this->admin)
            ->get(route('bc20.edit', $bc20->id))
            ->assertOk()
            ->assertSee('x-model="w.barang[item._origIdx].keterangan_fasilitas"', false)
            ->assertSee('x-model="barangForm.keterangan_fasilitas"', false)
            ->assertSee('x-model="item.keterangan_fasilitas"', false)
            ->assertSee('Sesuaikan Kolom 33 (Form E)');

        // 3. Simpan perubahan custom Kolom 33 via wizard_payload (dipakai Tab Barang & Preview)
        $wizardPayload = [
            'header' => ['kode_kantor' => '040300', 'pelabuhan_bongkar' => 'IDTPP'],
            'entitas' => [
                'importir_nama' => $this->client->name,
                'importir_npwp' => $this->client->npwp,
                'importir_alamat' => $this->client->address,
                'supplier_nama' => 'JIANGSU MATERIALS CO',
                'supplier_negara' => 'CN',
            ],
            'dokumen' => [
                ['seriDokumen' => 1, 'kodeDokumen' => '380', 'nomorDokumen' => 'INV-FE-001', 'tanggalDokumen' => '2026-12-01'],
                ['seriDokumen' => 2, 'kodeDokumen' => '705', 'nomorDokumen' => 'BL-FE-001', 'tanggalDokumen' => '2026-12-02'],
                ['seriDokumen' => 3, 'kodeDokumen' => '861', 'nomorDokumen' => 'E26889900-REV', 'tanggalDokumen' => '2026-12-03'],
            ],
            'pengangkut' => [
                'nama_sarana_pengangkut' => 'COSCO HOPE',
                'pelabuhan_muat' => 'CNSHA',
                'pelabuhan_bongkar' => 'IDTPP',
            ],
            'kemasan' => [['seriKemasan' => 1, 'kodeJenisKemasan' => 'PK', 'jumlahKemasan' => 10, 'merkKemasan' => '-']],
            'transaksi' => [
                'kode_valuta' => 'USD',
                'ndbm_kurs' => 16000,
                'fob' => 10000,
                'freight' => 500,
                'asuransi' => 50,
                'bruto' => 1200,
                'netto' => 1000,
            ],
            'barang' => [
                [
                    'seri' => 1,
                    'hs_code' => '38244000',
                    'uraian' => 'PCE CONCRETE ADMIXTURE',
                    'negara_asal' => 'CN',
                    'jumlah' => 10,
                    'satuan' => 'TNE',
                    'jumlah_kemasan' => 10,
                    'kemasan' => 'PK',
                    'netto' => 500,
                    'bruto' => 600,
                    'fob' => 5000,
                    'tarif_bm' => 0,
                    'kode_fasilitas_bm' => '4',
                    'keterangan_fasilitas' => '- SKEMA ACFTA FORM E NO. E26889900-REV SERI 3 (EDIT MANUAL)',
                ],
                [
                    'seri' => 2,
                    'hs_code' => '38244000',
                    'uraian' => 'PCE RETARDER ADMIXTURE',
                    'negara_asal' => 'CN',
                    'jumlah' => 10,
                    'satuan' => 'TNE',
                    'jumlah_kemasan' => 10,
                    'kemasan' => 'PK',
                    'netto' => 500,
                    'bruto' => 600,
                    'fob' => 5000,
                    'tarif_bm' => 0,
                    'kode_fasilitas_bm' => '4',
                    'keterangan_fasilitas' => '',
                ],
            ],
        ];

        $this->actingAs($this->admin)
            ->putJson(route('bc20.update', $bc20->id), [
                'wizard_payload' => json_encode($wizardPayload),
            ])
            ->assertOk()
            ->assertJson(['success' => true]);

        $pdfUpdatedHtml = $this->actingAs($this->admin)
            ->get(route('pdf.pib', $shipment->id))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('- SKEMA ACFTA FORM E NO. E26889900-REV SERI 3 (EDIT MANUAL)', $pdfUpdatedHtml);
        $this->assertStringContainsString('FORM E NO. E26889900-REV (3)', $pdfUpdatedHtml);
    }

    public function test_pib_column_33_auto_detects_multiple_fta_and_facility_schemes_and_exposes_preset_picker(): void
    {
        $dokumenList = [
            ['seriDokumen' => 1, 'kodeDokumen' => '861', 'nomorDokumen' => 'D2026-001', 'tanggalDokumen' => '2026-12-01'],
            ['seriDokumen' => 2, 'kodeDokumen' => '861', 'nomorDokumen' => 'AK-2026-02', 'tanggalDokumen' => '2026-12-01'],
            ['seriDokumen' => 3, 'kodeDokumen' => '911', 'nomorDokumen' => 'SK-MK-911', 'tanggalDokumen' => '2026-12-01'],
            ['seriDokumen' => 4, 'kodeDokumen' => '810', 'nomorDokumen' => 'PI-BESI-810', 'tanggalDokumen' => '2026-12-01'],
            ['seriDokumen' => 5, 'kodeDokumen' => '861', 'nomorDokumen' => 'JP-SKA-05', 'tanggalDokumen' => '2026-12-01'],
        ];

        $payload = \App\Services\Ceisa\DocumentBC20Service::buildPayload([
            'nomor_aju' => '00002001062020261209000099',
            'kode_kantor' => '040300',
            'supplier_negara' => 'CN',
            'ndbm_kurs' => 16000,
            'fob' => 5000,
            'dokumen' => $dokumenList,
            'barang' => [
                [
                    'hs_code' => '39011012',
                    'uraian' => 'POLYETHYLENE THAILAND',
                    'negara_asal' => 'TH',
                    'jumlah' => 10,
                    'satuan' => 'TNE',
                    'netto' => 100,
                    'fob' => 1000,
                    'kode_fasilitas_bm' => '4',
                    'barang_dokumen' => [['seriDokumen' => 1]],
                ],
                [
                    'hs_code' => '72083900',
                    'uraian' => 'STEEL COIL KOREA',
                    'negara_asal' => 'KR',
                    'jumlah' => 5,
                    'satuan' => 'TNE',
                    'netto' => 100,
                    'fob' => 1000,
                    'kode_fasilitas_bm' => '4',
                    'barang_dokumen' => [['seriDokumen' => 2]],
                ],
                [
                    'hs_code' => '84798990',
                    'uraian' => 'MESIN INDUSTRI SK 911',
                    'negara_asal' => 'DE',
                    'jumlah' => 1,
                    'satuan' => 'PCE',
                    'netto' => 100,
                    'fob' => 1000,
                    'kode_fasilitas_bm' => '5',
                    'barang_dokumen' => [['seriDokumen' => 3]],
                ],
                [
                    'hs_code' => '72104919',
                    'uraian' => 'BAJA LAPIS SENG',
                    'negara_asal' => 'CN',
                    'pernyataan_lartas' => 'LARTAS',
                    'jumlah' => 2,
                    'satuan' => 'TNE',
                    'netto' => 100,
                    'fob' => 1000,
                    'kode_fasilitas_bm' => '1',
                    'barang_dokumen' => [['seriDokumen' => 4]],
                ],
                [
                    'hs_code' => '87089999',
                    'uraian' => 'SPAREPART JEPANG',
                    'negara_asal' => 'JP',
                    'jumlah' => 10,
                    'satuan' => 'PCE',
                    'netto' => 100,
                    'fob' => 1000,
                    'kode_fasilitas_bm' => '4',
                    'barang_dokumen' => [['seriDokumen' => 5]],
                ],
            ],
        ]);

        $this->assertSame('- PREFERENSI TARIF IMPORTASI ASEAN (ATIGA) - FORM D NO. D2026-001 (1)', $payload['barang'][0]['keteranganFasilitas']);
        $this->assertSame('- PREFERENSI TARIF IMPORTASI ASEAN-KOREA (AKFTA) - FORM AK NO. AK-2026-02 (2)', $payload['barang'][1]['keteranganFasilitas']);
        $this->assertSame('- FASILITAS PEMBEBASAN / KERINGANAN BM - SK NO. SK-MK-911 (3)', $payload['barang'][2]['keteranganFasilitas']);
        $this->assertSame('- WAJIB PEMENUHAN LARTAS - DOK 810 NO. PI-BESI-810 (4)', $payload['barang'][3]['keteranganFasilitas']);
        $this->assertSame('- PREFERENSI TARIF IMPORTASI INDONESIA-JAPAN (IJEPA) - SKA NO. JP-SKA-05 (5)', $payload['barang'][4]['keteranganFasilitas']);

        $bc20 = CeisaDocument::create([
            'client_id' => $this->client->id,
            'document_type' => 'BC20',
            'nomor_aju' => '00002001062020261209000099',
            'status' => 'DRAFT',
            'raw_payload' => $payload,
        ]);

        $this->actingAs($this->admin)
            ->get(route('bc20.edit', $bc20->id))
            ->assertOk()
            ->assertSee('kolom33Presets', false)
            ->assertSee('applyKolom33Preset(w.barang[item._origIdx], $event.target.value)', false)
            ->assertSee('applyKolom33Preset(barangForm, $event.target.value)', false)
            ->assertSee('applyKolom33Preset(item, $event.target.value)', false);
    }

    public function test_combined_facility_and_lartas_requirements_with_manual_bm_and_col33_override(): void
    {
        $dokumenList = [
            ['seriDokumen' => 1, 'kodeDokumen' => '380', 'nomorDokumen' => 'INV-2026-88', 'tanggalDokumen' => '2026-12-01'],
            ['seriDokumen' => 2, 'kodeDokumen' => '705', 'nomorDokumen' => 'BL-2026-88', 'tanggalDokumen' => '2026-12-01'],
            ['seriDokumen' => 3, 'kodeDokumen' => '861', 'nomorDokumen' => 'E26009911', 'tanggalDokumen' => '2026-12-02'],
            ['seriDokumen' => 4, 'kodeDokumen' => '853', 'nomorDokumen' => 'LS-KMD-4455', 'tanggalDokumen' => '2026-12-02'],
        ];

        $payload = \App\Services\Ceisa\DocumentBC20Service::buildPayload([
            'nomor_aju' => '00002001062020261210000077',
            'kode_kantor' => '040300',
            'supplier_negara' => 'CN',
            'ndbm_kurs' => 16000,
            'fob' => 1000,
            'dokumen' => $dokumenList,
            'barang' => [
                [
                    'hs_code' => '72104919',
                    'uraian' => 'GALVANIZED STEEL SHEET',
                    'negara_asal' => 'CN',
                    'pernyataan_lartas' => 'LARTAS',
                    'jumlah' => 10,
                    'satuan' => 'TNE',
                    'netto' => 1000,
                    'fob' => 1000,
                    'tarif_bm' => 12.5,
                    'kode_fasilitas_bm' => '4',
                    'barang_dokumen' => [['seriDokumen' => 3], ['seriDokumen' => 4]],
                ],
            ],
        ]);

        $expectedCol33 = "- PREFERENSI TARIF IMPORTASI ASEAN-CHINA (ACFTA) - FORM E NO. E26009911 (3)\n- WAJIB PEMENUHAN LARTAS - DOK 853 NO. LS-KMD-4455 (4)";
        $this->assertSame($expectedCol33, $payload['barang'][0]['keteranganFasilitas']);
        $linkedSeris = collect($payload['barang'][0]['barangDokumen'])->pluck('seriDokumen')->all();
        $this->assertContains(3, $linkedSeris);
        $this->assertContains(4, $linkedSeris);

        $shipment = Shipment::create([
            'project_no' => 'PRJ-BM-COL33-01',
            'type' => 'IMPORT',
            'status_tahap' => 'DRAFT_REVIEW',
            'client_id' => $this->client->id,
            'shipping_vendor_id' => $this->vendor->id,
            'nomor_bl_awb' => 'BL-2026-88',
        ]);

        $bc20 = CeisaDocument::create([
            'client_id' => $this->client->id,
            'shipment_id' => $shipment->id,
            'document_type' => 'BC20',
            'nomor_aju' => '00002001062020261210000077',
            'status' => 'DRAFT',
            'raw_payload' => $payload,
        ]);

        // Edit page exposes inline BM %, Fasilitas BM, Lartas & Kolom 33 editors + Preview controls
        $this->actingAs($this->admin)
            ->get(route('bc20.edit', $bc20->id))
            ->assertOk()
            ->assertSee('x-model.number="w.barang[item._origIdx].tarif_bm"', false)
            ->assertSee('x-model="w.barang[item._origIdx].kode_fasilitas_bm"', false)
            ->assertSee('x-model="w.barang[item._origIdx].pernyataan_lartas"', false)
            ->assertSee('x-model.number="item.tarif_bm"', false)
            ->assertSee('x-model="item.kode_fasilitas_bm"', false);

        // Save manual override for BM (tarif + fasilitas '1' Dibayar) and manual Column 33 text
        $wizardPayload = [
            'header' => ['kode_kantor' => '040300', 'pelabuhan_bongkar' => 'IDTPP'],
            'entitas' => [
                'importir_nama' => 'PT Test',
                'importir_npwp' => '012345678901234',
                'supplier_nama' => 'China Mill',
                'supplier_negara' => 'CN',
            ],
            'pengangkut' => [
                'nama_sarana_pengangkut' => 'MV OVERRIDE',
                'nomor_voyage' => 'V.10',
                'pelabuhan_muat' => 'CNSHA',
                'pelabuhan_bongkar' => 'IDTPP',
            ],
            'transaksi' => [
                'kode_valuta' => 'USD',
                'ndbm_kurs' => 16000,
                'fob' => 1000,
                'freight' => 0,
                'asuransi' => 0,
                'bruto' => 1100,
                'netto' => 1000,
            ],
            'dokumen' => $dokumenList,
            'kemasan' => [['kodeJenisKemasan' => 'PK', 'jumlahKemasan' => 10, 'merkKemasan' => '-']],
            'kontainer' => [['nomorKontainer' => 'CNTU1234567', 'kodeUkuranKontainer' => '20', 'kodeJenisKontainer' => '8']],
            'barang' => [[
                'seri' => 1,
                'hs_code' => '72104919',
                'uraian' => 'GALVANIZED STEEL SHEET',
                'negara_asal' => 'CN',
                'pernyataan_lartas' => 'LARTAS',
                'jumlah' => 10,
                'satuan' => 'TNE',
                'jumlah_kemasan' => 10,
                'kemasan' => 'PK',
                'netto' => 1000,
                'bruto' => 1100,
                'fob' => 1000,
                'tarif_bm' => 15.0,
                'tarif_ppn' => 11.0,
                'tarif_pph' => 2.5,
                'kode_fasilitas_bm' => '1',
                'kode_fasilitas_ppn' => '1',
                'kode_fasilitas_pph' => '1',
                'barang_dokumen' => [['seriDokumen' => 4]],
                'keterangan_fasilitas' => '- EDIT MANUAL PERSYARATAN LS NO. LS-KMD-4455 (4)',
            ]],
        ];

        $this->actingAs($this->admin)
            ->putJson(route('bc20.update', $bc20->id), [
                'wizard_payload' => json_encode($wizardPayload),
            ])
            ->assertOk()
            ->assertJsonPath('success', true);

        $bc20->refresh();
        $savedItem = $bc20->raw_payload['barang'][0];
        $this->assertSame('- EDIT MANUAL PERSYARATAN LS NO. LS-KMD-4455 (4)', $savedItem['keteranganFasilitas']);
        $this->assertSame(15.0, (float) $savedItem['barangTarif'][0]['tarif']);
        $this->assertSame('1', (string) $savedItem['barangTarif'][0]['kodeFasilitasTarif']);
        // 15% * (1000 * 16000) = 2,400,000
        $this->assertEquals(2400000.0, (float) $bc20->raw_payload['pungutan']['BM']['dibayar']);
    }
}

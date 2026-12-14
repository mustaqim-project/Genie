<?php

namespace Tests\Feature;

use App\Models\CeisaDocument;
use App\Models\Client;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Shipment;
use App\Models\ShippingVendor;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class BcToDoTrafficSyncTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();

        Storage::fake('public');
        Storage::fake('private');

        $perms = [
            'document.view',
            'document.create',
            'document.edit',
            'document.edit_after_ceisa',
            'do.view',
            'do.process',
            'traffic.view',
            'traffic.process',
        ];
        $permIds = [];
        foreach ($perms as $code) {
            $permIds[] = Permission::firstOrCreate(['code' => $code], ['name' => $code, 'module' => 'core'])->id;
        }

        $role = Role::firstOrCreate(['code' => 'R-SUPER-ADMIN'], ['name' => 'Super Administrator']);
        $role->permissions()->syncWithoutDetaching($permIds);

        $this->user = User::factory()->create(['is_active' => true]);
        $this->user->roles()->sync([$role->id]);
    }

    public function test_bc20_wizard_update_syncs_all_operational_fields_to_do_and_traffic(): void
    {
        $this->actingAs($this->user);

        $initialClient = Client::create([
            'code' => 'CL-BC20-INIT',
            'name' => 'PT IMPOR AWAL MANDIRI',
            'npwp' => '0111222333444000',
            'client_type' => 'IMPORTIR_UMUM',
        ]);
        $updatedClient = Client::create([
            'code' => 'CL-BC20-UPD',
            'name' => 'PT IMPOR SEJAHTERA ABADI',
            'npwp' => '0998887776665550',
            'client_type' => 'IMPORTIR_UMUM',
        ]);
        $evergreen = ShippingVendor::firstOrCreate(
            ['code' => 'EGLV'],
            [
                'name' => 'EVERGREEN LINE INDONESIA',
                'email' => 'do@evergreen-test.co.id',
                'pic_email' => 'cs.eglv@evergreen-test.co.id',
                'is_active' => true,
            ]
        );

        // 1. Buat BC 2.0 awal
        $this->post(route('bc20.store'), [
            'kode_kantor' => '040300',
            'ndbm_kurs' => 16000,
            'kode_valuta' => 'USD',
            'fob' => 10000,
            'freight' => 500,
            'asuransi' => 50,
            'bruto' => 2500,
            'netto' => 2200,
            'supplier_nama' => 'SHANGHAI SUPPLIER LTD',
            'supplier_negara' => 'CN',
            'importir_nama' => $initialClient->name,
            'importir_npwp' => $initialClient->npwp,
            'invoice_no' => 'INV-BC20-INIT',
            'invoice_date' => '2026-12-10',
            'bl_no' => 'BL-INIT-001',
            'bl_date' => '2026-12-10',
            'nama_sarana_pengangkut' => 'MV KAPAL AWAL',
            'nomor_voyage' => 'V.100',
            'pelabuhan_muat' => 'CNSHA',
            'pelabuhan_bongkar' => 'IDTPP',
            'tanggal_tiba' => '2026-12-20',
            'kode_tps' => 'TPKS',
            'barang' => [
                [
                    'hs_code' => '84713090',
                    'uraian' => 'KOMPONEN KOMPUTER AWAL',
                    'jumlah' => 10,
                    'satuan' => 'PCE',
                    'netto' => 2200,
                    'bruto' => 2500,
                    'fob' => 10000,
                ],
            ],
        ])->assertRedirect();

        $bc20 = CeisaDocument::where('jenis_dokumen', '20')->latest('created_at')->firstOrFail();
        $shipment = $bc20->shipment()->firstOrFail();

        $this->assertSame($initialClient->id, $shipment->client_id);
        $this->assertSame('BL-INIT-001', $shipment->nomor_bl_awb);
        $this->assertSame('MV KAPAL AWAL', $shipment->nama_kapal);

        // Simulasikan waktu ETA spesifik dari tim DO pada tanggal 2026-12-25
        $shipment->update(['eta_date' => '2026-12-25 14:30:00']);

        // 2. Edit via Wizard BC 2.0: ubah importir, B/L, kapal, voyage, POL/POD, TPS, kontainer multi-row, kemasan, & barang
        $wizardPayload = [
            'header' => [
                'kode_kantor' => '040300',
                'pelabuhan_bongkar' => 'IDTPP',
            ],
            'entitas' => [
                'importir_nama' => $updatedClient->name,
                'importir_npwp' => $updatedClient->npwp,
                'supplier_nama' => 'SHANGHAI UPDATED EXPORTER CO',
                'supplier_negara' => 'CN',
            ],
            'pengangkut' => [
                'cara_angkut' => '1',
                'nama_sarana_pengangkut' => 'MV EVER UPDATED',
                'nomor_voyage' => 'V.999E',
                'pelabuhan_muat' => 'CNYTN',
                'pelabuhan_bongkar' => 'IDTPP',
                'kode_tps' => 'JICT',
                'tanggal_tiba' => '2026-12-25',
            ],
            'transaksi' => [
                'kode_valuta' => 'USD',
                'ndbm_kurs' => 16250,
                'fob' => 18000,
                'freight' => 1000,
                'asuransi' => 100,
                'bruto' => 4200,
                'netto' => 3900,
            ],
            'kemasan' => [
                ['seriKemasan' => 1, 'jumlahKemasan' => 25, 'kodeJenisKemasan' => 'CT', 'merkKemasan' => 'NM'],
            ],
            'kontainer' => [
                ['seriKontainer' => 1, 'nomorKontainer' => 'EGSU1111111', 'kodeUkuranKontainer' => '40', 'kodeJenisKontainer' => '8'],
                ['seriKontainer' => 2, 'nomorKontainer' => 'EGSU2222222', 'kodeUkuranKontainer' => '40', 'kodeJenisKontainer' => '8'],
            ],
            'dokumen' => [
                ['kodeDokumen' => '380', 'nomorDokumen' => 'INV-BC20-UPD', 'tanggalDokumen' => '2026-12-11'],
                ['kodeDokumen' => '705', 'nomorDokumen' => 'EGLV-BL-998877', 'tanggalDokumen' => '2026-12-12'],
            ],
            'barang' => [
                [
                    'posTarif' => '84713090',
                    'uraian' => 'MESIN PENGOLAH DATA INDUSTRI',
                    'jumlahSatuan' => 25,
                    'kodeSatuanBarang' => 'PCE',
                    'netto' => 3900,
                    'bruto' => 4200,
                    'fob' => 18000,
                ],
            ],
        ];

        $this->putJson(route('bc20.update', $bc20->id), [
            'wizard_payload' => $wizardPayload,
        ])->assertOk()->assertJsonPath('success', true);

        $shipment->refresh();
        $this->assertSame($updatedClient->id, $shipment->client_id);
        $this->assertSame('IMPORT_BC20', $shipment->jenis_layanan);
        $this->assertSame('EGLV-BL-998877', $shipment->nomor_bl_awb);
        $this->assertSame('2026-12-12', $shipment->tgl_bl_awb?->format('Y-m-d'));
        $this->assertSame('MV EVER UPDATED', $shipment->nama_kapal);
        $this->assertSame('V.999E', $shipment->voyage_no);
        $this->assertSame('CNYTN', $shipment->pelabuhan_muat);
        $this->assertSame('IDTPP', $shipment->pelabuhan_bongkar);
        $this->assertSame('JICT', $shipment->tps_location);
        // Tanggal sama -> jam:menit 14:30:00 dari DO tetap terjaga
        $this->assertSame('2026-12-25 14:30:00', $shipment->eta_date?->format('Y-m-d H:i:s'));
        $this->assertSame(2, (int) $shipment->total_kontainer);
        $this->assertSame('EGSU1111111, EGSU2222222', $shipment->nomor_kontainer);
        $this->assertSame(25, (int) $shipment->total_kemasan);
        $this->assertSame('CT', $shipment->jenis_kemasan);
        $this->assertEqualsWithDelta(4200.0, (float) $shipment->total_bruto, 0.01);
        $this->assertEqualsWithDelta(3900.0, (float) $shipment->total_netto, 0.01);
        $this->assertStringContainsString('MESIN PENGOLAH DATA INDUSTRI', (string) $shipment->commodity_summary);
        $this->assertSame($evergreen->id, $shipment->shipping_vendor_id);

        // Verifikasi langsung tampil dan dapat dicari di /core/do & /core/traffic
        $doRes = $this->get(route('core.do.index', ['search' => 'EGLV-BL-998877']))->assertOk();
        $doRes->assertSee($shipment->project_no);
        $doRes->assertSee($updatedClient->name);
        $doRes->assertSee('EGLV-BL-998877');
        $doRes->assertSee('MV EVER UPDATED / V.999E');
        $doRes->assertSee('25/12/2026 14:30');

        $trafficRes = $this->get(route('core.traffic.index', ['search' => 'MV EVER UPDATED']))->assertOk();
        $trafficRes->assertSee($shipment->project_no);
        $trafficRes->assertSee($updatedClient->name);
        $trafficRes->assertSee('EGLV-BL-998877');
        $trafficRes->assertSee('MV EVER UPDATED');
        $trafficRes->assertSee('V.999E');
        $trafficRes->assertSee('JICT');

        // 3. Ubah tanggal tiba + ubah moda ke Udara (cara_angkut = 4, AWB 740) -> ETA, Free Time, & jenis_layanan terupdate
        $wizardPayload['pengangkut']['cara_angkut'] = '4';
        $wizardPayload['pengangkut']['nama_sarana_pengangkut'] = 'SINGAPORE AIRLINES SQ950';
        $wizardPayload['pengangkut']['nomor_voyage'] = 'SQ950';
        $wizardPayload['pengangkut']['tanggal_tiba'] = '2026-12-27';
        $wizardPayload['dokumen'] = [
            ['kodeDokumen' => '380', 'nomorDokumen' => 'INV-BC20-AIR', 'tanggalDokumen' => '2026-12-11'],
            ['kodeDokumen' => '740', 'nomorDokumen' => '618-12345678', 'tanggalDokumen' => '2026-12-14'],
        ];
        $wizardPayload['kontainer'] = [];

        $this->putJson(route('bc20.update', $bc20->id), [
            'wizard_payload' => $wizardPayload,
        ])->assertOk()->assertJsonPath('success', true);

        $shipment->refresh();
        $this->assertSame('IMPORT_AIR', $shipment->jenis_layanan);
        $this->assertSame('618-12345678', $shipment->nomor_bl_awb);
        $this->assertSame('SINGAPORE AIRLINES SQ950', $shipment->nama_kapal);
        $this->assertSame('2026-12-27', $shipment->eta_date?->format('Y-m-d'));
        $this->assertSame('2027-01-03', $shipment->free_time_expired_at?->format('Y-m-d'));
        $this->assertSame(0, (int) $shipment->total_kontainer);
        $this->assertNull($shipment->nomor_kontainer);

        $this->get(route('core.traffic.index', ['search' => '618-12345678']))
            ->assertOk()
            ->assertSee('SINGAPORE AIRLINES SQ950')
            ->assertSee('618-12345678');
    }

    public function test_bc30_wizard_update_syncs_vessel_bl_tps_containers_and_etd_to_do_and_traffic(): void
    {
        $this->actingAs($this->user);

        $exporter = Client::create([
            'code' => 'CL-BC30-SYNC',
            'name' => 'PT EKSPOR NUSANTARA MAJU',
            'npwp' => '0776665554443330',
            'client_type' => 'EKSPORTIR',
        ]);

        // 1. Buat BC 3.0 awal
        $this->post(route('bc30.store'), [
            'kode_kantor' => '040300',
            'ndbm_kurs' => 16100,
            'kode_valuta' => 'USD',
            'fob' => 20000,
            'freight' => 800,
            'asuransi' => 100,
            'bruto' => 5500,
            'netto' => 5000,
            'buyer_nama' => 'SINGAPORE BUYER PTE LTD',
            'buyer_negara' => 'SG',
            'invoice_no' => 'INV-EXP-INIT',
            'invoice_date' => '2026-12-10',
            'bl_no' => 'EXP-BL-001',
            'bl_date' => '2026-12-10',
            'nama_sarana_pengangkut' => 'MV EKSPOR AWAL',
            'nomor_voyage' => 'EXP01',
            'pelabuhan_muat' => 'IDTPP',
            'pelabuhan_bongkar' => 'SGSIN',
            'kode_tps' => 'TPS1',
            'tanggal_ekspor' => '2026-12-22',
            'barang' => [
                [
                    'hs_code' => '40012200',
                    'uraian' => 'NATURAL RUBBER SHEET',
                    'jumlah' => 50,
                    'satuan' => 'KGM',
                    'netto' => 5000,
                    'fob' => 20000,
                ],
            ],
        ])->assertRedirect();

        $bc30 = CeisaDocument::where('jenis_dokumen', '30')->latest('created_at')->firstOrFail();
        $shipment = $bc30->shipment()->firstOrFail();
        $this->assertSame('EKSPORT_BC30', $shipment->jenis_layanan);

        // 2. Edit via Wizard BC 3.0: ubah eksportir, kapal, voyage, B/L, TPS, ETD, & multi-kontainer
        $wizardPayload = [
            'header' => [
                'kode_kantor' => '040300',
                'pelabuhan_muat' => 'IDTPP',
                'pelabuhan_ekspor' => 'IDTPP',
                'pelabuhan_bongkar' => 'NLRTM',
            ],
            'entitas' => [
                'eksportir_nama' => $exporter->name,
                'eksportir_npwp' => $exporter->npwp,
                'buyer_nama' => 'ROTTERDAM TRADE BV',
                'buyer_negara' => 'NL',
            ],
            'pengangkut' => [
                'cara_angkut' => '1',
                'nama_sarana_pengangkut' => 'MV EXPORT SYNC',
                'voyage_no' => 'EXP88',
                'tanggal_ekspor' => '2026-12-28',
                'kode_tps' => 'KOJA',
            ],
            'transaksi' => [
                'kode_valuta' => 'USD',
                'ndbm_kurs' => 16300,
                'fob' => 32000,
                'freight' => 1200,
                'asuransi' => 150,
            ],
            'kemasan' => [
                'bruto' => 9800,
                'netto' => 9200,
                'rows' => [
                    ['seri' => 1, 'jumlah' => 40, 'jenis' => 'PK', 'merk' => 'EXP-NM'],
                ],
                'kontainer_rows' => [
                    ['nomor' => 'MSKU1234567', 'ukuran' => '40', 'jenis' => '8', 'tipe' => '1'],
                    ['nomor' => 'MSKU7654321', 'ukuran' => '40', 'jenis' => '8', 'tipe' => '1'],
                ],
            ],
            'kesiapan' => [
                'pic_pembuat' => 'Andi Ekspor',
                'lokasi_siap_periksa' => 'Gudang Marunda',
                'tanggal_periksa' => '2026-12-26',
            ],
            'pernyataan' => [
                'nama_ttd' => 'Andi Ekspor',
                'tanggal_ttd' => '2026-12-14',
                'kota_ttd' => 'JAKARTA',
                'jabatan_ttd' => 'KUASA EKSPORTIR',
            ],
            'dokumen' => [
                ['kodeDokumen' => '380', 'nomorDokumen' => 'INV-EXP-SYNC', 'tanggalDokumen' => '2026-12-14'],
                ['kodeDokumen' => '705', 'nomorDokumen' => 'MSKU-EXP-778899', 'tanggalDokumen' => '2026-12-15'],
            ],
            'barang' => [
                [
                    'hs_code' => '15111000',
                    'uraian' => 'CRUDE PALM OIL REFINED',
                    'jumlah' => 9200,
                    'satuan' => 'KGM',
                    'netto' => 9200,
                    'bruto' => 9800,
                    'fob' => 32000,
                ],
            ],
        ];

        $this->putJson(route('bc30.update', $bc30->id), [
            'wizard_payload' => $wizardPayload,
        ])->assertOk()->assertJsonPath('success', true);

        $shipment->refresh();
        $this->assertSame($exporter->id, $shipment->client_id);
        $this->assertSame('MSKU-EXP-778899', $shipment->nomor_bl_awb);
        $this->assertSame('2026-12-15', $shipment->tgl_bl_awb?->format('Y-m-d'));
        $this->assertSame('MV EXPORT SYNC', $shipment->nama_kapal);
        $this->assertSame('EXP88', $shipment->voyage_no);
        $this->assertSame('IDTPP', $shipment->pelabuhan_muat);
        $this->assertSame('NLRTM', $shipment->pelabuhan_bongkar);
        $this->assertSame('KOJA', $shipment->tps_location);
        $this->assertSame('2026-12-28', $shipment->etd_date?->format('Y-m-d'));
        $this->assertSame(2, (int) $shipment->total_kontainer);
        $this->assertSame('MSKU1234567, MSKU7654321', $shipment->nomor_kontainer);
        $this->assertSame(40, (int) $shipment->total_kemasan);
        $this->assertSame('PK', $shipment->jenis_kemasan);
        $this->assertStringContainsString('CRUDE PALM OIL REFINED', (string) $shipment->commodity_summary);

        $doRes = $this->get(route('core.do.index', ['search' => 'MSKU-EXP-778899']))->assertOk();
        $doRes->assertSee($shipment->project_no);
        $doRes->assertSee($exporter->name);
        $doRes->assertSee('MSKU-EXP-778899');
        $doRes->assertSee('MV EXPORT SYNC / EXP88');
        $doRes->assertSee('ETD 28/12/2026');

        $trafficRes = $this->get(route('core.traffic.index', ['search' => 'MSKU1234567']))->assertOk();
        $trafficRes->assertSee($shipment->project_no);
        $trafficRes->assertSee($exporter->name);
        $trafficRes->assertSee('MSKU-EXP-778899');
        $trafficRes->assertSee('MV EXPORT SYNC');
        $trafficRes->assertSee('EXP88');
        $trafficRes->assertSee('KOJA');
        $trafficRes->assertSee('ETD 28 Dec 2026');
    }
}

<?php

namespace Tests\Feature;

use App\Models\CeisaDocument;
use App\Models\Client;
use App\Models\Shipment;
use App\Models\ShipmentItem;
use App\Models\User;
use App\Services\Ceisa\CustomsItemSanitizer;
use App\Services\Ceisa\DocumentBC20Service;
use App\Services\Ceisa\DocumentBC30Service;
use App\Services\Shipment\DocumentExtractionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class PibPebPdfStandardAndUnitSanitizerTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;
    protected Client $client;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->admin = User::where('email', 'admin@agungtrans.co.id')->firstOrFail();
        $this->client = Client::create([
            'code' => 'CLI-PDF-STD-01',
            'name' => 'PT Standar Pabean Nusantara',
            'npwp' => '0987654321098765',
            'nib' => '9120009988776',
            'address' => 'Jl. Pelabuhan Ekspor No. 88, Tanjung Priok, Jakarta Utara',
            'is_active' => true,
        ]);
    }

    public function test_unit_sanitizer_and_cargo_parser_prevent_unit_leakage_while_preserving_valid_product_names(): void
    {
        // 1. Direct sanitizer checks
        $cases = [
            ['WIDGET ABC 200 PCS', 'WIDGET ABC', 'PCS'],
            ['STEEL BOLT M10 PCS 500', 'STEEL BOLT M10', 'PCS'],
            ['OPTICAL SENSOR (SET)', 'OPTICAL SENSOR', 'SET'],
            ['ARABICA GREEN COFFEE 300 BAGS', 'ARABICA GREEN COFFEE', 'BAGS'],
            ['INDUSTRIAL PIPE 10 CTNS 200 PCS', 'INDUSTRIAL PIPE', 'PCS'],
            ['HYDRAULIC VALVE / UNIT', 'HYDRAULIC VALVE', 'UNIT'],
            ['DIESEL GENERATOR SET', 'DIESEL GENERATOR SET', null],
            ['POWER SUPPLY UNIT', 'POWER SUPPLY UNIT', null],
        ];

        foreach ($cases as [$raw, $expectedUraian, $expectedUnit]) {
            $res = CustomsItemSanitizer::sanitizeUraianAndUnit($raw);
            $this->assertSame($expectedUraian, $res['uraian'], "Failed uraian for: {$raw}");
            $this->assertSame($expectedUnit, $res['detected_unit'], "Failed detected_unit for: {$raw}");
        }

        // Format satuan never duplicates (never PCE (PCE))
        $this->assertSame('PCE (Piece)', CustomsItemSanitizer::formatSatuanLabel('PCE'));
        $this->assertSame('KGM (Kilogram)', CustomsItemSanitizer::formatSatuanLabel('KGM'));
        $this->assertSame('XYZ', CustomsItemSanitizer::formatSatuanLabel('XYZ'));

        // 2. End-to-end extraction parser test with leaked units in Invoice & 4-col Packing List
        $invText = implode("\n", [
            'COMMERCIAL INVOICE',
            'INVOICE NO: INV-CLEAN-2026-01',
            'B/L NO: BL-CLEAN-2026-01',
            'DESCRIPTION QTY UNIT PRICE AMOUNT',
            '1. STAINLESS STEEL BOLT M10 PCS 500 USD 2.00 USD 1000.00',
            '2. INDUSTRIAL VALVE ASSEMBLY (SET) 10 USD 150.00 USD 1500.00',
            '3. DIESEL GENERATOR SET 2 SETS USD 2500.00 USD 5000.00',
            '4. COPPER TUBE 10 CTNS 200 PCS USD 5.00 USD 1000.00',
            'TOTAL FOB: USD 8500.00',
        ]);

        $plText = implode("\n", [
            'PACKING LIST',
            '1. STAINLESS STEEL BOLT M10 500 PCS 120.50 135.00',
            '2. INDUSTRIAL VALVE ASSEMBLY 10 SET 85.00 95.00',
            '3. DIESEL GENERATOR SET 2 SETS 1400.00 1500.00',
            '4. COPPER TUBE 10 CTNS 200 PCS 310.00 340.00',
        ]);

        $service = app(DocumentExtractionService::class);
        $result = $service->extractFromDocuments(
            [
                'invoice_file' => UploadedFile::fake()->createWithContent('invoice.txt', $invText),
                'packing_list_file' => UploadedFile::fake()->createWithContent('packing_list.txt', $plText),
            ],
            $this->client->id,
            null,
            false,
            'IMPORT'
        );

        $items = collect($result['items']);
        $this->assertGreaterThanOrEqual(4, $items->count());

        $first = $items->firstWhere('nomor_urut', 1);
        $this->assertSame('STAINLESS STEEL BOLT M10', $first['uraian_barang']);
        $this->assertSame('PCE', $first['satuan_barang']);

        $second = $items->firstWhere('nomor_urut', 2);
        $this->assertSame('INDUSTRIAL VALVE ASSEMBLY', $second['uraian_barang']);
        $this->assertSame('SET', $second['satuan_barang']);

        $third = $items->firstWhere('nomor_urut', 3);
        $this->assertSame('DIESEL GENERATOR SET', $third['uraian_barang']);
        $this->assertSame('SET', $third['satuan_barang']);

        $fourth = $items->firstWhere('nomor_urut', 4);
        $this->assertSame('COPPER TUBE', $fourth['uraian_barang']);
        $this->assertSame('PCE', $fourth['satuan_barang']);
    }

    public function test_bc20_update_syncs_shipment_items_and_renders_standard_pib_pdf_with_weights_and_clean_names(): void
    {
        $payload = DocumentBC20Service::buildPayload([
            'kode_kantor' => '040300',
            'ndpbm' => 16000,
            'kode_valuta' => 'USD',
            'fob' => 5000,
            'freight' => 300,
            'asuransi' => 50,
            'bruto' => 1250.75,
            'netto' => 1120.50,
            'importir_nama' => $this->client->name,
            'importir_npwp' => $this->client->npwp,
            'supplier_nama' => 'SHENZHEN PRECISION MFG CO LTD',
            'supplier_negara' => 'CN',
            'invoice_no' => 'INV-PIB-STD-01',
            'invoice_date' => '2026-12-01',
            'nama_sarana_pengangkut' => 'EVER BEFIT',
            'nomor_voyage' => '1219-083A',
            'pelabuhan_muat' => 'CNNSH',
            'pelabuhan_bongkar' => 'IDTPP',
            'barang' => [
                [
                    'hs_code' => '8481.80.99',
                    'uraian' => 'INDUSTRIAL SOLENOID VALVE 200 PCS',
                    'merk' => 'FESTO',
                    'tipe' => 'VUVS-L25',
                    'ukuran' => '1/2 INCH',
                    'spesifikasi' => '24VDC',
                    'negara_asal' => 'CN',
                    'jumlah' => 200,
                    'satuan' => 'PCE',
                    'jumlah_kemasan' => 10,
                    'jenis_kemasan' => 'CT',
                    'netto' => 420.5,
                    'bruto' => 460.0,
                    'fob' => 2000,
                    'tarif_bm' => 5,
                    'tarif_ppn' => 11,
                    'tarif_pph' => 2.5,
                ],
                [
                    'hs_code' => '8502.11.00',
                    'uraian' => 'DIESEL GENERATOR SET',
                    'merk' => 'PERKINS',
                    'tipe' => 'P110-3',
                    'ukuran' => '100KVA',
                    'spesifikasi' => 'SILENT TYPE',
                    'negara_asal' => 'CN',
                    'jumlah' => 2,
                    'satuan' => 'SET',
                    'jumlah_kemasan' => 2,
                    'jenis_kemasan' => 'CR',
                    'netto' => 700.0,
                    'bruto' => 790.75,
                    'fob' => 3000,
                    'tarif_bm' => 5,
                    'tarif_ppn' => 11,
                    'tarif_pph' => 2.5,
                ],
            ],
        ]);

        $doc = CeisaDocument::create([
            'jenis_dokumen' => '20',
            'nomor_aju' => $payload['nomorAju'],
            'kode_kantor' => '040300',
            'status' => 'DRAFT',
            'raw_payload' => $payload,
            'created_by' => $this->admin->id,
        ]);

        $shipment = Shipment::create([
            'project_no' => 'SHP-PIB-STD-01',
            'client_id' => $this->client->id,
            'ceisa_document_id' => $doc->id,
            'jenis_layanan' => 'IMPORT_BC20',
            'nomor_bl_awb' => 'BL-PIB-STD-01',
            'status_tahap' => 'P01_INTAKE',
            'total_bruto' => 0,
            'total_netto' => 0,
        ]);

        // Stale shipment_items row with weight 0 & leaked unit to verify sync + update
        ShipmentItem::create([
            'shipment_id' => $shipment->id,
            'nomor_urut' => 1,
            'uraian_barang' => 'OLD STALE ITEM PCS',
            'kode_hs' => '00000000',
            'berat_netto' => 0,
            'berat_bruto' => 0,
            'nilai_fob' => 0,
        ]);

        // Update via controller -> harus sync shipment_items
        $this->actingAs($this->admin)
            ->putJson(route('bc20.update', $doc->id), [
                'kode_kantor' => '040300',
                'ndbm_kurs' => 16000,
                'kode_valuta' => 'USD',
                'fob' => 5000,
                'freight' => 300,
                'asuransi' => 50,
                'bruto' => 1250.75,
                'netto' => 1120.50,
                'supplier_nama' => 'SHENZHEN PRECISION MFG CO LTD',
                'supplier_negara' => 'CN',
                'invoice_no' => 'INV-PIB-STD-01',
                'invoice_date' => '2026-12-01',
                'nama_sarana_pengangkut' => 'EVER BEFIT',
                'pelabuhan_muat' => 'CNNSH',
                'pelabuhan_bongkar' => 'IDTPP',
                'barang' => [
                    [
                        'hs_code' => '8481.80.99',
                        'uraian' => 'INDUSTRIAL SOLENOID VALVE 200 PCS',
                        'merk' => 'FESTO',
                        'tipe' => 'VUVS-L25',
                        'ukuran' => '1/2 INCH',
                        'spesifikasi' => '24VDC',
                        'negara_asal' => 'CN',
                        'jumlah' => 200,
                        'satuan' => 'PCE',
                        'jumlah_kemasan' => 10,
                        'jenis_kemasan' => 'CT',
                        'netto' => 420.50,
                        'bruto' => 460.00,
                        'fob' => 2000,
                    ],
                    [
                        'hs_code' => '8502.11.00',
                        'uraian' => 'DIESEL GENERATOR SET',
                        'merk' => 'PERKINS',
                        'tipe' => 'P110-3',
                        'ukuran' => '100KVA',
                        'spesifikasi' => 'SILENT TYPE',
                        'negara_asal' => 'CN',
                        'jumlah' => 2,
                        'satuan' => 'SET',
                        'jumlah_kemasan' => 2,
                        'jenis_kemasan' => 'CR',
                        'netto' => 700.00,
                        'bruto' => 790.75,
                        'fob' => 3000,
                    ],
                ],
            ])
            ->assertOk()
            ->assertJson(['success' => true]);

        $syncedItems = ShipmentItem::where('shipment_id', $shipment->id)->orderBy('nomor_urut')->get();
        $this->assertCount(2, $syncedItems);
        $this->assertSame('INDUSTRIAL SOLENOID VALVE', $syncedItems[0]->uraian_barang);
        $this->assertEquals(420.50, (float) $syncedItems[0]->berat_netto);
        $this->assertEquals(460.00, (float) $syncedItems[0]->berat_bruto);
        $this->assertSame('DIESEL GENERATOR SET', $syncedItems[1]->uraian_barang);
        $this->assertEquals(700.00, (float) $syncedItems[1]->berat_netto);

        $html = $this->actingAs($this->admin)
            ->get(route('pdf.pib', $shipment->id))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('1,250.7500 Kg', $html);
        $this->assertStringContainsString('1,120.5000 Kg', $html);
        $this->assertStringContainsString('Berat Bersih: 420.5000 Kg', $html);
        $this->assertStringContainsString('Bruto: 460.0000 Kg', $html);
        $this->assertStringContainsString('Berat Bersih: 700.0000 Kg', $html);
        $this->assertStringContainsString('INDUSTRIAL SOLENOID VALVE', $html);
        $this->assertStringNotContainsString('INDUSTRIAL SOLENOID VALVE 200 PCS', $html);
        $this->assertStringContainsString('DIESEL GENERATOR SET', $html);
        $this->assertStringContainsString('PCE (Piece)', $html);
        $this->assertStringNotContainsString('PCE (PCE)', $html);
        $this->assertStringContainsString('Merk: FESTO, Tipe: VUVS-L25', $html);

        $dl = $this->actingAs($this->admin)->get(route('pdf.pib', $shipment->id) . '?download=1');
        $dl->assertOk();
        $this->assertStringStartsWith('%PDF-', $dl->getContent());
    }

    public function test_bc30_update_syncs_shipment_items_and_renders_official_peb_pdf_without_hardcoded_dummies(): void
    {
        $payload = DocumentBC30Service::buildPayload([
            'kode_kantor' => '040300',
            'ndbm_kurs' => 16100,
            'kode_valuta' => 'USD',
            'fob' => 25000,
            'bruto' => 5400.25,
            'netto' => 5000.00,
            'eksportir_nama' => $this->client->name,
            'eksportir_npwp' => $this->client->npwp,
            'eksportir_alamat' => $this->client->address,
            'buyer_nama' => 'NIPPON MACHINERY TRADING KK',
            'buyer_negara' => 'JP',
            'buyer_alamat' => 'Minato-ku, Tokyo, Japan',
            'nama_sarana_pengangkut' => 'WAN HAI 512',
            'pelabuhan_muat' => 'IDTPP',
            'pelabuhan_bongkar' => 'JPTYO',
            'nama_ttd' => 'BUDI SANTOSO',
            'jabatan_ttd' => 'DIREKTUR OPERASIONAL',
            'kota_ttd' => 'JAKARTA',
            'barang' => [
                [
                    'hs_code' => '7304.41.00',
                    'uraian' => 'SEAMLESS STAINLESS PIPE (PCS)',
                    'merk' => 'KRAKATAU',
                    'tipe' => 'SUS304',
                    'ukuran' => '2 INCH',
                    'spesifikasi' => 'ASTM A312',
                    'kode_daerah_asal' => '3171',
                    'kode_negara_asal' => 'ID',
                    'jumlah' => 500,
                    'satuan' => 'PCE',
                    'jumlah_kemasan' => 25,
                    'jenis_kemasan' => 'BE',
                    'netto' => 3000.0,
                    'bruto' => 3200.25,
                    'fob' => 15000,
                    'tarif_bk' => 0,
                ],
                [
                    'hs_code' => '8483.40.90',
                    'uraian' => 'PRECISION GEAR BOX 40 SETS',
                    'merk' => 'GARUDA-TECH',
                    'tipe' => 'GB-90',
                    'ukuran' => 'STANDARD',
                    'spesifikasi' => 'HARDENED STEEL',
                    'kode_daerah_asal' => '3275',
                    'kode_negara_asal' => 'ID',
                    'jumlah' => 40,
                    'satuan' => 'SET',
                    'jumlah_kemasan' => 40,
                    'jenis_kemasan' => 'CR',
                    'netto' => 2000.0,
                    'bruto' => 2200.0,
                    'fob' => 10000,
                    'tarif_bk' => 2.5,
                ],
            ],
        ]);

        $doc = CeisaDocument::create([
            'jenis_dokumen' => '30',
            'nomor_aju' => $payload['nomorAju'],
            'kode_kantor' => '040300',
            'status' => 'DRAFT',
            'raw_payload' => $payload,
            'created_by' => $this->admin->id,
        ]);

        $shipment = Shipment::create([
            'project_no' => 'SHP-PEB-STD-01',
            'client_id' => $this->client->id,
            'ceisa_document_id' => $doc->id,
            'jenis_layanan' => 'EKSPORT_BC30',
            'nomor_bl_awb' => 'BL-PEB-STD-01',
            'status_tahap' => 'P01_INTAKE',
        ]);

        $this->actingAs($this->admin)
            ->putJson(route('bc30.update', $doc->id), [
                'kode_kantor' => '040300',
                'ndbm_kurs' => 16100,
                'kode_valuta' => 'USD',
                'fob' => 25000,
                'bruto' => 5400.25,
                'netto' => 5000.00,
                'buyer_nama' => 'NIPPON MACHINERY TRADING KK',
                'buyer_negara' => 'JP',
                'nama_sarana_pengangkut' => 'WAN HAI 512',
                'pelabuhan_muat' => 'IDTPP',
                'pelabuhan_bongkar' => 'JPTYO',
                'wizard_payload' => [
                    'header' => [
                        'kode_kantor' => '040300',
                        'pelabuhan_muat' => 'IDTPP',
                        'pelabuhan_bongkar' => 'JPTYO',
                    ],
                    'entitas' => [
                        'eksportir_nama' => $this->client->name,
                        'eksportir_npwp' => $this->client->npwp,
                        'eksportir_alamat' => $this->client->address,
                        'buyer_nama' => 'NIPPON MACHINERY TRADING KK',
                        'buyer_negara' => 'JP',
                        'buyer_alamat' => 'Minato-ku, Tokyo, Japan',
                    ],
                    'pengangkut' => [
                        'nama_sarana_pengangkut' => 'WAN HAI 512',
                        'voyage_no' => '099E',
                    ],
                    'transaksi' => [
                        'kode_valuta' => 'USD',
                        'ndbm_kurs' => 16100,
                        'fob' => 25000,
                    ],
                    'kemasan' => [
                        'bruto' => 5400.25,
                        'netto' => 5000.00,
                    ],
                    'pernyataan' => [
                        'nama_ttd' => 'BUDI SANTOSO',
                        'jabatan_ttd' => 'DIREKTUR OPERASIONAL',
                        'kota_ttd' => 'JAKARTA',
                    ],
                    'barang' => [
                        [
                            'hs_code' => '7304.41.00',
                            'uraian' => 'SEAMLESS STAINLESS PIPE (PCS)',
                            'merk' => 'KRAKATAU',
                            'tipe' => 'SUS304',
                            'ukuran' => '2 INCH',
                            'spesifikasi' => 'ASTM A312',
                            'kode_daerah_asal' => '3171',
                            'kode_negara_asal' => 'ID',
                            'jumlah' => 500,
                            'satuan' => 'PCE',
                            'jumlah_kemasan' => 25,
                            'jenis_kemasan' => 'BE',
                            'netto' => 3000.0,
                            'bruto' => 3200.25,
                            'fob' => 15000,
                            'tarif_bk' => 0,
                        ],
                        [
                            'hs_code' => '8483.40.90',
                            'uraian' => 'PRECISION GEAR BOX 40 SETS',
                            'merk' => 'GARUDA-TECH',
                            'tipe' => 'GB-90',
                            'ukuran' => 'STANDARD',
                            'spesifikasi' => 'HARDENED STEEL',
                            'kode_daerah_asal' => '3275',
                            'kode_negara_asal' => 'ID',
                            'jumlah' => 40,
                            'satuan' => 'SET',
                            'jumlah_kemasan' => 40,
                            'jenis_kemasan' => 'CR',
                            'netto' => 2000.0,
                            'bruto' => 2200.0,
                            'fob' => 10000,
                            'tarif_bk' => 2.5,
                        ],
                    ],
                ],
            ])
            ->assertOk()
            ->assertJson(['success' => true]);

        $syncedItems = ShipmentItem::where('shipment_id', $shipment->id)->orderBy('nomor_urut')->get();
        $this->assertCount(2, $syncedItems);
        $this->assertSame('SEAMLESS STAINLESS PIPE', $syncedItems[0]->uraian_barang);
        $this->assertEquals(3000.00, (float) $syncedItems[0]->berat_netto);
        $this->assertSame('PRECISION GEAR BOX', $syncedItems[1]->uraian_barang);
        $this->assertEquals(2000.00, (float) $syncedItems[1]->berat_netto);

        $html = $this->actingAs($this->admin)
            ->get(route('pdf.peb', $shipment->id))
            ->assertOk()
            ->getContent();

        // Standard BC 3.0 assertions
        $this->assertStringContainsString('PEMBERITAHUAN EKSPOR BARANG (PEB)', $html);
        $this->assertStringContainsString('5,400.2500 Kg', $html);
        $this->assertStringContainsString('5,000.0000 Kg', $html);
        $this->assertStringContainsString('LEMBAR LANJUTAN DATA BARANG EKSPOR', $html);
        $this->assertStringContainsString('Berat Bersih: 3,000.0000 Kg', $html);
        $this->assertStringContainsString('Bruto: 3,200.2500 Kg', $html);
        $this->assertStringContainsString('Berat Bersih: 2,000.0000 Kg', $html);
        $this->assertStringContainsString('SEAMLESS STAINLESS PIPE', $html);
        $this->assertStringNotContainsString('SEAMLESS STAINLESS PIPE (PCS)', $html);
        $this->assertStringContainsString('PRECISION GEAR BOX', $html);
        $this->assertStringNotContainsString('PRECISION GEAR BOX 40 SETS', $html);
        $this->assertStringContainsString('PCE (Piece)', $html);
        $this->assertStringContainsString('SET (Set / Stel)', $html);
        $this->assertStringContainsString('NIPPON MACHINERY TRADING KK', $html);
        $this->assertStringContainsString('BUDI SANTOSO', $html);

        // Zero hardcoded dummy strings
        $this->assertStringNotContainsString('ARABICA GREEN COFFEE', $html);
        $this->assertStringNotContainsString('Narogong', $html);
        $this->assertStringNotContainsString('SITI RAHMAWATI', $html);
        $this->assertStringNotContainsString('GLOBAL COMMODITIES', $html);

        $dl = $this->actingAs($this->admin)->get(route('pdf.peb', $shipment->id) . '?download=1');
        $dl->assertOk();
        $this->assertStringStartsWith('%PDF-', $dl->getContent());
    }
}

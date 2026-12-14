<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\CeisaDocument;
use App\Models\Client;
use App\Models\Shipment;
use App\Models\ShipmentItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CeisaPullCreateByNomorAjuTest extends TestCase
{
    use RefreshDatabase;

    protected User $docUser;
    protected User $financeUser;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();

        $this->docUser = User::where('email', 'doc.staff@agungtrans.co.id')->firstOrFail();
        $this->financeUser = User::where('email', 'finance@agungtrans.co.id')->firstOrFail();
    }

    public function test_bc20_and_bc30_index_render_tarik_nomor_aju_modal_and_routes(): void
    {
        $this->actingAs($this->docUser)
            ->get(route('bc20.index'))
            ->assertStatus(200)
            ->assertSee('Tarik Nomor Aju')
            ->assertSee(route('bc20.pull-by-aju'), false);

        $this->actingAs($this->docUser)
            ->get(route('bc30.index'))
            ->assertStatus(200)
            ->assertSee('Tarik Nomor Aju')
            ->assertSee(route('bc30.pull-by-aju'), false);
    }

    public function test_bc20_pull_by_nomor_aju_fetches_ceisa_and_creates_document_shipment_items_idempotently(): void
    {
        $aju = '00002004030020261214000777';

        config([
            'ceisa.api.mock_mode' => false,
            'ceisa.api.base_url' => 'https://apis-gw.beacukai.go.id/v2/openapi',
            'ceisa.api.auth_url' => 'https://apis-gw.beacukai.go.id/v1/openapi-auth/user/login',
            'ceisa.api.username' => 'tester_ceisa',
            'ceisa.api.password' => 'secret_pass',
            'ceisa.api.api_key' => 'test-key',
        ]);
        Cache::forget('ceisa_access_token_' . md5('tester_ceisa'));

        Http::fake([
            'https://apis-gw.beacukai.go.id/v1/openapi-auth/user/login' => Http::response([
                'status' => 'success',
                'item' => ['access_token' => 'jwt-bc20-pull-create'],
            ], 200),
            "https://apis-gw.beacukai.go.id/v2/openapi/status/{$aju}" => Http::response([
                'status' => 'true',
                'data' => [
                    'nomorAju' => $aju,
                    'jenisDokumen' => '20',
                    'kodeKantor' => '040300',
                    'nomorDaftar' => '654321',
                    'tanggalDaftar' => '2026-12-14',
                    'kodeValuta' => 'USD',
                    'ndbm' => 16200,
                    'cif' => 25000,
                    'cifRupiah' => 405000000,
                    'bruto' => 1450.5,
                    'netto' => 1320.0,
                    'jumlahKemasan' => 45,
                    'jenisKemasan' => 'PK',
                    'jumlahKontainer' => 1,
                    'nomorKontainer' => 'MSCU9876543',
                    'nomorBl' => 'BL-CEISA-PULL-20',
                    'tanggalBl' => '2026-12-10',
                    'pelabuhanMuat' => 'CNSHA',
                    'pelabuhanBongkar' => 'IDTPP',
                    'kodeTps' => 'JICT',
                    'nomorBc11' => 'BC11-2026-88',
                    'entitas' => [
                        ['kodeEntitas' => '1', 'namaEntitas' => 'PT IMPORTIR NUSANTARA JAYA', 'nomorIdentitas' => '019998887776000'],
                        ['kodeEntitas' => '5', 'namaEntitas' => 'SHENZHEN MACHINE CO LTD', 'kodeNegara' => 'CN'],
                    ],
                    'pengangkut' => [
                        ['namaPengangkut' => 'MV EVER FORTUNE', 'nomorPengangkut' => 'V.108E'],
                    ],
                    'barang' => [
                        [
                            'seriBarang' => 1,
                            'uraian' => 'INDUSTRIAL CNC LATHE MACHINE',
                            'posTarif' => '8458.11.00',
                            'kodeNegaraAsal' => 'CN',
                            'jumlahKemasan' => 45,
                            'kodeJenisKemasan' => 'PK',
                            'netto' => 1320,
                            'bruto' => 1450.5,
                            'cif' => 25000,
                            'barangTarif' => [
                                ['kodeJenisPungutan' => 'BM', 'tarif' => 5],
                                ['kodeJenisPungutan' => 'PPN', 'tarif' => 11],
                                ['kodeJenisPungutan' => 'PPH', 'tarif' => 2.5],
                            ],
                        ],
                    ],
                    'dataRespon' => [
                        [
                            'kodeRespon' => '2020',
                            'nomorRespon' => '820261214000999',
                            'waktuRespon' => '2026-12-14T08:00:00Z',
                            'keterangan' => 'BILLING KODE PEMBAYARAN',
                            'nilaiTagihan' => 65000000,
                        ],
                        [
                            'kodeRespon' => 'SPPB',
                            'nomorRespon' => 'SPPB-040300-2026-9001',
                            'waktuRespon' => '2026-12-14T10:30:00Z',
                            'keterangan' => 'SPPB DITERBITKAN JALUR HIJAU',
                        ],
                    ],
                ],
            ], 200),
        ]);

        $res = $this->actingAs($this->docUser)->post(route('bc20.pull-by-aju'), [
            'nomor_aju' => $aju,
            'after_action' => 'show',
        ]);

        $doc = CeisaDocument::where('nomor_aju', $aju)->first();
        $this->assertNotNull($doc);
        $res->assertRedirect(route('bc20.show', $doc->id));
        $res->assertSessionHas('success');

        $this->assertSame('20', $doc->jenis_dokumen);
        $this->assertSame('SPPB', $doc->status);
        $this->assertSame('HIJAU', $doc->jalur);
        $this->assertSame('654321', $doc->nomor_daftar);
        $this->assertSame('SPPB-040300-2026-9001', $doc->nomor_sppb_npe);
        $this->assertSame('PT IMPORTIR NUSANTARA JAYA', $doc->nama_perusahaan_lokal);
        $this->assertSame('SHENZHEN MACHINE CO LTD', $doc->nama_mitra_luar_negeri);
        $this->assertTrue($doc->isFromCeisaPull());
        $this->assertTrue($doc->canEditData());

        $shipment = Shipment::where('ceisa_document_id', $doc->id)->first();
        $this->assertNotNull($shipment);
        $this->assertSame('IMPORT_BC20', $shipment->jenis_layanan);
        $this->assertSame('BL-CEISA-PULL-20', $shipment->nomor_bl_awb);
        $this->assertSame('MV EVER FORTUNE', $shipment->nama_kapal);
        $this->assertSame('TRAFFIC_SPPB', $shipment->status_tahap);
        $this->assertTrue((bool) $shipment->sppb_received);

        $client = Client::where('npwp', '019998887776000')->first();
        $this->assertNotNull($client);
        $this->assertSame($client->id, $shipment->client_id);

        $item = ShipmentItem::where('shipment_id', $shipment->id)->first();
        $this->assertNotNull($item);
        $this->assertSame('84581100', $item->kode_hs);
        $this->assertSame('INDUSTRIAL CNC LATHE MACHINE', $item->uraian_barang);

        $this->assertNotNull(AuditLog::where('object_type', 'CeisaDocument')->where('object_id', $doc->id)->where('action', 'CEISA_PULL_CREATE')->first());

        // Re-pulling the same Nomor Aju updates existing record without duplicating
        $res2 = $this->actingAs($this->docUser)->post(route('bc20.pull-by-aju'), [
            'nomor_aju' => $aju,
            'after_action' => 'edit',
        ]);
        $res2->assertRedirect(route('bc20.edit', $doc->id));
        $this->assertSame(1, CeisaDocument::where('nomor_aju', $aju)->count());
        $this->assertSame(1, Shipment::where('ceisa_document_id', $doc->id)->count());
    }

    public function test_bc30_pull_by_nomor_aju_creates_peb_document_with_selected_client(): void
    {
        $aju = '00003004030020261214000888';
        $client = Client::create([
            'code' => 'CL-EXP-PULL',
            'name' => 'PT EKSPORTIR KOPI GAYO',
            'npwp' => '028889991112000',
            'is_active' => true,
        ]);

        config([
            'ceisa.api.mock_mode' => false,
            'ceisa.api.base_url' => 'https://apis-gw.beacukai.go.id/v2/openapi',
            'ceisa.api.auth_url' => 'https://apis-gw.beacukai.go.id/v1/openapi-auth/user/login',
            'ceisa.api.username' => 'tester_ceisa',
            'ceisa.api.password' => 'secret_pass',
            'ceisa.api.api_key' => 'test-key',
        ]);
        Cache::forget('ceisa_access_token_' . md5('tester_ceisa'));

        Http::fake([
            'https://apis-gw.beacukai.go.id/v1/openapi-auth/user/login' => Http::response([
                'status' => 'success',
                'item' => ['access_token' => 'jwt-bc30-pull-create'],
            ], 200),
            "https://apis-gw.beacukai.go.id/v2/openapi/status/{$aju}" => Http::response([
                'status' => 'true',
                'data' => [
                    'nomorAju' => $aju,
                    'jenisDokumen' => '30',
                    'kodeKantor' => '040300',
                    'nomorDaftar' => '778899',
                    'tanggalDaftar' => '2026-12-14',
                    'kodeValuta' => 'USD',
                    'ndbm' => 16200,
                    'fob' => 42000,
                    'bruto' => 3200,
                    'netto' => 3000,
                    'pelabuhanMuat' => 'IDTPP',
                    'pelabuhanBongkar' => 'SGSIN',
                    'entitas' => [
                        ['kodeEntitas' => '2', 'namaEntitas' => 'PT EKSPORTIR KOPI GAYO', 'nomorIdentitas' => '028889991112000'],
                        ['kodeEntitas' => '6', 'namaEntitas' => 'SINGAPORE ROASTERS PTE LTD', 'kodeNegara' => 'SG'],
                    ],
                    'barang' => [
                        [
                            'seriBarang' => 1,
                            'uraian' => 'ARABICA GREEN COFFEE BEANS',
                            'posTarif' => '0901.11.10',
                            'kodeNegaraAsal' => 'ID',
                            'jumlahKemasan' => 50,
                            'kodeJenisKemasan' => 'BG',
                            'netto' => 3000,
                            'bruto' => 3200,
                            'fob' => 42000,
                        ],
                    ],
                    'dataRespon' => [
                        [
                            'kodeRespon' => 'NPE',
                            'nomorRespon' => 'NPE-040300-2026-3001',
                            'waktuRespon' => '2026-12-14T11:00:00Z',
                            'keterangan' => 'NPE EKSPOR DITERBITKAN',
                        ],
                    ],
                ],
            ], 200),
        ]);

        $res = $this->actingAs($this->docUser)->post(route('bc30.pull-by-aju'), [
            'nomor_aju' => $aju,
            'client_id' => $client->id,
            'after_action' => 'show',
        ]);

        $doc = CeisaDocument::where('nomor_aju', $aju)->first();
        $this->assertNotNull($doc);
        $res->assertRedirect(route('bc30.show', $doc->id));
        $res->assertSessionHas('success');

        $this->assertSame('30', $doc->jenis_dokumen);
        $this->assertSame('NPE', $doc->status);
        $this->assertSame('NPE-040300-2026-3001', $doc->nomor_sppb_npe);
        $this->assertSame('SINGAPORE ROASTERS PTE LTD', $doc->nama_mitra_luar_negeri);

        $shipment = Shipment::where('ceisa_document_id', $doc->id)->first();
        $this->assertNotNull($shipment);
        $this->assertSame($client->id, $shipment->client_id);
        $this->assertSame('EKSPORT_BC30', $shipment->jenis_layanan);
        $this->assertSame('NPE_ISSUED', $shipment->status_tahap);
        $this->assertSame('09011110', ShipmentItem::where('shipment_id', $shipment->id)->value('kode_hs'));
    }

    public function test_pull_by_nomor_aju_rejects_mismatched_doc_type_and_unauthorized_users(): void
    {
        $initialCount = CeisaDocument::count();

        // BC 3.0 Aju rejected at BC 2.0 endpoint
        $this->actingAs($this->docUser)
            ->post(route('bc20.pull-by-aju'), ['nomor_aju' => '00003004030020261214000111'])
            ->assertRedirect()
            ->assertSessionHas('error');

        // BC 2.0 Aju rejected at BC 3.0 endpoint
        $this->actingAs($this->docUser)
            ->post(route('bc30.pull-by-aju'), ['nomor_aju' => '00002004030020261214000111'])
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertSame($initialCount, CeisaDocument::count());

        // Unauthorized finance user receives 403
        $this->actingAs($this->financeUser)
            ->post(route('bc20.pull-by-aju'), ['nomor_aju' => '00002004030020261214000111'])
            ->assertStatus(403);

        $this->actingAs($this->financeUser)
            ->post(route('bc30.pull-by-aju'), ['nomor_aju' => '00003004030020261214000111'])
            ->assertStatus(403);
    }

    public function test_bc20_pull_by_nomor_aju_handles_minimal_status_only_ceisa_response_without_null_constraint_errors(): void
    {
        $aju = '000020AGO29220261211001652';

        config([
            'ceisa.api.mock_mode' => false,
            'ceisa.api.base_url' => 'https://apis-gw.beacukai.go.id/v2/openapi',
            'ceisa.api.auth_url' => 'https://apis-gw.beacukai.go.id/v1/openapi-auth/user/login',
            'ceisa.api.username' => 'tester_ceisa',
            'ceisa.api.password' => 'secret_pass',
            'ceisa.api.api_key' => 'test-key',
        ]);
        Cache::forget('ceisa_access_token_' . md5('tester_ceisa'));

        Http::fake([
            'https://apis-gw.beacukai.go.id/v1/openapi-auth/user/login' => Http::response([
                'status' => 'success',
                'item' => ['access_token' => 'jwt-bc20-minimal-status'],
            ], 200),
            "https://apis-gw.beacukai.go.id/v2/openapi/status/{$aju}" => Http::response([
                'dataStatus' => [
                    [
                        'nomorAju' => $aju,
                        'nomorDaftar' => null,
                        'tanggalDaftar' => null,
                        'kodeProses' => '001',
                        'waktuStatus' => '2026-12-14 10:35:36',
                        'keterangan' => 'Perekaman Dokumen',
                        'kodeDokumen' => '20',
                    ],
                ],
                'dataRespon' => [],
                'status' => 'Success',
                'message' => 'Data Ditemukan',
            ], 200),
        ]);

        $res = $this->actingAs($this->docUser)->post(route('bc20.pull-by-aju'), [
            'nomor_aju' => $aju,
            'after_action' => 'show',
        ]);

        $doc = CeisaDocument::where('nomor_aju', $aju)->first();
        $this->assertNotNull($doc);
        $res->assertRedirect(route('bc20.show', $doc->id));
        $res->assertSessionHas('success');

        $this->assertSame('20', $doc->jenis_dokumen);
        $this->assertSame('DRAFT', $doc->status);
        $this->assertSame('UNPAID', $doc->status_billing);
        $this->assertSame(0.0, (float) $doc->total_nilai);
        $this->assertSame(0.0, (float) $doc->total_nilai_idr);
        $this->assertSame(0.0, (float) $doc->total_bruto);
        $this->assertSame(0.0, (float) $doc->total_netto);
        $this->assertSame(0, (int) $doc->total_kemasan);
        $this->assertSame(0, (int) $doc->total_kontainer);
        $this->assertSame(0, (int) $doc->total_barang);

        $shipment = Shipment::where('ceisa_document_id', $doc->id)->first();
        $this->assertNotNull($shipment);
        $this->assertSame('IMPORT_BC20', $shipment->jenis_layanan);
    }

    public function test_bc20_billing_waiting_payment_210_and_2020_parses_as_billing_unpaid_extracts_pesan_and_renders_respon_panel(): void
    {
        $aju = '000020AGO29220261208001645';

        config([
            'ceisa.api.mock_mode' => false,
            'ceisa.api.base_url' => 'https://apis-gw.beacukai.go.id/v2/openapi',
            'ceisa.api.auth_url' => 'https://apis-gw.beacukai.go.id/v1/openapi-auth/user/login',
            'ceisa.api.username' => 'tester_ceisa',
            'ceisa.api.password' => 'secret_pass',
            'ceisa.api.api_key' => 'test-key',
        ]);
        Cache::forget('ceisa_access_token_' . md5('tester_ceisa'));

        $fakePdf = "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF";

        Http::fake([
            'https://apis-gw.beacukai.go.id/v1/openapi-auth/user/login' => Http::response([
                'status' => 'success',
                'item' => ['access_token' => 'jwt-bc20-billing-waiting'],
            ], 200),
            "https://apis-gw.beacukai.go.id/v2/openapi/status/{$aju}" => Http::response([
                'dataStatus' => [
                    [
                        'nomorAju' => $aju,
                        'nomorDaftar' => '554433',
                        'tanggalDaftar' => '2026-12-08',
                        'kodeProses' => '210',
                        'waktuStatus' => '2026-12-14 11:30:00',
                        'keterangan' => 'Payment Verification',
                        'kodeDokumen' => '20',
                    ],
                ],
                'dataRespon' => [
                    [
                        'kodeRespon' => '2020',
                        'nomorRespon' => null,
                        'waktuRespon' => '2026-12-14 11:30:05',
                        'keterangan' => 'BILLING',
                        'pesan' => [
                            'Kode Billing : 820261208991122',
                            'Total Tagihan : Rp 18.500.000',
                        ],
                        'pdf' => 'respon/2020/bill.pdf',
                    ],
                ],
                'status' => 'Success',
                'message' => 'Data Ditemukan',
            ], 200),
            'https://apis-gw.beacukai.go.id/v2/openapi/download-respon*' => Http::response($fakePdf, 200, [
                'Content-Type' => 'application/pdf',
            ]),
        ]);

        $res = $this->actingAs($this->docUser)->post(route('bc20.pull-by-aju'), [
            'nomor_aju' => $aju,
            'after_action' => 'show',
        ]);

        $doc = CeisaDocument::where('nomor_aju', $aju)->first();
        $this->assertNotNull($doc);
        $res->assertRedirect(route('bc20.show', $doc->id));

        $this->assertSame('BILLING', $doc->status);
        $this->assertSame('UNPAID', $doc->status_billing);
        $this->assertSame('820261208991122', $doc->kode_billing);
        $this->assertSame(18500000.0, (float) $doc->total_billing);

        $shipment = Shipment::where('ceisa_document_id', $doc->id)->first();
        $this->assertNotNull($shipment);
        $this->assertSame('BILLING_ISSUED', $shipment->status_tahap);

        // Compliance validator must accept 26-char alphanumeric Nomor Aju + mirrored header kantor/valuta/kurs
        $compliance = \App\Services\Ceisa\DocumentBC20Service::validateCompliance($doc->raw_payload ?? []);
        $failedCodes = array_column($compliance['blockers'] ?? [], 'code');
        $this->assertNotContains('AJU_LENGTH', $failedCodes);
        $this->assertNotContains('KANTOR_CODE', $failedCodes);
        $this->assertNotContains('VALUTA_CODE', $failedCodes);

        // Detail page renders Billing Card, Status & Respon panel, and Respon PDF download route
        $this->actingAs($this->docUser)
            ->get(route('bc20.show', $doc->id))
            ->assertStatus(200)
            ->assertSee('820261208991122')
            ->assertSee('Riwayat Status')
            ->assertSee('Payment Verification')
            ->assertSee(route('bc20.ceisa-respon-pdf', $doc->id), false);

        // Safe PDF Respon download works
        $pdfResp = $this->actingAs($this->docUser)
            ->get(route('bc20.ceisa-respon-pdf', ['bc20' => $doc->id, 'index' => 0]));
        $pdfResp->assertStatus(200);
        $this->assertStringContainsString('application/pdf', (string) $pdfResp->headers->get('Content-Type'));
        $this->assertSame('nosniff', $pdfResp->headers->get('X-Content-Type-Options'));
        $this->assertSame($fakePdf, $pdfResp->getContent());
    }

    public function test_bc20_billing_enrichment_falls_back_to_respon_billing_endpoint_when_pesan_empty(): void
    {
        $aju = '000020AGO29220261208001999';

        config([
            'ceisa.api.mock_mode' => false,
            'ceisa.api.base_url' => 'https://apis-gw.beacukai.go.id/v2/openapi',
            'ceisa.api.auth_url' => 'https://apis-gw.beacukai.go.id/v1/openapi-auth/user/login',
            'ceisa.api.username' => 'tester_ceisa',
            'ceisa.api.password' => 'secret_pass',
            'ceisa.api.api_key' => 'test-key',
        ]);
        Cache::forget('ceisa_access_token_' . md5('tester_ceisa'));

        Http::fake([
            'https://apis-gw.beacukai.go.id/v1/openapi-auth/user/login' => Http::response([
                'status' => 'success',
                'item' => ['access_token' => 'jwt-bc20-billing-fallback'],
            ], 200),
            "https://apis-gw.beacukai.go.id/v2/openapi/status/{$aju}" => Http::response([
                'dataStatus' => [
                    ['nomorAju' => $aju, 'kodeProses' => '210', 'waktuStatus' => '2026-12-14 11:32:00', 'keterangan' => 'Payment Verification', 'kodeDokumen' => '20'],
                ],
                'dataRespon' => [
                    ['kodeRespon' => '2020', 'nomorRespon' => null, 'waktuRespon' => '2026-12-14 11:32:05', 'keterangan' => 'BILLING'],
                ],
                'status' => 'Success',
            ], 200),
            "https://apis-gw.beacukai.go.id/v2/openapi/respon/billing/{$aju}" => Http::response([
                'status' => 'Success',
                'data' => [
                    'kodeBilling' => '820261208777888',
                    'totalNominal' => 12345000,
                    'tglKadaluarsa' => '2026-12-17 23:59:59',
                ],
            ], 200),
        ]);

        $this->actingAs($this->docUser)->post(route('bc20.pull-by-aju'), [
            'nomor_aju' => $aju,
        ])->assertRedirect();

        $doc = CeisaDocument::where('nomor_aju', $aju)->firstOrFail();
        $this->assertSame('BILLING', $doc->status);
        $this->assertSame('UNPAID', $doc->status_billing);
        $this->assertSame('820261208777888', $doc->kode_billing);
        $this->assertSame(12345000.0, (float) $doc->total_billing);
    }
}

<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\CeisaDocument;
use App\Models\Client;
use App\Models\Role;
use App\Models\Shipment;
use App\Models\User;
use App\Services\Ceisa\CeisaDocumentSyncService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class CeisaBillingVisibilityAndSyncTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->admin = User::where('email', 'admin@agungtrans.co.id')->firstOrFail();
    }

    private function enableFakeLiveCeisa(): void
    {
        config([
            'ceisa.api.mock_mode' => false,
            'ceisa.api.base_url' => 'https://apis-gw.beacukai.go.id/v2/openapi',
            'ceisa.api.auth_url' => 'https://apis-gw.beacukai.go.id/v1/openapi-auth/user/login',
            'ceisa.api.username' => 'tester_ceisa',
            'ceisa.api.password' => 'secret_pass',
            'ceisa.api.api_key' => 'test-key',
        ]);
        Cache::forget('ceisa_access_token_' . md5('tester_ceisa'));
    }

    public function test_1_kode_proses_220_without_payment_confirmation_does_not_falsely_mark_paid_and_enriches_billing_when_respon_empty(): void
    {
        $this->enableFakeLiveCeisa();
        $aju = '000020AGO29220261208001645';

        Http::fake([
            'https://apis-gw.beacukai.go.id/v1/openapi-auth/user/login' => Http::response([
                'status' => 'success',
                'item' => ['access_token' => 'jwt-220-billing'],
            ], 200),
            "https://apis-gw.beacukai.go.id/v2/openapi/status/{$aju}" => Http::response([
                'status' => 'Success',
                'dataStatus' => [
                    [
                        'nomorAju' => $aju,
                        'nomorDaftar' => '554499',
                        'tanggalDaftar' => '2026-12-08',
                        'kodeProses' => '220',
                        'waktuStatus' => '2026-12-14 11:34:00',
                        'keterangan' => 'Penetapan Tarif & Kode Billing',
                        'kodeDokumen' => '20',
                    ],
                ],
                'dataRespon' => [],
            ], 200),
            "https://apis-gw.beacukai.go.id/v2/openapi/respon/billing/{$aju}" => Http::response([
                'status' => 'Success',
                'data' => [
                    'dataBilling' => [
                        'idBilling' => '820261208556677',
                        'totalTagihan' => 49084492,
                        'tglAkhirBilling' => '2026-12-17 23:59:59',
                    ],
                ],
            ], 200),
        ]);

        $this->actingAs($this->admin)
            ->post(route('bc20.pull-by-aju'), [
                'nomor_aju' => $aju,
                'after_action' => 'index',
            ])
            ->assertRedirect(route('bc20.index'));

        $doc = CeisaDocument::where('nomor_aju', $aju)->firstOrFail();
        $this->assertSame('BILLING', $doc->status);
        $this->assertSame('UNPAID', $doc->status_billing);
        $this->assertSame('820261208556677', $doc->kode_billing);
        $this->assertEqualsWithDelta(49084492.0, (float) $doc->total_billing, 0.01);

        $this->actingAs($this->admin)
            ->get(route('bc20.index'))
            ->assertOk()
            ->assertSee('820261208556677')
            ->assertSee('49.084.492');
    }

    public function test_2_fetch_response_button_enriches_billing_via_document_service_and_spaced_pesan(): void
    {
        $this->enableFakeLiveCeisa();
        $aju = '000020AGO29220261215000008';

        $doc = CeisaDocument::create([
            'nomor_aju' => $aju,
            'jenis_dokumen' => '20',
            'kode_kantor' => '040300',
            'nama_kantor' => 'KPU Bea dan Cukai Tipe A Tanjung Priok',
            'status' => 'SUBMITTED',
            'status_billing' => 'UNPAID',
        ]);

        Http::fake([
            'https://apis-gw.beacukai.go.id/v1/openapi-auth/user/login' => Http::response([
                'status' => 'success',
                'item' => ['access_token' => 'jwt-fetch-resp'],
            ], 200),
            "https://apis-gw.beacukai.go.id/v2/openapi/status/{$aju}" => Http::response([
                'status' => 'Success',
                'dataStatus' => [
                    ['nomorAju' => $aju, 'kodeProses' => '205', 'keterangan' => 'Respon Tagihan', 'nomorDaftar' => '600123'],
                ],
                'dataRespon' => [
                    [
                        'kodeRespon' => '200',
                        'keterangan' => 'Kode Billing SSPCP',
                        'pesan' => 'ID Billing (MPN G3) : 8202 6121 5889 900 | Total Setoran : Rp 12.750.000',
                    ],
                ],
            ], 200),
        ]);

        $this->actingAs($this->admin)
            ->post(route('bc20.fetch-response', $doc->id))
            ->assertRedirect();

        $doc->refresh();
        $this->assertSame('BILLING', $doc->status);
        $this->assertSame('820261215889900', $doc->kode_billing);
        $this->assertEqualsWithDelta(12750000.0, (float) $doc->total_billing, 0.01);
    }

    public function test_3_excel_upload_parses_respon_sheet_and_pungutan_fallback_total_billing(): void
    {
        $this->enableFakeLiveCeisa();
        $aju = '000020AGO29220261215000777';

        // Simulasikan API /status masih kosong/404 sehingga bergantung penuh pada Excel RESPON + PUNGUTAN
        Http::fake([
            'https://apis-gw.beacukai.go.id/v1/openapi-auth/user/login' => Http::response([
                'status' => 'success',
                'item' => ['access_token' => 'jwt-excel-only'],
            ], 200),
            '*' => Http::response(['status' => 'Failed', 'message' => 'Data belum tersedia di API'], 404),
        ]);

        $spreadsheet = new Spreadsheet();
        $spreadsheet->getActiveSheet()->setTitle('HEADER');
        $spreadsheet->getActiveSheet()->fromArray([
            ['NOMOR AJU', 'KODE DOKUMEN', 'KODE KANTOR', 'KODE VALUTA', 'NDPBM', 'CIF', 'NOMOR DAFTAR', 'TANGGAL DAFTAR'],
            [$aju, '20', '040300', 'USD', '18407', '23342', '101234', '2026-12-15'],
        ]);

        $pungutan = $spreadsheet->createSheet();
        $pungutan->setTitle('PUNGUTAN');
        $pungutan->fromArray([
            ['NOMOR AJU', 'KODE FASILITAS TARIF', 'KODE JENIS PUNGUTAN', 'NILAI PUNGUTAN', 'NPWP BILLING'],
            [$aju, '1', 'PPN', '49084492', ''],
            [$aju, '1', 'BM', '1250000', ''],
        ]);

        $respon = $spreadsheet->createSheet();
        $respon->setTitle('RESPON');
        $respon->fromArray([
            ['NOMOR AJU', 'KODE RESPON', 'NOMOR RESPON', 'TANGGAL RESPON'],
            [$aju, '2020', '820261215443322', '2026-12-15'],
        ]);

        $tmpPath = sys_get_temp_dir() . '/ceisa_respon_pungutan_' . Str::random(6) . '.xlsx';
        (new Xlsx($spreadsheet))->save($tmpPath);
        $uploaded = new UploadedFile(
            $tmpPath,
            "{$aju}.xlsx",
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            null,
            true
        );

        $this->actingAs($this->admin)
            ->post(route('bc20.pull-by-aju'), [
                'ceisa_file' => $uploaded,
                'after_action' => 'show',
            ])
            ->assertRedirect();

        @unlink($tmpPath);

        $doc = CeisaDocument::where('nomor_aju', $aju)->firstOrFail();
        $this->assertSame('820261215443322', $doc->kode_billing);
        $this->assertEqualsWithDelta(50334492.0, (float) $doc->total_billing, 0.01);

        $this->actingAs($this->admin)
            ->get(route('bc20.index'))
            ->assertOk()
            ->assertSee('820261215443322')
            ->assertSee('50.334.492');
    }

    public function test_4_manual_update_billing_fallback_updates_doc_shipment_stage_and_audit_and_blocks_unauthorized(): void
    {
        $doc = CeisaDocument::create([
            'nomor_aju' => '000020AGO29220261215000999',
            'jenis_dokumen' => '20',
            'kode_kantor' => '040300',
            'nama_kantor' => 'KPU Bea dan Cukai Tipe A Tanjung Priok',
            'status' => 'PAID',
            'status_billing' => 'UNPAID',
        ]);

        $client = \App\Models\Client::firstOrFail();
        $shipment = Shipment::create([
            'project_no' => Shipment::generateProjectNo(),
            'client_id' => $client->id,
            'ceisa_document_id' => $doc->id,
            'jenis_layanan' => 'IMPORT_BC20',
            'nomor_bl_awb' => 'BL-BILL-FALLBACK-1',
            'tgl_bl_awb' => now()->toDateString(),
            'pelabuhan_muat' => 'CNTAO',
            'pelabuhan_bongkar' => 'IDTPP',
            'eta_date' => now()->addDays(2),
            'status_tahap' => 'CEISA_SUBMITTED',
        ]);

        // Status PAID tanpa kode_billing tetap tampilkan kartu Billing & tombol input manual di /bc-20 & /bc-20/{id}
        $this->actingAs($this->admin)
            ->get(route('bc20.show', $doc->id))
            ->assertOk()
            ->assertSee('Menunggu Kode Billing dari Respon CEISA')
            ->assertSee(route('bc20.update-billing', $doc->id), false);

        $this->actingAs($this->admin)
            ->get(route('bc20.index'))
            ->assertOk()
            ->assertSeeInOrder(['Perusahaan / Importir', 'Kantor Pabean', 'Status CEISA', 'Supplier / Pengirim'])
            ->assertSee($client->name)
            ->assertSee('Menunggu Billing')
            ->assertSee('Tarik / Input Billing');

        // Unauthorized user ditolak (403)
        $noPermRole = Role::create([
            'name' => 'No Billing Role',
            'code' => 'NO_BILL_' . strtoupper(Str::random(4)),
        ]);
        $unauth = User::factory()->create();
        $unauth->roles()->attach($noPermRole->id);

        $this->actingAs($unauth)
            ->postJson(route('bc20.update-billing', $doc->id), [
                'kode_billing' => '820261215111222',
                'total_billing' => 49084492,
                'status_billing' => 'UNPAID',
            ])
            ->assertStatus(403);

        // Admin simpan kode billing manual
        $this->actingAs($this->admin)
            ->postJson(route('bc20.update-billing', $doc->id), [
                'kode_billing' => '820261215111222',
                'total_billing' => 49084492,
                'status_billing' => 'PAID',
            ])
            ->assertOk()
            ->assertJsonPath('kode_billing', '820261215111222')
            ->assertJsonPath('status_billing', 'PAID');

        $doc->refresh();
        $shipment->refresh();
        $this->assertSame('820261215111222', $doc->kode_billing);
        $this->assertEqualsWithDelta(49084492.0, (float) $doc->total_billing, 0.01);
        $this->assertSame('PAID', $doc->status_billing);
        $this->assertSame('BILLING_ISSUED', $shipment->status_tahap);
        $this->assertNotNull($shipment->billing_paid_at);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'UPDATE_CEISA_BILLING',
            'object_id' => $doc->id,
        ]);
    }

    public function test_2001_reject_response_is_not_misclassified_as_spjm_or_locked_and_clears_stale_merah_hold(): void
    {
        $rejectPayload = [
            'status' => 'Success',
            'message' => 'Data Ditemukan',
            'dataStatus' => [
                [
                    'nomorAju' => '04032001234520261214000005',
                    'kodeProses' => '001',
                    'waktuStatus' => '2026-12-15 12:58:10',
                    'keterangan' => 'Perekaman Dokumen',
                    'kodeDokumen' => '20',
                ],
                [
                    'nomorAju' => '04032001234520261214000005',
                    'kodeProses' => '120',
                    'waktuStatus' => '2026-12-15 12:58:15',
                    'keterangan' => 'Reject',
                    'kodeDokumen' => '20',
                ],
            ],
            'dataRespon' => [
                [
                    'nomorAju' => '04032001234520261214000005',
                    'kodeRespon' => '2001',
                    'nomorRespon' => '',
                    'tanggalRespon' => '2026-12-15 12:58:15',
                    'keterangan' => 'REJECT',
                    'pesan' => 'LNSW Reject: Jumlah digit NPWP tidak valid untuk [1 - IMPORTIR, 11 - PEMUSATAN, 4 - PPJK, 7 - PEMILIK].',
                    'pdf' => '/respon/reject_2001.pdf',
                ],
            ],
        ];

        $parsedReject = CeisaDocumentSyncService::parseCeisaStatusResponse($rejectPayload, '20');
        $this->assertSame('REJECT', $parsedReject['status']);
        $this->assertNull($parsedReject['jalur']);
        $this->assertSame('UNPAID', $parsedReject['status_billing']);
        $this->assertFalse($parsedReject['spjm_received']);
        $this->assertStringContainsString('REJECT CEISA', $parsedReject['status_description']);

        // Pastikan kodeRespon 2001 yang benar-benar SPJM (tanpa REJECT) tetap terdeteksi sebagai SPJM Merah
        $spjmPayload = [
            'status' => 'Success',
            'dataStatus' => [
                [
                    'nomorAju' => '04032001234520261214000099',
                    'kodeProses' => '400',
                    'waktuStatus' => '2026-12-15 13:00:00',
                    'keterangan' => 'Pemeriksaan Fisik',
                ],
            ],
            'dataRespon' => [
                [
                    'nomorAju' => '04032001234520261214000099',
                    'kodeRespon' => '2001',
                    'nomorRespon' => 'SPJM-999/2026',
                    'tanggalRespon' => '2026-12-15 13:00:05',
                    'keterangan' => 'SPJM',
                    'pesan' => 'Surat Pemberitahuan Jalur Merah',
                ],
            ],
        ];
        $parsedSpjm = CeisaDocumentSyncService::parseCeisaStatusResponse($spjmPayload, '20');
        $this->assertSame('SPJM', $parsedSpjm['status']);
        $this->assertSame('MERAH', $parsedSpjm['jalur']);
        $this->assertTrue($parsedSpjm['spjm_received']);

        // Simulasi dokumen yang sebelumnya sempat tersimpan salah sebagai SPJM + MERAH + TRAFFIC_HOLD
        $client = Client::firstOrFail();

        $doc = CeisaDocument::create([
            'nomor_aju' => '04032001234520261214000005',
            'jenis_dokumen' => '20',
            'kode_kantor' => '040300',
            'nama_kantor' => 'KPU Bea dan Cukai Tipe A Tanjung Priok',
            'status' => 'SPJM',
            'jalur' => 'MERAH',
            'status_billing' => 'PAID',
            'kode_valuta' => 'CNY',
            'total_nilai' => 16899.83,
            'total_nilai_idr' => 46698793,
            'total_billing' => 6384337,
            'last_response' => $rejectPayload,
            'created_by' => $this->admin->id,
        ]);

        $shipment = Shipment::create([
            'client_id' => $client->id,
            'ceisa_document_id' => $doc->id,
            'project_no' => 'SHP-202612-0007',
            'jenis_layanan' => 'IMPORT_BC20',
            'nomor_bl_awb' => 'BL-REJECT-2001',
            'tgl_bl_awb' => now()->toDateString(),
            'pelabuhan_muat' => 'CNTAO',
            'pelabuhan_bongkar' => 'IDTPP',
            'eta_date' => now()->addDays(2),
            'status_tahap' => 'TRAFFIC_HOLD',
            'customs_channel' => 'MERAH',
            'spjm_received' => true,
            'spjm_ticket' => 'OLD-SPJM',
        ]);

        $this->enableFakeLiveCeisa();

        Http::fake([
            'https://apis-gw.beacukai.go.id/v1/openapi-auth/user/login' => Http::response([
                'status' => 'success',
                'item' => ['access_token' => 'jwt-reject-2001'],
            ], 200),
            'https://apis-gw.beacukai.go.id/v2/openapi/status/04032001234520261214000005' => Http::response($rejectPayload, 200),
            'https://apis-gw.beacukai.go.id/v2/openapi/respon/billing/*' => Http::response(['status' => 'Not Found'], 404),
            'https://apis-gw.beacukai.go.id/v2/openapi/download-respon*' => Http::response(['message' => 'Bad Request'], 400),
        ]);

        // Re-fetch via service (applyParsedStatusResponse) + sync ke shipment
        app(\App\Services\Ceisa\CeisaDocumentService::class)->fetchResponse($doc);

        $doc->refresh();
        $shipment->refresh();

        $this->assertSame('REJECT', $doc->status);
        $this->assertNull($doc->jalur);
        $this->assertSame('UNPAID', $doc->status_billing);
        $this->assertFalse($doc->isBillingLocked());
        $this->assertTrue($doc->isEditable());
        $this->assertTrue($doc->canEditData());
        $this->assertTrue($doc->canSubmitCeisa());

        // Tarik Data CEISA (pullIntoDocument) + sinkronisasi shipment membersihkan status TRAFFIC_HOLD dan SPJM palsu
        app(CeisaDocumentSyncService::class)->pullIntoDocument($doc, '04032001234520261214000005', $this->admin->id);
        $doc->refresh();
        $shipment->refresh();

        $this->assertSame('CEISA_SUBMITTED', $shipment->status_tahap);
        $this->assertNull($shipment->customs_channel);
        $this->assertFalse((bool) $shipment->spjm_received);

        // Di index /bc-20, dokumen REJECT tidak boleh menampilkan "Menunggu Billing"
        $this->actingAs($this->admin)
            ->get(route('bc20.index'))
            ->assertOk()
            ->assertSee('Ditolak CEISA (Reject)')
            ->assertDontSee('Menunggu Billing');

        // Saat unduh PDF respon gagal HTTP 400 dari gateway CEISA, user mendapat pesan jelas beserta isi pesan CEISA
        $this->actingAs($this->admin)
            ->from(route('bc20.show', $doc->id))
            ->get(route('bc20.ceisa-respon-pdf', ['bc20' => $doc->id, 'index' => 0]))
            ->assertRedirect(route('bc20.show', $doc->id))
            ->assertSessionHas('error', function ($msg) {
                return str_contains((string) $msg, '2001 REJECT')
                    && str_contains((string) $msg, 'Jumlah digit NPWP tidak valid');
            });
    }
}

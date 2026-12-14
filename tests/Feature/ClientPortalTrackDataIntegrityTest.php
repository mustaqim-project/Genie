<?php

namespace Tests\Feature;

use App\Models\CeisaDocument;
use App\Models\CeisaReference;
use App\Models\Client;
use App\Models\ClientInvoice;
use App\Models\DoDocument;
use App\Models\InspectionPhoto;
use App\Models\Shipment;
use App\Models\ShipmentDocument;
use App\Models\ShipmentEvent;
use App\Models\ShipmentItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ClientPortalTrackDataIntegrityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_import_portal_track_displays_real_integrated_data_without_fabricated_fallbacks(): void
    {
        Storage::fake('private');

        $client = Client::firstOrFail();

        $ceisa = CeisaDocument::create([
            'nomor_aju' => '04030000012320261211000099',
            'jenis_dokumen' => '20',
            'nomor_daftar' => '987654',
            'tanggal_daftar' => now()->toDateString(),
            'kode_kantor' => '040300',
            'nama_kantor' => 'KPU BEA DAN CUKAI TIPE A TANJUNG PRIOK',
            'status' => 'SPPB',
            'jalur' => 'HIJAU',
            'kode_valuta' => 'USD',
            'ndbm_kurs' => 16200,
            'total_nilai' => 25000,
            'total_nilai_idr' => 405000000,
            'total_bruto' => 14500.5,
            'total_netto' => 13200.25,
            'total_kemasan' => 320,
            'total_kontainer' => 2,
            'kode_tps' => 'JICT',
            'kode_billing' => '820261211998877',
            'total_billing' => 64800000,
            'tgl_jatuh_tempo_billing' => now()->addDays(2),
            'status_billing' => 'PAID',
            'nomor_sppb_npe' => 'SPPB-2026-009911',
            'tanggal_sppb_npe' => now(),
            'raw_payload' => [
                'kodePelMuat' => 'CNSHA',
                'kodePelTujuan' => 'IDTPP',
                'kontainer' => [
                    ['nomorKontainer' => 'MSCU1234567'],
                    ['nomorKontainer' => 'MSCU7654321'],
                ],
                'pengangkut' => [
                    ['namaPengangkut' => 'MV EVER GIVEN', 'nomorPengangkut' => 'V.2026A'],
                ],
            ],
        ]);

        // Deliberately leave several shipment columns 0/null to verify real consolidation from CEISA & items
        $shipment = Shipment::create([
            'project_no' => 'SHP-PORTAL-IMP-001',
            'client_id' => $client->id,
            'jenis_layanan' => 'IMPORT_BC20',
            'nomor_bl_awb' => 'BL-PORTAL-REAL-001',
            'ceisa_document_id' => $ceisa->id,
            'status_tahap' => 'TRAFFIC_GATE_OUT',
            'customs_channel' => 'HIJAU',
            'total_kontainer' => 0,
            'total_netto' => 0,
            'total_bruto' => 0,
            'total_kemasan' => 0,
            'total_nilai_valuta' => 0,
            'total_nilai_idr' => 0,
            'free_time_days' => 0,
            'free_time_expired_at' => null,
            'nomor_do' => 'DO-REAL-8899',
            'status_do' => 'DO_RELEASED',
            'do_expired_at' => now()->addDays(4),
            'trucking_vendor_name' => 'PT Armada Prima',
            'truck_plate_number' => 'B 9123 UYK',
            'driver_name' => 'Budi Santoso',
            'driver_phone' => '081299988877',
            'surat_jalan_number' => 'SJ-2026-0088',
            'gate_out_at' => now()->subHours(2),
            'pod_signed_at' => now()->subHour(),
        ]);

        ShipmentItem::create([
            'shipment_id' => $shipment->id,
            'nomor_urut' => 1,
            'kode_hs' => '8471.30.20',
            'uraian_barang' => 'Industrial Controller Unit',
            'jumlah_kemasan' => 320,
            'jenis_kemasan' => 'CTN',
            'berat_bruto' => 14500.5,
            'berat_netto' => 13200.25,
            'nilai_fob' => 25000,
            'tarif_bm_persen' => 5,
            'tarif_ppn_persen' => 11,
            'tarif_pph_persen' => 2.5,
        ]);

        // Valid DO physical file
        $validDoPath = "shipments/{$shipment->id}/do/valid-do.pdf";
        Storage::disk('private')->put($validDoPath, '%PDF-1.4 valid do sample');
        $validDoDoc = DoDocument::create([
            'shipment_id' => $shipment->id,
            'title' => 'Valid DO Pelayaran',
            'doc_category' => DoDocument::CATEGORY_VALID_DO,
            'original_filename' => 'valid-do.pdf',
            'file_path' => $validDoPath,
            'mime_type' => 'application/pdf',
            'file_size_kb' => 12,
        ]);

        // POD image file
        $tinyPng = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');
        $podPath = "shipments/{$shipment->id}/pod/pod-signed.png";
        Storage::disk('private')->put($podPath, $tinyPng);
        ShipmentDocument::create([
            'shipment_id' => $shipment->id,
            'jenis_dokumen' => 'POD_SURAT_JALAN',
            'nama_file' => 'pod-signed.png',
            'file_path' => $podPath,
            'status' => 'VERIFIED',
            'is_current' => true,
            'catatan' => 'POD ditandatangani penerima gudang',
        ]);

        // Inspection photo
        $photoPath = "shipments/{$shipment->id}/photos/behandle-1.png";
        Storage::disk('private')->put($photoPath, $tinyPng);
        $photo = InspectionPhoto::create([
            'shipment_id' => $shipment->id,
            'flow_type' => 'IMPORT',
            'stage' => 'BEFORE_UNLOAD',
            'file_path' => $photoPath,
            'file_name' => 'behandle-1.png',
            'mime_type' => 'image/png',
            'seal_number' => 'SEAL-991122',
            'caption' => 'Foto segel awal sebelum bongkar',
            'taken_at' => now()->subHours(3),
        ]);

        // Client invoices: 1 active PARTIALLY_PAID, 1 VOID (must NOT appear!)
        $activeInvoice = ClientInvoice::create([
            'invoice_no' => 'INV-REAL-ACTIVE-001',
            'invoice_type' => 'JASA',
            'shipment_id' => $shipment->id,
            'client_id' => $client->id,
            'tanggal' => now()->toDateString(),
            'jatuh_tempo' => now()->addDays(14)->toDateString(),
            'subtotal_idr' => 10000000,
            'ppn_jasa_idr' => 1100000,
            'total_tagihan_idr' => 11100000,
            'paid_amount_idr' => 5000000,
            'deposit_deducted_idr' => 0,
            'sisa_tagihan_idr' => 6100000,
            'status' => 'PARTIALLY_PAID',
        ]);

        $voidInvoice = ClientInvoice::create([
            'invoice_no' => 'INV-VOID-SHOULD-HIDE-999',
            'invoice_type' => 'JASA',
            'shipment_id' => $shipment->id,
            'client_id' => $client->id,
            'tanggal' => now()->toDateString(),
            'jatuh_tempo' => now()->addDays(14)->toDateString(),
            'subtotal_idr' => 99000000,
            'ppn_jasa_idr' => 0,
            'total_tagihan_idr' => 99000000,
            'paid_amount_idr' => 0,
            'deposit_deducted_idr' => 0,
            'sisa_tagihan_idr' => 99000000,
            'status' => 'VOID',
        ]);

        // Timeline events: 1 client-visible + 1 internal-only (must be filtered out)
        ShipmentEvent::create([
            'shipment_id' => $shipment->id,
            'process_code' => 'TRAFFIC_GATE_OUT',
            'from_status' => 'SPPB_RELEASED',
            'to_status' => 'TRAFFIC_GATE_OUT',
            'note' => 'Kargo berhasil Gate Out dari JICT menuju gudang klien.',
            'created_at' => now()->subHours(2),
        ]);
        ShipmentEvent::create([
            'shipment_id' => $shipment->id,
            'process_code' => 'VENDOR_BILL_CREATED',
            'from_status' => 'TRAFFIC_GATE_OUT',
            'to_status' => 'TRAFFIC_GATE_OUT',
            'note' => 'RAHASIA MARGIN INTERNAL VENDOR BILL',
            'created_at' => now()->subHour(),
        ]);

        $token = $shipment->generatePortalToken(7);

        $response = $this->get(route('portal.track', $token));
        $response->assertStatus(200);

        // Consolidated real CEISA + Shipment data present
        $response->assertSee('SHP-PORTAL-IMP-001');
        $response->assertSee('04030000012320261211000099');
        $response->assertSee('987654');
        $response->assertSee('SPPB-2026-009911');
        $response->assertSee('2 x Kontainer');
        $response->assertSee('MSCU1234567, MSCU7654321');
        $response->assertSee('13.200,25 kg');
        $response->assertSee('USD 25.000,00');
        $response->assertSee('Rp 405.000.000');
        $response->assertSee('820261211998877');
        $response->assertSee('Rp 64.800.000');
        $response->assertSee('DO-REAL-8899');
        $response->assertSee('B 9123 UYK');
        $response->assertSee('081299988877');
        $response->assertSee('SJ-2026-0088');
        $response->assertSee('Kargo Keluar TPS (Gate Out)');
        $response->assertSee('Kargo berhasil Gate Out dari JICT menuju gudang klien.');
        $response->assertSee('Lihat Hasil Foto (2)');

        // Active invoice shown with remaining balance; VOID invoice & internal vendor bill hidden
        $response->assertSee('INV-REAL-ACTIVE-001');
        $response->assertSee('Sisa Rp 6.100.000');
        $response->assertDontSee('INV-VOID-SHOULD-HIDE-999');
        $response->assertDontSee('RAHASIA MARGIN INTERNAL VENDOR BILL');

        // Zero fabricated fallbacks!
        $response->assertSee('Belum Diatur');
        $response->assertDontSee('7 Hari Bebas');
        $response->assertDontSee('6281234567890');
        $response->assertDontSee('MENUNGGU_KODE_BILLING');

        // Verify ALL token-scoped unauthenticated PDF & file endpoints work (no redirect to /login!)
        $this->get(route('portal.pdf', ['token' => $token, 'type' => 'pib']))->assertStatus(200);
        $this->get(route('portal.pdf', ['token' => $token, 'type' => 'peb']))->assertStatus(404);
        $this->get(route('portal.pdf', ['token' => $token, 'type' => 'billing']))
            ->assertStatus(200)
            ->assertSee('820261211998877')
            ->assertSee('Rp 64.800.000')
            ->assertDontSee('PT MITRA MAKMUR SENTOSA');
        $this->get(route('portal.pdf', ['token' => $token, 'type' => 'do-request']))->assertStatus(200);
        $this->get(route('portal.pdf', ['token' => $token, 'type' => 'surat-jalan']))->assertStatus(200);
        $this->get(route('portal.invoice-pdf', ['token' => $token, 'invoiceId' => $activeInvoice->id]))->assertStatus(200);
        $this->get(route('portal.invoice-pdf', ['token' => $token, 'invoiceId' => $voidInvoice->id]))->assertStatus(404);
        $this->get(route('portal.do-doc', ['token' => $token, 'docId' => $validDoDoc->id]))->assertStatus(200);
        $this->get(route('portal.pod-file', ['token' => $token]))->assertStatus(200);
        $this->get(route('portal.photo', ['token' => $token, 'photoId' => $photo->id]))->assertStatus(200);

        // Expire token and ensure all token-scoped download endpoints return 410 Gone
        $shipment->update(['portal_expires_at' => now()->subMinute()]);
        $this->get(route('portal.pdf', ['token' => $token, 'type' => 'pib']))->assertStatus(410);
        $this->get(route('portal.invoice-pdf', ['token' => $token, 'invoiceId' => $activeInvoice->id]))->assertStatus(410);
        $this->get(route('portal.do-doc', ['token' => $token, 'docId' => $validDoDoc->id]))->assertStatus(410);
        $this->get(route('portal.pod-file', ['token' => $token]))->assertStatus(410);
        $this->get(route('portal.photo', ['token' => $token, 'photoId' => $photo->id]))->assertStatus(410);
    }

    public function test_export_bc30_portal_track_shows_export_phases_and_zero_import_tax_misinformation(): void
    {
        $client = Client::firstOrFail();

        $ceisa = CeisaDocument::create([
            'nomor_aju' => '04030000012320261211300077',
            'jenis_dokumen' => '30',
            'nomor_daftar' => '300456',
            'tanggal_daftar' => now()->toDateString(),
            'kode_kantor' => '040300',
            'nama_kantor' => 'KPU BEA DAN CUKAI TIPE A TANJUNG PRIOK',
            'status' => 'NPE',
            'kode_valuta' => 'USD',
            'ndbm_kurs' => 16000,
            'total_nilai' => 50000,
            'total_nilai_idr' => 800000000,
            'total_billing' => 0,
            'nomor_sppb_npe' => 'NPE-2026-778899',
            'tanggal_sppb_npe' => now(),
        ]);

        $shipment = Shipment::create([
            'project_no' => 'SHP-PORTAL-EXP-001',
            'client_id' => $client->id,
            'jenis_layanan' => 'EKSPORT_BC30',
            'nomor_bl_awb' => 'BL-EXPORT-7788',
            'pelabuhan_muat' => 'IDTPP',
            'pelabuhan_bongkar' => 'SGSIN',
            'etd_date' => now()->addDays(3),
            'ceisa_document_id' => $ceisa->id,
            'status_tahap' => 'NPE_ISSUED',
            'total_kontainer' => 1,
            'nomor_kontainer' => 'TEMU9988776',
        ]);

        ShipmentItem::create([
            'shipment_id' => $shipment->id,
            'nomor_urut' => 1,
            'kode_hs' => '0901.11.10',
            'uraian_barang' => 'Arabica Coffee Beans Grade 1',
            'jumlah_kemasan' => 200,
            'jenis_kemasan' => 'BAG',
            'berat_bruto' => 12200,
            'berat_netto' => 12000,
            'nilai_fob' => 50000,
        ]);

        $token = $shipment->generatePortalToken(7);

        $response = $this->get(route('portal.track', $token));
        $response->assertStatus(200);
        $response->assertSee('EKSPOR BC 3.0');
        $response->assertSee('Alur Ekspor BC 3.0');
        $response->assertSee('Pabean PEB (BC 3.0)');
        $response->assertSee('Gate In CY &amp; NPE', false);
        $response->assertSee('NPE-2026-778899');
        $response->assertSee('Nilai Ekspor (FOB)');
        $response->assertSee('USD 50.000,00');
        // Export must NEVER fabricate import Bea Masuk/PPN as Bea Keluar!
        $this->assertEquals(0, (float) $shipment->fresh()->estimated_taxes['total_billing']);
        $response->assertSee('Bea Keluar (BK): Rp 0');

        // PEB PDF works; PIB PDF returns 404 on Export shipment
        $this->get(route('portal.pdf', ['token' => $token, 'type' => 'peb']))->assertStatus(200);
        $this->get(route('portal.pdf', ['token' => $token, 'type' => 'pib']))->assertStatus(404);

        // Portal review comment on EKSPORT_BC30 saves document_kind = 'PEB' (not 'PIB')
        $this->post(route('portal.review.comment', $token), [
            'section_key' => 'header',
            'side' => 'right',
            'field_label' => 'Kantor pabean & nomor aju PEB',
            'comment' => 'Mohon cek ulang pelabuhan bongkar SGSIN.',
        ])->assertRedirect();

        $this->assertDatabaseHas('document_review_comments', [
            'shipment_id' => $shipment->id,
            'document_kind' => 'PEB',
            'author_type' => 'CUSTOMER',
        ]);
    }

    public function test_logged_in_non_admin_user_opening_valid_portal_link_is_not_blocked_by_global_scope(): void
    {
        $hrUser = User::where('email', 'hr@agungtrans.co.id')->firstOrFail();
        $shipment = Shipment::withoutGlobalScopes()->firstOrFail();
        $token = $shipment->generatePortalToken(7);

        $this->actingAs($hrUser)
            ->get(route('portal.track', $token))
            ->assertStatus(200)
            ->assertSee($shipment->project_no);
    }

    public function test_review_and_portal_preview_match_bc20_and_bc30_edit_fields_and_layout(): void
    {
        $admin = User::where('email', 'admin@agungtrans.co.id')->firstOrFail();
        $client = Client::firstOrFail();

        // 1. BC 2.0 (PIB) dengan data lengkap dari Wizard /bc-20/{id}/edit (termasuk Kolom 33 Form E, Fasilitas BM Dibebaskan, Kemasan, Kontainer, Pernyataan)
        $bc20 = CeisaDocument::create([
            'nomor_aju' => '04030000012320261211200555',
            'jenis_dokumen' => '20',
            'kode_kantor' => '040300',
            'nama_kantor' => 'KPU BEA DAN CUKAI TIPE A TANJUNG PRIOK',
            'status' => 'DRAFT',
            'kode_valuta' => 'USD',
            'ndbm_kurs' => 16000,
            'total_nilai' => 10000,
            'total_nilai_idr' => 160000000,
            'total_bruto' => 5200,
            'total_netto' => 4800,
            'total_kemasan' => 80,
            'total_kontainer' => 1,
            'kode_tps' => 'KOJA',
            'nomor_bc11' => '001234',
            'tanggal_bc11' => '2026-12-10',
            'pos_bc11' => '0042',
            'subpos_bc11' => '0000',
            'raw_payload' => [
                'kodeJenisProsedur' => '1',
                'kodeJenisImpor' => '2',
                'kodeCaraBayar' => '3',
                'kodeTutupPu' => '11',
                'kodeJenisNilai' => 'NTR',
                'kodeIncoterm' => 'CIF',
                'kodeAsuransi' => 'LN',
                'flagVd' => 'Y',
                'vd' => 250,
                'fob' => 9500,
                'freight' => 450,
                'asuransi' => 50,
                'cif' => 10000,
                'kodePelMuat' => 'CNSHA',
                'kodePelTransit' => 'SGSIN',
                'kodePelTujuan' => 'IDTPP',
                'detectedSchemaLabel' => 'PIB Impor Sementara (Jaminan)',
                'entitas' => [
                    ['kodeEntitas' => '1', 'nomorIdentitas' => '099887766554433', 'namaEntitas' => 'PT IMPORTIR SELARAS', 'alamatEntitas' => 'Jl. Industri Utama No. 88', 'nibEntitas' => '9120001122334'],
                    ['kodeEntitas' => '7', 'nomorIdentitas' => '099887766554433', 'namaEntitas' => 'PT PEMILIK SELARAS', 'alamatEntitas' => 'Jl. Industri Utama No. 88'],
                    ['kodeEntitas' => '9', 'namaEntitas' => 'SHANGHAI PRECISION CORP', 'kodeNegara' => 'CN', 'alamatEntitas' => 'Pudong District, Shanghai'],
                    ['kodeEntitas' => '10', 'namaEntitas' => 'SHANGHAI TRADING LTD', 'kodeNegara' => 'CN', 'alamatEntitas' => 'Nanjing Road, Shanghai'],
                    ['kodeEntitas' => '4', 'nomorIdentitas' => '0905566048034000', 'namaEntitas' => 'PT AGUNG TRANS SOLUSINDO', 'alamatEntitas' => 'Jakarta Utara'],
                ],
                'pengangkut' => [
                    ['kodeCaraAngkut' => '1', 'namaPengangkut' => 'MV SINOTRANS PRIDE', 'nomorPengangkut' => 'V.2699', 'kodeBendera' => 'PA'],
                ],
                'dokumen' => [
                    ['seriDokumen' => 1, 'kodeDokumen' => '380', 'nomorDokumen' => 'INV-SH-2026-99', 'tanggalDokumen' => '2026-12-01'],
                    ['seriDokumen' => 2, 'kodeDokumen' => '861', 'nomorDokumen' => 'E26CN998877', 'tanggalDokumen' => '2026-12-02'],
                ],
                'kemasan' => [
                    ['seriKemasan' => 1, 'jumlahKemasan' => 80, 'kodeJenisKemasan' => 'CT', 'merkKemasan' => 'SH-PRECISION'],
                ],
                'kontainer' => [
                    ['seriKontainer' => 1, 'nomorKontainer' => 'CSNU4455667', 'kodeUkuranKontainer' => '40', 'kodeTipeKontainer' => '1'],
                ],
                'barang' => [
                    [
                        'seriBarang' => 1,
                        'posTarif' => '8471.30.20',
                        'uraian' => 'CNC Precision Controller',
                        'merk' => 'FANUC',
                        'tipe' => 'PRO-X9',
                        'spesifikasiLain' => 'LOT-2026-A',
                        'keteranganFasilitas' => '- FORM E NO. E26CN998877 (ACFTA 0%)',
                        'kodeNegaraAsal' => 'CN',
                        'jumlahSatuan' => 80,
                        'kodeSatuanBarang' => 'PCE',
                        'netto' => 4800,
                        'fob' => 9500,
                        'cif' => 10000,
                        'barangTarif' => [
                            ['kodeJenisPungutan' => 'BM', 'tarif' => 10, 'kodeFasilitasTarif' => '6'], // Dibebaskan!
                            ['kodeJenisPungutan' => 'PPN', 'tarif' => 11, 'kodeFasilitasTarif' => '1'],
                            ['kodeJenisPungutan' => 'PPH', 'tarif' => 2.5, 'kodeFasilitasTarif' => '1'],
                        ],
                    ],
                ],
                'kotaTtd' => 'SURABAYA',
                'tanggalTtd' => '2026-12-11',
                'namaTtd' => 'ANDI WIJAYA',
                'jabatanTtd' => 'DIREKTUR OPERASIONAL',
            ],
        ]);

        $shp20 = Shipment::create([
            'project_no' => 'SHP-PARITY-BC20',
            'client_id' => $client->id,
            'jenis_layanan' => 'IMPORT_BC20',
            'nomor_bl_awb' => 'BL-PARITY-20',
            'ceisa_document_id' => $bc20->id,
            'status_tahap' => 'DRAFT_REVIEW',
        ]);
        $tok20 = $shp20->generatePortalToken(7);

        // Periksa kedua tampilan: /core/document/{id}/review DAN /portal/track/{token}
        foreach ([
            $this->actingAs($admin)->get(route('core.document.review', $shp20->id)),
            $this->get(route('portal.track', $tok20)),
        ] as $resp) {
            $resp->assertStatus(200)
                ->assertSee('PEMBERITAHUAN IMPOR BARANG (PIB)')
                ->assertSee('Skema PIB Aktif:')
                ->assertSee('PIB Impor Sementara (Jaminan)')
                ->assertSee('D. DATA PEMBERITAHUAN - ENTITAS KEPABEANAN')
                ->assertSee('SHANGHAI PRECISION CORP')
                ->assertSee('SHANGHAI TRADING LTD')
                ->assertSee('PT IMPORTIR SELARAS')
                ->assertSee('PT PEMILIK SELARAS')
                ->assertSee('PENGANGKUTAN, MANIFEST BC 1.1 &amp; PELABUHAN', false)
                ->assertSee('MV SINOTRANS PRIDE')
                ->assertSee('INV-SH-2026-99')
                ->assertSee('E26CN998877')
                ->assertSee('SH-PRECISION')
                ->assertSee('CSNU4455667')
                ->assertSee('CNC Precision Controller')
                ->assertSee('FANUC')
                ->assertSee('PRO-X9')
                ->assertSee('- FORM E NO. E26CN998877 (ACFTA 0%)')
                ->assertSee('Dibebaskan')
                ->assertSee('16.000.000') // BM 10% x 160jt di kolom Dibebaskan!
                ->assertSee('SURABAYA')
                ->assertSee('ANDI WIJAYA')
                ->assertSee('DIREKTUR OPERASIONAL');
        }

        // 2. BC 3.0 (PEB) dengan data lengkap dari Wizard /bc-30/{id}/edit (Flag Curah/Migas, PKB, Bank DHE, Maklon, Dana Sawit, Lartas)
        $bc30 = CeisaDocument::create([
            'nomor_aju' => '04030000012320261211300666',
            'jenis_dokumen' => '30',
            'kode_kantor' => '040300',
            'nama_kantor' => 'KPU BEA DAN CUKAI TIPE A TANJUNG PRIOK',
            'status' => 'DRAFT',
            'kode_valuta' => 'USD',
            'ndbm_kurs' => 16000,
            'total_nilai' => 30000,
            'total_nilai_idr' => 480000000,
            'total_bruto' => 20500,
            'total_netto' => 20000,
            'total_kemasan' => 400,
            'total_kontainer' => 1,
            'kode_tps' => 'TPS-EXP',
            'bank_kode' => 'BBCA',
            'bank_nama' => 'PT BANK CENTRAL ASIA TBK',
            'raw_payload' => [
                'kodeJenisEkspor' => '2',
                'kodeKategoriEkspor' => '2',
                'kodeCaraDagang' => '4',
                'kodeCaraBayar' => '2',
                'flagCurah' => '1',
                'flagMigas' => '2',
                'flagBarkir' => 'T',
                'detectedSchemaLabel' => 'PEB Fasilitas KITE / Curah',
                'kodePelMuat' => 'IDTPP',
                'kodePelEkspor' => 'IDTPP',
                'kodePelTujuan' => 'SGSIN',
                'kodeIncoterm' => 'FOB',
                'fob' => 30000,
                'nilaiMaklon' => 4500,
                'entitas' => [
                    ['kodeEntitas' => '2', 'nomorIdentitas' => '088776655443322', 'namaEntitas' => 'PT EKSPORTIR NUSANTARA', 'alamatEntitas' => 'Kawasan Berikat Cikarang', 'nibEntitas' => '9120009988776'],
                    ['kodeEntitas' => '6', 'namaEntitas' => 'SINGAPORE GLOBAL BUYER PTE LTD', 'kodeNegara' => 'SG', 'alamatEntitas' => 'Marina Bay, Singapore'],
                ],
                'pengangkut' => [
                    ['kodeCaraAngkut' => '1', 'namaPengangkut' => 'MV MERATUS EXPRESS', 'nomorPengangkut' => 'V.3088', 'kodeBendera' => 'ID'],
                ],
                'kesiapanBarang' => [
                    ['lokasiSiapPeriksa' => 'Gudang Cikarang Blok C2', 'tanggalPkb' => '2026-12-12', 'namaPic' => 'Rudi Hartono', 'nomorTelpPic' => '081233445566'],
                ],
                'bankDevisa' => [
                    ['kodeBank' => 'BBCA', 'namaBank' => 'PT BANK CENTRAL ASIA TBK'],
                ],
                'dokumen' => [
                    ['seriDokumen' => 1, 'kodeDokumen' => '380', 'nomorDokumen' => 'INV-EXP-2026-77', 'tanggalDokumen' => '2026-12-10'],
                ],
                'kemasan' => [
                    ['seriKemasan' => 1, 'jumlahKemasan' => 400, 'kodeJenisKemasan' => 'BG', 'merkKemasan' => 'NUSANTARA-GOLD'],
                ],
                'kontainer' => [
                    ['seriKontainer' => 1, 'nomorKontainer' => 'TEMU7788990', 'kodeUkuranKontainer' => '40', 'kodeJenisKontainer' => '8'],
                ],
                'barang' => [
                    [
                        'seriBarang' => 1,
                        'posTarif' => '1511.10.00',
                        'uraian' => 'Crude Palm Oil Grade A',
                        'merk' => 'NUSANTARA',
                        'tipe' => 'BULK-CPO',
                        'jumlahSatuan' => 20000,
                        'kodeSatuanBarang' => 'KGM',
                        'netto' => 20000,
                        'fob' => 30000,
                        'tarifBk' => 5,
                        'nilaiDanaSawit' => 125.5,
                        'pernyataanLartas' => 'Y',
                    ],
                ],
                'kotaTtd' => 'BEKASI',
                'tanggalTtd' => '2026-12-11',
                'namaTtd' => 'SITI RAHMA',
                'jabatanTtd' => 'EXPORT MANAGER',
            ],
        ]);

        $shp30 = Shipment::create([
            'project_no' => 'SHP-PARITY-BC30',
            'client_id' => $client->id,
            'jenis_layanan' => 'EKSPORT_BC30',
            'nomor_bl_awb' => 'BL-PARITY-30',
            'ceisa_document_id' => $bc30->id,
            'status_tahap' => 'DRAFT_REVIEW',
        ]);
        $tok30 = $shp30->generatePortalToken(7);

        foreach ([
            $this->actingAs($admin)->get(route('core.document.review', $shp30->id)),
            $this->get(route('portal.track', $tok30)),
        ] as $resp) {
            $resp->assertStatus(200)
                ->assertSee('PEMBERITAHUAN EKSPOR BARANG (PEB) - BC 3.0')
                ->assertSee('Skema PEB Aktif:')
                ->assertSee('PEB Fasilitas KITE / Curah')
                ->assertSee('1 - Ya (Curah / Bulk)')
                ->assertSee('PT EKSPORTIR NUSANTARA')
                ->assertSee('SINGAPORE GLOBAL BUYER PTE LTD')
                ->assertSee('B. PENGANGKUTAN, PELABUHAN &amp; KESIAPAN BARANG (PKB)', false)
                ->assertSee('Gudang Cikarang Blok C2')
                ->assertSee('Rudi Hartono')
                ->assertSee('PT BANK CENTRAL ASIA TBK')
                ->assertSee('INV-EXP-2026-77')
                ->assertSee('NUSANTARA-GOLD')
                ->assertSee('TEMU7788990')
                ->assertSee('Crude Palm Oil Grade A')
                ->assertSee('Wajib Lartas')
                ->assertSee('Sawit: 125,50')
                ->assertSee('Bea Keluar (BK): Rp 24.000.000')
                ->assertSee('BEKASI')
                ->assertSee('SITI RAHMA')
                ->assertSee('EXPORT MANAGER');
        }
    }

    public function test_portal_live_status_endpoint_etag_caching_and_pending_actions_optimization(): void
    {
        Storage::fake('private');

        $client = Client::firstOrFail();
        $ceisa = CeisaDocument::create([
            'nomor_aju' => '00002001020320261214000111',
            'jenis_dokumen' => '20',
            'kode_kantor' => '040300',
            'status' => 'BILLING',
            'kode_billing' => '820261214000111',
            'total_billing' => 15000000,
            'status_billing' => 'UNPAID',
        ]);
        $shipment = Shipment::create([
            'project_no' => 'SHP-LIVE-OPT-01',
            'client_id' => $client->id,
            'ceisa_document_id' => $ceisa->id,
            'jenis_layanan' => 'IMPORT_BC20',
            'nomor_bl_awb' => 'BL-LIVE-OPT-01',
            'status_tahap' => 'DRAFT_REVIEW',
            'doc_review_sent_at' => now(),
            'doc_review_status' => 'PENDING',
        ]);

        $tinyPng = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');
        $photoPath = "shipments/{$shipment->id}/photos/segel-opt.png";
        Storage::disk('private')->put($photoPath, $tinyPng);
        $photo = InspectionPhoto::create([
            'shipment_id' => $shipment->id,
            'flow_type' => 'IMPORT',
            'stage' => 'ARRIVED',
            'file_path' => $photoPath,
            'file_name' => 'segel-opt.png',
            'mime_type' => 'image/png',
            'taken_at' => now(),
        ]);

        ShipmentEvent::create([
            'shipment_id' => $shipment->id,
            'process_code' => 'VENDOR_BILL_CREATED',
            'from_status' => 'DRAFT_REVIEW',
            'to_status' => 'DRAFT_REVIEW',
            'note' => 'EVENT INTERNAL TERSEMBUNYI',
            'created_at' => now(),
        ]);
        ShipmentEvent::create([
            'shipment_id' => $shipment->id,
            'process_code' => 'DRAFT_SENT',
            'from_status' => 'DOC_READY',
            'to_status' => 'DRAFT_REVIEW',
            'note' => 'Draft PIB siap direview oleh Klien.',
            'created_at' => now()->subMinute(),
        ]);

        $token = $shipment->generatePortalToken(7);

        // 1. Track page renders Pending Actions CTA, Live Sync indicator, & BPN NTPN support
        $trackRes = $this->get(route('portal.track', $token));
        $trackRes->assertOk()
            ->assertSee('Perlu Tindakan Anda:')
            ->assertSee('Review Draft PIB Menunggu Persetujuan Anda')
            ->assertSee('Billing MPN G3 Terbit')
            ->assertSee(route('portal.live-status', $token), false)
            ->assertSee('portal_doc_bpn_number');

        // 2. Live status returns compact real-time JSON with Cache-Control: no-store & filters internal events
        $liveRes = $this->getJson(route('portal.live-status', $token))
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('snapshot.status_tahap', 'DRAFT_REVIEW')
            ->assertJsonPath('snapshot.clean_status', 'Review Draft PIB')
            ->assertJsonPath('snapshot.active_phase', 1)
            ->assertJsonPath('snapshot.photos_count', 1);

        $this->assertStringContainsString('no-store', (string) $liveRes->headers->get('Cache-Control'));
        $timelineNotes = array_column($liveRes->json('snapshot.timeline_events') ?? [], 'note');
        $this->assertContains('Draft PIB siap direview oleh Klien.', $timelineNotes);
        $this->assertNotContains('EVENT INTERNAL TERSEMBUNYI', $timelineNotes);
        $initialHash = $liveRes->json('snapshot.state_hash');

        // 3. Updating shipment to GATE_OUT + Driver/Truck reflects immediately in live-status state_hash
        $shipment->update([
            'status_tahap' => 'TRAFFIC_GATE_OUT',
            'driver_name' => 'Ahmad Sopir',
            'truck_plate_number' => 'B 8899 XYZ',
        ]);
        $liveRes2 = $this->getJson(route('portal.live-status', $token))
            ->assertOk()
            ->assertJsonPath('snapshot.clean_status', 'Kargo Keluar TPS (Gate Out)')
            ->assertJsonPath('snapshot.driver_name', 'Ahmad Sopir')
            ->assertJsonPath('snapshot.truck_plate_number', 'B 8899 XYZ');
        $this->assertNotSame($initialHash, $liveRes2->json('snapshot.state_hash'));

        // 4. Inspection photo returns ETag and supports 304 Not Modified conditional caching
        $photoRes = $this->get(route('portal.photo', ['token' => $token, 'photoId' => $photo->id]))->assertOk();
        $etag = $photoRes->headers->get('ETag');
        $this->assertNotEmpty($etag);
        $this->withHeaders(['If-None-Match' => $etag])
            ->get(route('portal.photo', ['token' => $token, 'photoId' => $photo->id]))
            ->assertStatus(304);

        // 5. Invalid / expired token on live-status returns 404 / 410 JSON
        $this->getJson(route('portal.live-status', 'INVALID-TOK-XYZ'))->assertStatus(404);
        $shipment->update(['portal_expires_at' => now()->subMinute()]);
        $this->getJson(route('portal.live-status', $token))->assertStatus(410);
    }

    public function test_portal_document_types_match_dynamic_pib_peb_ceisa_reference_catalog(): void
    {
        Storage::fake('private');

        CeisaReference::ensureExists('dokumen', '899', 'Sertifikat Inspeksi Khusus Klien');

        $shipment = Shipment::withoutGlobalScopes()->firstOrFail();
        $token = $shipment->generatePortalToken(7);

        $trackRes = $this->get(route('portal.track', $token))->assertOk();
        $trackRes->assertSee('380 - Commercial Invoice (Faktur Komersial)')
            ->assertSee('217 - Packing List')
            ->assertSee('705 - House Bill of Lading (B/L)')
            ->assertSee('800 - Certificate of Analysis (COA)')
            ->assertSee('810 - Persetujuan Impor / Ekspor (PI / PE Kemendag)')
            ->assertSee('861 - Certificate of Origin (COO / SKA - Form E/D/AK/AJ/IJEPA/RCEP)')
            ->assertSee('899 - Sertifikat Inspeksi Khusus Klien')
            ->assertSee('999 - Dokumen Pelengkap Pabean Lainnya (Custom)');

        // Upload using CEISA code 315 (Sales Contract) maps cleanly to SC_PO slot
        $scFile = UploadedFile::fake()->create('sales-contract.pdf', 120, 'application/pdf');
        $this->post(route('portal.upload-token', $token), [
            'document_type' => '315',
            'document_file' => $scFile,
        ])->assertRedirect()->assertSessionHas('success');

        $scDoc = ShipmentDocument::where('shipment_id', $shipment->id)
            ->where('jenis_dokumen', 'SC_PO')
            ->where('is_current', true)
            ->latest()
            ->firstOrFail();
        $this->assertStringContainsString('[315 - Kontrak / Sales Contract]', (string) $scDoc->catatan);

        // Upload using CEISA code 999 with custom_doc_name stores into ETC without clobbering other ETC files
        $customFile = UploadedFile::fake()->create('weight-cert.pdf', 100, 'application/pdf');
        $this->post(route('portal.upload-token', $token), [
            'document_type' => '999',
            'custom_doc_name' => 'Certificate of Weight Pabrik',
            'document_file' => $customFile,
        ])->assertRedirect()->assertSessionHas('success');

        $customDoc = ShipmentDocument::where('shipment_id', $shipment->id)
            ->where('jenis_dokumen', 'ETC')
            ->where('nama_file', 'weight-cert.pdf')
            ->firstOrFail();
        $this->assertStringContainsString('[999 - Certificate of Weight Pabrik]', (string) $customDoc->catatan);

        // Unregistered arbitrary document_type is rejected with validation error
        $badFile = UploadedFile::fake()->create('invalid.pdf', 50, 'application/pdf');
        $this->post(route('portal.upload-token', $token), [
            'document_type' => 'KODE_PALSU_XYZ',
            'document_file' => $badFile,
        ])->assertRedirect()->assertSessionHasErrors('document_type');
    }
}

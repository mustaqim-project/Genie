<?php

namespace Tests\Feature;

use App\Models\CeisaDocument;
use App\Models\Client;
use App\Models\ClientInvoice;
use App\Models\ClientInvoiceLine;
use App\Models\CostItem;
use App\Models\DoPaymentRequest;
use App\Models\ExpenseRequest;
use App\Models\JournalEntry;
use App\Models\McpCredential;
use App\Models\Shipment;
use App\Models\ShipmentOperationCost;
use App\Models\User;
use App\Models\VendorBill;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ClientInvoiceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_invoices_index_loads_and_calculates_sum_correctly()
    {
        $admin = User::where('email', 'admin@agungtrans.co.id')->first();
        $this->actingAs($admin);

        $client = Client::first() ?? Client::factory()->create();
        $shipment = Shipment::first() ?? Shipment::factory()->create(['client_id' => $client->id]);

        ClientInvoice::create([
            'invoice_no' => 'INV-TEST-001',
            'client_id' => $client->id,
            'shipment_id' => $shipment->id,
            'tanggal' => now(),
            'jatuh_tempo' => now()->addDays(14),
            'talangan_pabean_idr' => 10000000,
            'biaya_pelayaran_idr' => 2000000,
            'jasa_ppjk_idr' => 1500000,
            'biaya_trucking_idr' => 1000000,
            'subtotal_idr' => 14500000,
            'ppn_jasa_idr' => 16500,
            'total_tagihan_idr' => 14516500,
            'status' => 'UNPAID',
        ]);

        $response = $this->get(route('finance.invoices.index'));
        $response->assertStatus(200);
        $response->assertSee('INV-TEST-001');
        $response->assertSee('14.516.500');

        // Test search filter by invoice_no
        $searchResponse = $this->get(route('finance.invoices.index', ['search' => 'INV-TEST-001']));
        $searchResponse->assertStatus(200);
        $searchResponse->assertSee('INV-TEST-001');
    }

    public function test_can_create_invoice_manually_via_store_endpoint()
    {
        $admin = User::where('email', 'admin@agungtrans.co.id')->first();
        $this->actingAs($admin);

        $client = Client::first() ?? Client::factory()->create();

        $postData = [
            'client_id' => $client->id,
            'tanggal' => now()->format('Y-m-d'),
            'jatuh_tempo' => now()->addDays(14)->format('Y-m-d'),
            'talangan_pabean_idr' => 5000000,
            'biaya_pelayaran_idr' => 1500000,
            'jasa_ppjk_idr' => 1000000,
            'biaya_trucking_idr' => 2000000,
            'catatan' => 'Uji coba invoice manual AR',
        ];

        $response = $this->post(route('finance.invoices.store'), $postData);
        $response->assertStatus(302);

        $this->assertDatabaseHas('client_invoices', [
            'client_id' => $client->id,
            'status' => 'UNPAID',
            'talangan_pabean_idr' => 5000000,
            'jasa_ppjk_idr' => 1000000,
            'biaya_trucking_idr' => 2000000,
        ]);
    }

    public function test_can_create_standalone_invoice_with_custom_item_list_and_edit_lines(): void
    {
        $admin = User::where('email', 'admin@agungtrans.co.id')->firstOrFail();
        $this->actingAs($admin);

        $client = Client::create([
            'code' => 'CL-INV-MAN',
            'name' => 'PT Mandiri Invoice Jaya',
            'client_type' => 'IMPORTIR_UMUM',
        ]);

        // Buat invoice mandiri (tanpa shipment_id) dengan list item custom campuran JASA & REMBES
        $response = $this->post(route('finance.invoices.store'), [
            'client_id' => $client->id,
            'invoice_type' => 'GABUNGAN',
            'pph_type' => 'PPH_23',
            'tanggal' => now()->format('Y-m-d'),
            'jatuh_tempo' => now()->addDays(14)->format('Y-m-d'),
            'items' => [
                [
                    'description' => 'Jasa Pengurusan Dokumen Ekspor Custom',
                    'line_kind' => 'JASA',
                    'qty' => 2,
                    'unit_price_idr' => 1000000,
                    'hpp_idr' => 400000,
                ],
                [
                    'description' => 'Talangan Reimburse Karantina',
                    'line_kind' => 'REMBES',
                    'qty' => 1,
                    'unit_price_idr' => 500000,
                    'hpp_idr' => 0,
                ],
                // Baris trailing kosong tidak boleh menggagalkan validasi
                [
                    'description' => '',
                    'line_kind' => 'JASA',
                    'qty' => 1,
                    'unit_price_idr' => '',
                ],
            ],
        ]);
        $response->assertStatus(302);

        $invoice = ClientInvoice::with('lines')->where('client_id', $client->id)->firstOrFail();
        $this->assertCount(2, $invoice->lines);
        $this->assertEqualsWithDelta(500000.0, (float) $invoice->talangan_pabean_idr, 0.01);
        $this->assertEqualsWithDelta(2000000.0, (float) $invoice->jasa_ppjk_idr, 0.01);
        // PPN 1.1% hanya atas JASA 2.000.000 = 22.000
        $this->assertEqualsWithDelta(22000.0, (float) $invoice->ppn_jasa_idr, 0.01);
        // PPh 23 2.0% atas JASA 2.000.000 = 40.000
        $this->assertEqualsWithDelta(40000.0, (float) $invoice->pph_amount_idr, 0.01);
        $this->assertEqualsWithDelta(2522000.0, (float) $invoice->total_tagihan_idr, 0.01);

        // Edit item ke-1 (ubah qty menjadi 3 dan harga tetap 1.000.000 => total JASA 3.000.000)
        $line1 = $invoice->lines->firstWhere('line_kind', 'JASA');
        $this->put(route('finance.invoices.items.update', [$invoice->id, $line1->id]), [
            'description' => 'Jasa Pengurusan Dokumen Ekspor (Revisi)',
            'line_kind' => 'JASA',
            'qty' => 3,
            'unit_price_idr' => 1000000,
        ])->assertStatus(302);

        $invoice->refresh();
        $this->assertEqualsWithDelta(3000000.0, (float) $invoice->jasa_ppjk_idr, 0.01);
        $this->assertEqualsWithDelta(33000.0, (float) $invoice->ppn_jasa_idr, 0.01);
        $this->assertEqualsWithDelta(3533000.0, (float) $invoice->total_tagihan_idr, 0.01);

        // Hapus item ke-2 (REMBES)
        $line2 = $invoice->lines->firstWhere('line_kind', 'REMBES');
        $this->delete(route('finance.invoices.items.destroy', [$invoice->id, $line2->id]))->assertStatus(302);

        $invoice->refresh();
        $this->assertEqualsWithDelta(0.0, (float) $invoice->talangan_pabean_idr, 0.01);
        $this->assertEqualsWithDelta(3033000.0, (float) $invoice->total_tagihan_idr, 0.01);

        // Halaman detail & PDF render sukses
        $this->get(route('finance.invoices.show', $invoice->id))->assertOk()->assertSee('Jasa Pengurusan Dokumen Ekspor (Revisi)');
        $this->get(route('pdf.invoice', $invoice->id))->assertOk()->assertSee('Jasa Pengurusan Dokumen Ekspor (Revisi)');
    }

    public function test_can_fetch_project_expenses_create_invoice_from_project_and_append_more_expenses(): void
    {
        $admin = User::where('email', 'admin@agungtrans.co.id')->firstOrFail();
        $this->actingAs($admin);

        $client = Client::create([
            'code' => 'CL-PRJ-INV',
            'name' => 'PT Proyek Sumber Makmur',
            'client_type' => 'IMPORTIR_UMUM',
        ]);

        $ceisaDoc = CeisaDocument::create([
            'nomor_aju' => '04032001234520261205000101',
            'jenis_dokumen' => '20',
            'kode_kantor' => '040300',
            'status' => 'BILLING',
            'kode_billing' => '820261205999001',
            'total_billing' => 12000000,
        ]);

        $shipment = Shipment::create([
            'project_no' => 'SHP-INV-PROJ-01',
            'client_id' => $client->id,
            'jenis_layanan' => 'IMPORT_BC20',
            'nomor_bl_awb' => 'BL-PRJ-888',
            'ceisa_document_id' => $ceisaDoc->id,
            'doc_review_status' => 'APPROVED',
            'status_tahap' => 'BILLING_ISSUED',
            'created_by_user_id' => $admin->id,
        ]);

        $opCost = ShipmentOperationCost::create([
            'shipment_id' => $shipment->id,
            'cost_category' => 'TRUCKING',
            'vendor_name' => 'PT Truk Cepat',
            'invoice_number' => 'TRK-001',
            'amount' => 2500000,
            'status' => 'APPROVED',
            'cost_date' => now()->toDateString(),
            'created_by' => $admin->id,
        ]);

        $expReq = ExpenseRequest::create([
            'request_no' => 'EXP-PRJ-001',
            'shipment_id' => $shipment->id,
            'requester_division' => 'OPERATIONAL',
            'category' => 'STORAGE_TPS',
            'description' => 'Biaya Penumpukan TPS Lapangan',
            'amount_idr' => 750000,
            'status' => 'APPROVED',
            'requested_by_user_id' => $admin->id,
        ]);

        DoPaymentRequest::create([
            'shipment_id' => $shipment->id,
            'request_no' => 'DOP-PRJ-001',
            'payment_option' => DoPaymentRequest::OPTION_FINANCE_PAY,
            'amount_idr' => 1500000,
            'vendor_name' => 'Maersk Line',
            'status' => 'PAID',
            'requested_by_user_id' => $admin->id,
        ]);

        VendorBill::create([
            'vendor_type' => 'TPS',
            'shipment_id' => $shipment->id,
            'ref_no' => 'VB-TPS-009',
            'amount' => 450000,
            'due_date' => now()->addDays(7)->toDateString(),
            'status' => 'APPROVED',
            'created_by_user_id' => $admin->id,
        ]);

        $costItem = CostItem::create([
            'shipment_id' => $shipment->id,
            'category' => 'HANDLING',
            'source_type' => 'MANUAL',
            'source_id' => 'M-001',
            'amount' => 600000,
        ]);

        // 1. Ambil daftar pengeluaran project via JSON endpoint
        $jsonRes = $this->getJson(route('finance.invoices.project-expenses', $shipment->id))
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('shipment.client_id', $client->id)
            ->assertJsonPath('summary.total_count', 6)
            ->assertJsonPath('summary.unbilled_count', 6);

        $expenses = $jsonRes->json('expenses');
        $truckingExp = collect($expenses)->firstWhere('source_type', 'OPERATION_COST');
        $tpsExp = collect($expenses)->firstWhere('source_type', 'EXPENSE_REQUEST');
        $handlingCiExp = collect($expenses)->firstWhere('source_type', 'COST_ITEM');
        $this->assertNotNull($truckingExp);
        $this->assertNotNull($tpsExp);
        $this->assertNotNull($handlingCiExp);

        // 2. Terbitkan invoice dari project (tanpa mengirim client_id -> otomatis ambil dari project) dengan gabungan pengeluaran + item sendiri
        $this->post(route('finance.invoices.store'), [
            'shipment_id' => $shipment->id,
            'invoice_type' => 'GABUNGAN',
            'tanggal' => now()->format('Y-m-d'),
            'jatuh_tempo' => now()->addDays(14)->format('Y-m-d'),
            'items' => [
                [
                    'description' => $truckingExp['description'],
                    'line_kind' => $truckingExp['line_kind'],
                    'cost_bucket' => $truckingExp['cost_bucket'],
                    'qty' => 1,
                    'unit_price_idr' => $truckingExp['amount'],
                ],
                [
                    'description' => $handlingCiExp['description'],
                    'line_kind' => $handlingCiExp['line_kind'],
                    'cost_bucket' => $handlingCiExp['cost_bucket'],
                    'cost_item_id' => $handlingCiExp['cost_item_id'],
                    'qty' => 1,
                    'unit_price_idr' => $handlingCiExp['amount'],
                ],
                [
                    'description' => 'Fee Manajemen PPJK Custom',
                    'line_kind' => 'JASA',
                    'cost_bucket' => 'JASA_PPJK',
                    'qty' => 1,
                    'unit_price_idr' => 1000000,
                ],
            ],
        ])->assertStatus(302);

        $inv = ClientInvoice::with('lines')->where('shipment_id', $shipment->id)->firstOrFail();
        $this->assertSame($client->id, $inv->client_id);
        $this->assertCount(3, $inv->lines);
        // JASA total: 2.500.000 (trucking) + 600.000 (handling) + 1.000.000 (PPJK) = 4.100.000; PPN 1.1% = 45.100
        $this->assertEqualsWithDelta(2500000.0, (float) $inv->biaya_trucking_idr, 0.01);
        $this->assertEqualsWithDelta(1600000.0, (float) $inv->jasa_ppjk_idr, 0.01);
        $this->assertEqualsWithDelta(45100.0, (float) $inv->ppn_jasa_idr, 0.01);

        // Pengeluaran yang sudah dipilih harus terdeteksi already_billed = true
        $afterJson = $this->getJson(route('finance.invoices.project-expenses', $shipment->id))->assertOk();
        $this->assertSame(2, $afterJson->json('summary.already_billed_count'));
        $this->assertSame(4, $afterJson->json('summary.unbilled_count'));

        // 3. Tambahkan pengeluaran project lain secara bulk pada invoice yang sudah dibuat
        $this->post(route('finance.invoices.items.store', $inv->id), [
            'items' => [
                [
                    'description' => $tpsExp['description'],
                    'line_kind' => $tpsExp['line_kind'],
                    'qty' => 1,
                    'unit_price_idr' => $tpsExp['amount'],
                ],
            ],
        ])->assertStatus(302);

        $inv->refresh();
        $this->assertCount(4, $inv->lines()->get());
        $this->assertEqualsWithDelta(750000.0, (float) $inv->talangan_pabean_idr, 0.01);

        // 4. Test halaman pembuatan invoice terpisah (standalone + create_from_project + redirect legacy) dan MCP finance_manage_invoice
        $this->get(route('finance.invoices.index'))
            ->assertOk()
            ->assertSee(route('finance.invoices.create'))
            ->assertDontSee('showCreateModal');

        $this->get(route('finance.invoices.create'))
            ->assertOk()
            ->assertSee('Buat Invoice Penagihan Klien')
            ->assertDontSee('<div class="col-span-2">Satuan</div>', false)
            ->assertSee('Qty');

        $this->get(route('finance.invoices.create', ['create_from_project' => $shipment->id]))
            ->assertRedirect(route('finance.invoices.edit', $inv->id))
            ->assertSessionHas('info');

        $freshShipment = Shipment::create([
            'project_no' => 'SHP-INV-PROJ-FRESH',
            'client_id' => $client->id,
            'jenis_layanan' => 'IMPORT_BC20',
            'nomor_bl_awb' => 'BL-FRESH-01',
            'doc_review_status' => 'APPROVED',
            'status_tahap' => 'BILLING_ISSUED',
            'created_by_user_id' => $admin->id,
        ]);

        $this->get(route('finance.invoices.create', ['create_from_project' => $freshShipment->id]))
            ->assertOk()
            ->assertSee('SHP-INV-PROJ-FRESH');

        $this->get(route('finance.invoices.index', ['create_from_project' => $shipment->id]))
            ->assertRedirect(route('finance.invoices.create', ['create_from_project' => $shipment->id]));

        $token = McpCredential::generateToken($admin, 'Finance Invoice MCP Test', ['*'])['token'];
        $this->withToken($token)->postJson('/api/mcp/execute', [
            'jsonrpc' => '2.0',
            'id' => 101,
            'method' => 'tools/call',
            'params' => [
                'name' => 'finance_manage_invoice',
                'arguments' => [
                    'action' => 'project_expenses',
                    'shipment_id' => $shipment->id,
                ],
            ],
        ])->assertOk()
            ->assertJsonPath('result.structured_data.success', true)
            ->assertJsonPath('result.structured_data.summary.already_billed_count', 3);

        $mcpCreate = $this->withToken($token)->postJson('/api/mcp/execute', [
            'jsonrpc' => '2.0',
            'id' => 102,
            'method' => 'tools/call',
            'params' => [
                'name' => 'finance_manage_invoice',
                'arguments' => [
                    'action' => 'create',
                    'client_id' => $client->id,
                    'invoice_type' => 'GABUNGAN',
                    'items' => [
                        ['description' => 'Item Mandiri MCP A', 'line_kind' => 'JASA', 'qty' => 1, 'unit_price_idr' => 1000000],
                        ['description' => 'Item Rembes MCP B', 'line_kind' => 'REMBES', 'qty' => 1, 'unit_price_idr' => 500000],
                    ],
                ],
            ],
        ])->assertOk()
            ->assertJsonPath('result.structured_data.success', true)
            ->assertJsonPath('result.structured_data.invoice.lines_count', 2);

        $mcpInvNo = $mcpCreate->json('result.structured_data.invoice.invoice_no');
        $mcpAdd = $this->withToken($token)->postJson('/api/mcp/execute', [
            'jsonrpc' => '2.0',
            'id' => 103,
            'method' => 'tools/call',
            'params' => [
                'name' => 'finance_manage_invoice',
                'arguments' => [
                    'action' => 'add_item',
                    'invoice_no' => $mcpInvNo,
                    'item' => ['description' => 'Tambahan MCP C', 'line_kind' => 'JASA', 'qty' => 2, 'unit_price_idr' => 250000],
                ],
            ],
        ])->assertOk()
            ->assertJsonPath('result.structured_data.success', true)
            ->assertJsonPath('result.structured_data.lines_count', 3);

        $mcpGet = $this->withToken($token)->postJson('/api/mcp/execute', [
            'jsonrpc' => '2.0',
            'id' => 104,
            'method' => 'tools/call',
            'params' => [
                'name' => 'finance_manage_invoice',
                'arguments' => ['action' => 'get', 'invoice_no' => $mcpInvNo],
            ],
        ])->assertOk();

        $lineToEdit = collect($mcpGet->json('result.structured_data.invoice.lines'))->firstWhere('description', 'Tambahan MCP C');
        $this->withToken($token)->postJson('/api/mcp/execute', [
            'jsonrpc' => '2.0',
            'id' => 105,
            'method' => 'tools/call',
            'params' => [
                'name' => 'finance_manage_invoice',
                'arguments' => [
                    'action' => 'update_item',
                    'invoice_no' => $mcpInvNo,
                    'line_id' => $lineToEdit['id'],
                    'item' => ['unit_price_idr' => 400000],
                ],
            ],
        ])->assertOk()->assertJsonPath('result.structured_data.subtotal_idr', 2300000);
    }

    public function test_invoice_supports_custom_qty_and_unit_while_hiding_jasa_rembes_from_invoice_display(): void
    {
        $admin = User::where('email', 'admin@agungtrans.co.id')->firstOrFail();
        $this->actingAs($admin);

        $client = Client::create([
            'code' => 'CL-UNIT-01',
            'name' => 'PT Satuan Tagihan Mandiri',
            'client_type' => 'IMPORTIR_UMUM',
        ]);

        // 1. Terbitkan invoice dengan qty desimal & satuan custom + campuran JASA & REMBES
        $this->post(route('finance.invoices.store'), [
            'client_id' => $client->id,
            'invoice_type' => 'GABUNGAN',
            'tanggal' => now()->format('Y-m-d'),
            'jatuh_tempo' => now()->addDays(14)->format('Y-m-d'),
            'items' => [
                [
                    'description' => 'Handling Petikemas 40HC',
                    'line_kind' => 'JASA',
                    'qty' => 2,
                    'unit' => 'Kontainer',
                    'unit_price_idr' => 1500000,
                ],
                [
                    'description' => 'Bea Masuk & Pajak Impor',
                    'line_kind' => 'REMBES',
                    'qty' => 1,
                    'unit' => 'Dokumen',
                    'unit_price_idr' => 4000000,
                ],
            ],
        ])->assertStatus(302);

        $invoice = ClientInvoice::with('lines')->where('client_id', $client->id)->firstOrFail();
        $this->assertCount(2, $invoice->lines);
        $this->assertEqualsWithDelta(4000000.0, (float) $invoice->talangan_pabean_idr, 0.01);
        $this->assertEqualsWithDelta(3000000.0, (float) $invoice->jasa_ppjk_idr, 0.01);
        // PPN 1.1% hanya dari DPP Jasa 3.000.000 = 33.000 (pendataan internal tetap akurat)
        $this->assertEqualsWithDelta(33000.0, (float) $invoice->ppn_jasa_idr, 0.01);
        $this->assertEqualsWithDelta(7033000.0, (float) $invoice->total_tagihan_idr, 0.01);

        // 2. Tambah & ubah item dengan qty + unit custom
        $this->post(route('finance.invoices.items.store', $invoice->id), [
            'description' => 'Biaya Trucking Pelabuhan',
            'line_kind' => 'JASA',
            'qty' => 3,
            'unit' => 'Trip',
            'unit_price_idr' => 1000000,
        ])->assertStatus(302);

        $truckLine = $invoice->fresh('lines')->lines->firstWhere('description', 'Biaya Trucking Pelabuhan');
        $this->assertNotNull($truckLine);
        $this->assertSame('Trip', $truckLine->unit);
        $this->assertEqualsWithDelta(3.0, (float) $truckLine->qty, 0.01);

        $this->put(route('finance.invoices.items.update', [$invoice->id, $truckLine->id]), [
            'description' => 'Biaya Trucking Pelabuhan',
            'line_kind' => 'JASA',
            'qty' => 2.5,
            'unit' => 'Lot',
            'unit_price_idr' => 1000000,
        ])->assertStatus(302);

        $truckLine->refresh();
        $this->assertSame('Lot', $truckLine->unit);
        $this->assertEqualsWithDelta(2.5, (float) $truckLine->qty, 0.01);
        $this->assertEqualsWithDelta(2500000.0, (float) $truckLine->amount, 0.01);

        // 3. Cek PDF invoice sesuai desain A-TRANS Page 1: menampilkan Quantity (tanpa Satuan) + Unit Price + Taxes + Amount tanpa label Jasa/Rembes
        $pdfRes = $this->get(route('pdf.invoice', $invoice->id))->assertOk();
        $pdfRes->assertSee('Description');
        $pdfRes->assertSee('Quantity');
        $pdfRes->assertSee('Unit Price');
        $pdfRes->assertSee('Taxes');
        $pdfRes->assertSee('Amount');
        $pdfRes->assertSee('Untaxed Amount');
        $pdfRes->assertSee('Total');
        $pdfRes->assertDontSee('2.00 Kontainer');
        $pdfRes->assertDontSee('1.00 Dokumen');
        $pdfRes->assertDontSee('2.50 Lot');
        $pdfRes->assertSee('2.50');
        $pdfRes->assertSee('288-8805-333');
        $pdfRes->assertSee('118-00156-94481');
        $pdfRes->assertSee('090.556.604.8-034.000');
        $pdfRes->assertSee('admin@agungtranssolusindo.com');
        $pdfRes->assertDontSee('REIMBURSABLE');
        $pdfRes->assertDontSee('Total Talangan Pabean');
        $pdfRes->assertDontSee('PPN Jasa');

        // Konten cetak PDF (isPdf=true) bersih dari label internal Rembes & Satuan
        $printedHtml = view('pdf.invoice', ['invoice' => $invoice, 'isPdf' => true])->render();
        $this->assertStringNotContainsString('Rembes', $printedHtml);
        $this->assertStringNotContainsString('2.00 Kontainer', $printedHtml);
        $this->assertStringNotContainsString('1.00 Dokumen', $printedHtml);
        $this->assertStringNotContainsString('2.50 Lot', $printedHtml);

        // Verifikasi unduhan binary PDF via DomPDF berjalan lancar
        $dlRes = $this->get(route('pdf.invoice', [$invoice->id, 'download' => 1]))->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $dlRes->headers->get('content-type'));
        $this->assertStringStartsWith('%PDF-', (string) $dlRes->getContent());

        // 4. Cek halaman detail invoice menampilkan Qty (tanpa kolom Satuan), serta memindahkan Rembes/Jasa ke panel Pendataan Internal
        $showRes = $this->get(route('finance.invoices.show', $invoice->id))->assertOk();
        $showRes->assertSee('Rincian Item Tagihan');
        $showRes->assertDontSee('<th class="py-3 px-4 text-center">Satuan</th>', false);
        $showRes->assertSee('Edit Invoice');
        $showRes->assertSee('Download Invoice Jasa (PDF)');
        $showRes->assertSee('Download Debit Note / Rembes (PDF)');
        $showRes->assertSee('Pendataan Internal');
        $showRes->assertDontSee('<th class="py-3 px-4 text-center">Kategori</th>', false);
        $showRes->assertDontSee('Rembes (Non-PPN)</span>', false);
        $showRes->assertDontSee('Jasa (PPN)</span>', false);
        $showRes->assertDontSee('Talangan Bea Cukai (Reimbursable)');

        // 5. Cek MCP tool menyimpan & mengembalikan field unit
        $token = McpCredential::generateToken($admin, 'Invoice Unit MCP Test', ['*'])['token'];
        $mcpCreate = $this->withToken($token)->postJson('/api/mcp/execute', [
            'jsonrpc' => '2.0',
            'id' => 201,
            'method' => 'tools/call',
            'params' => [
                'name' => 'finance_manage_invoice',
                'arguments' => [
                    'action' => 'create',
                    'client_id' => $client->id,
                    'invoice_type' => 'GABUNGAN',
                    'items' => [
                        ['description' => 'Sewa Gudang', 'line_kind' => 'REMBES', 'qty' => 4, 'unit' => 'Hari', 'unit_price_idr' => 250000],
                    ],
                ],
            ],
        ])->assertOk();

        $mcpInvNo = $mcpCreate->json('result.structured_data.invoice.invoice_no');
        $this->withToken($token)->postJson('/api/mcp/execute', [
            'jsonrpc' => '2.0',
            'id' => 202,
            'method' => 'tools/call',
            'params' => [
                'name' => 'finance_manage_invoice',
                'arguments' => ['action' => 'get', 'invoice_no' => $mcpInvNo],
            ],
        ])->assertOk()->assertJsonPath('result.structured_data.invoice.lines.0.unit', 'Hari');
    }

    public function test_can_save_invoice_as_draft_edit_draft_and_publish_to_unpaid(): void
    {
        $admin = User::where('email', 'admin@agungtrans.co.id')->firstOrFail();
        $this->actingAs($admin);

        $client = Client::create([
            'code' => 'CL-DRAFT-01',
            'name' => 'PT Uji Draft Invoice',
            'client_type' => 'IMPORTIR_UMUM',
        ]);

        $shipment = Shipment::create([
            'project_no' => 'SHP-DRAFT-INV-01',
            'client_id' => $client->id,
            'jenis_layanan' => 'IMPORT_BC20',
            'nomor_bl_awb' => 'BL-DRAFT-991',
            'doc_review_status' => 'APPROVED',
            'status_tahap' => 'BILLING_ISSUED',
            'created_by_user_id' => $admin->id,
        ]);

        $baselineAr = (float) $this->get(route('finance.index'))->assertOk()->viewData('totalAr');

        // 1. Simpan sebagai DRAFT (save_mode=draft) -> belum memposting jurnal GL & tersembunyi dari AR aktif & Portal
        $storeRes = $this->post(route('finance.invoices.store'), [
            'save_mode' => 'draft',
            'shipment_id' => $shipment->id,
            'client_id' => $client->id,
            'invoice_type' => 'GABUNGAN',
            'tanggal' => now()->format('Y-m-d'),
            'jatuh_tempo' => now()->addDays(14)->format('Y-m-d'),
            'catatan' => 'Catatan awal draft',
            'items' => [
                [
                    'description' => 'Jasa Handling Draft Awal',
                    'line_kind' => 'JASA',
                    'qty' => 1,
                    'unit' => 'Shipment',
                    'unit_price_idr' => 1000000,
                    'hpp_idr' => 250000,
                ],
            ],
        ]);

        $draftInv = ClientInvoice::with('lines')->where('client_id', $client->id)->firstOrFail();
        $storeRes->assertRedirect(route('finance.invoices.edit', $draftInv->id));
        $this->assertSame('DRAFT', $draftInv->status);
        $this->assertTrue($draftInv->isDraft());
        $this->assertDatabaseMissing('journal_entries', [
            'source_type' => 'INVOICE',
            'source_id' => $draftInv->id,
        ]);

        // Pastikan tidak masuk total AR aktif di FinanceController & ClientPortal
        $financeRes = $this->get(route('finance.index'))->assertOk();
        $this->assertEqualsWithDelta($baselineAr, (float) $financeRes->viewData('totalAr'), 0.01);

        $portalToken = $shipment->generatePortalToken(7);
        $this->get(route('portal.track', $portalToken))
            ->assertOk()
            ->assertDontSee($draftInv->invoice_no);

        // 2. Halaman index & edit draft menampilkan tombol Edit Draft dan isi draft
        $this->get(route('finance.invoices.index', ['status' => 'DRAFT']))
            ->assertOk()
            ->assertSee($draftInv->invoice_no)
            ->assertSee('Edit Draft');

        $this->get(route('finance.invoices.edit', $draftInv->id))
            ->assertOk()
            ->assertSee('Edit Draft Invoice ' . $draftInv->invoice_no)
            ->assertSee('Jasa Handling Draft Awal')
            ->assertSee('Simpan Perubahan Draft');

        // 3. Tidak dapat langsung ditandai lunas selama masih DRAFT
        $this->post(route('finance.invoices.pay', $draftInv->id), [
            'payment_date' => now()->format('Y-m-d'),
        ])->assertSessionHas('error');
        $this->assertSame('DRAFT', $draftInv->fresh()->status);

        // 4. Edit draft (PUT update dengan save_mode=draft) -> mengubah item & catatan tanpa menerbitkan GL
        $this->put(route('finance.invoices.update', $draftInv->id), [
            'save_mode' => 'draft',
            'shipment_id' => $shipment->id,
            'client_id' => $client->id,
            'invoice_type' => 'GABUNGAN',
            'tanggal' => now()->format('Y-m-d'),
            'jatuh_tempo' => now()->addDays(21)->format('Y-m-d'),
            'catatan' => 'Catatan revisi draft',
            'items' => [
                [
                    'description' => 'Jasa Handling Draft Revisi',
                    'line_kind' => 'JASA',
                    'qty' => 2,
                    'unit' => 'Kontainer',
                    'unit_price_idr' => 1500000,
                    'hpp_idr' => 300000,
                ],
                [
                    'description' => 'Talangan Reimburse TPS',
                    'line_kind' => 'REMBES',
                    'qty' => 1,
                    'unit' => 'Dokumen',
                    'unit_price_idr' => 500000,
                    'hpp_idr' => 0,
                ],
            ],
        ])->assertRedirect(route('finance.invoices.edit', $draftInv->id));

        $draftInv->refresh();
        $this->assertSame('DRAFT', $draftInv->status);
        $this->assertSame('Catatan revisi draft', $draftInv->catatan_pembayaran);
        $this->assertCount(2, $draftInv->lines);
        // JASA: 2 * 1.500.000 = 3.000.000; PPN 1.1% = 33.000; REMBES = 500.000; Total = 3.533.000
        $this->assertEqualsWithDelta(3533000.0, (float) $draftInv->total_tagihan_idr, 0.01);
        $this->assertDatabaseMissing('journal_entries', [
            'source_type' => 'INVOICE',
            'source_id' => $draftInv->id,
        ]);

        // 5. Terbitkan draft via POST publish -> status UNPAID, GL journal terbuat, form edit draft terkunci
        $this->post(route('finance.invoices.publish', $draftInv->id))
            ->assertRedirect(route('finance.invoices.show', $draftInv->id));

        $draftInv->refresh();
        $this->assertSame('UNPAID', $draftInv->status);
        $this->assertFalse($draftInv->isDraft());
        $this->assertDatabaseHas('journal_entries', [
            'source_type' => 'INVOICE',
            'source_id' => $draftInv->id,
        ]);
        $afterPublishAr = (float) $this->get(route('finance.index'))->assertOk()->viewData('totalAr');
        $this->assertEqualsWithDelta($baselineAr + 3533000.0, $afterPublishAr, 0.01);

        // Sudah terbit namun belum ada pembayaran (UNPAID) -> dapat diedit dengan form yang sama seperti Create tanpa bisa downgrade ke DRAFT
        $this->get(route('finance.invoices.edit', $draftInv->id))
            ->assertOk()
            ->assertSee('Edit Invoice ' . $draftInv->invoice_no)
            ->assertSee('Jasa Handling Draft Revisi')
            ->assertSee('Simpan Perubahan Invoice')
            ->assertDontSee('<div class="col-span-2">Satuan</div>', false);

        $this->put(route('finance.invoices.update', $draftInv->id), [
            'save_mode' => 'draft', // Tidak boleh kembali ke DRAFT setelah terbit
            'shipment_id' => $shipment->id,
            'client_id' => $client->id,
            'invoice_type' => 'GABUNGAN',
            'tanggal' => now()->format('Y-m-d'),
            'jatuh_tempo' => now()->addDays(21)->format('Y-m-d'),
            'items' => [
                [
                    'description' => 'Jasa Handling Terbit Diedit',
                    'line_kind' => 'JASA',
                    'qty' => 2,
                    'unit_price_idr' => 2000000,
                ],
                [
                    'description' => 'Talangan Reimburse TPS',
                    'line_kind' => 'REMBES',
                    'qty' => 1,
                    'unit_price_idr' => 500000,
                ],
            ],
        ])->assertRedirect(route('finance.invoices.show', $draftInv->id));

        $draftInv->refresh();
        $this->assertSame('UNPAID', $draftInv->status);
        // JASA: 4.000.000 + PPN 1.1% (44.000) + REMBES 500.000 = 4.544.000
        $this->assertEqualsWithDelta(4544000.0, (float) $draftInv->total_tagihan_idr, 0.01);
        $this->assertSame(1, JournalEntry::where('source_type', 'INVOICE')->where('source_id', $draftInv->id)->count());

        // Setelah lunas (PAID), form edit & update terkunci kembali
        $this->post(route('finance.invoices.pay', $draftInv->id), [
            'payment_date' => now()->format('Y-m-d'),
            'payment_method' => 'Bank Transfer BCA',
        ])->assertStatus(302);

        $this->get(route('finance.invoices.edit', $draftInv->id))
            ->assertRedirect(route('finance.invoices.show', $draftInv->id))
            ->assertSessionHas('error');

        $this->put(route('finance.invoices.update', $draftInv->id), [
            'client_id' => $client->id,
            'tanggal' => now()->format('Y-m-d'),
            'jatuh_tempo' => now()->addDays(14)->format('Y-m-d'),
        ])->assertRedirect(route('finance.invoices.show', $draftInv->id))
            ->assertSessionHas('error');

        // 6. Draft kedua dapat langsung diterbitkan lewat PUT update dengan save_mode=issue
        $this->post(route('finance.invoices.store'), [
            'save_mode' => 'draft',
            'client_id' => $client->id,
            'invoice_type' => 'JASA',
            'tanggal' => now()->format('Y-m-d'),
            'jatuh_tempo' => now()->addDays(10)->format('Y-m-d'),
            'items' => [
                [
                    'description' => 'Jasa Draft Kedua',
                    'line_kind' => 'JASA',
                    'qty' => 1,
                    'unit' => 'Shipment',
                    'unit_price_idr' => 2000000,
                ],
            ],
        ])->assertStatus(302);

        $draftTwo = ClientInvoice::where('client_id', $client->id)->where('status', 'DRAFT')->firstOrFail();
        $this->put(route('finance.invoices.update', $draftTwo->id), [
            'save_mode' => 'issue',
            'client_id' => $client->id,
            'invoice_type' => 'JASA',
            'tanggal' => now()->format('Y-m-d'),
            'jatuh_tempo' => now()->addDays(10)->format('Y-m-d'),
            'items' => [
                [
                    'description' => 'Jasa Draft Kedua Final',
                    'line_kind' => 'JASA',
                    'qty' => 1,
                    'unit' => 'Shipment',
                    'unit_price_idr' => 2500000,
                ],
            ],
        ])->assertRedirect(route('finance.invoices.show', $draftTwo->id));

        $draftTwo->refresh();
        $this->assertSame('UNPAID', $draftTwo->status);
        $this->assertSame(1, JournalEntry::where('source_type', 'INVOICE')->where('source_id', $draftTwo->id)->count());
    }

    public function test_can_download_jasa_and_rembes_invoice_pdf_separately_without_satuan(): void
    {
        $admin = User::where('email', 'admin@agungtrans.co.id')->firstOrFail();
        $this->actingAs($admin);

        $client = Client::create([
            'code' => 'CL-SPLIT-PDF',
            'name' => 'PT Pisah Jasa Rembes Sejahtera',
            'client_type' => 'IMPORTIR_UMUM',
        ]);

        // 1. Buat invoice gabungan (JASA + REMBES) tanpa input satuan
        $this->post(route('finance.invoices.store'), [
            'client_id' => $client->id,
            'invoice_type' => 'GABUNGAN',
            'tanggal' => now()->format('Y-m-d'),
            'jatuh_tempo' => now()->addDays(14)->format('Y-m-d'),
            'items' => [
                [
                    'description' => 'Jasa Customs Clearance PIB',
                    'line_kind' => 'JASA',
                    'qty' => 1,
                    'unit_price_idr' => 2000000,
                ],
                [
                    'description' => 'Bea Masuk & PDRI Talangan',
                    'line_kind' => 'REMBES',
                    'qty' => 1,
                    'unit_price_idr' => 5000000,
                ],
            ],
        ])->assertStatus(302);

        $invoice = ClientInvoice::with('lines')->where('client_id', $client->id)->firstOrFail();

        // Preview gabungan (/print/invoices/{id}) menampilkan tombol Edit Invoice + Download Invoice Jasa + Download Invoice Rembes
        $previewAll = $this->get(route('pdf.invoice', $invoice->id))->assertOk();
        $previewAll->assertSee('Edit Invoice');
        $previewAll->assertSee('Download Invoice Jasa');
        $previewAll->assertSee('Download Debit Note (Rembes)');
        $previewAll->assertSee('Jasa Customs Clearance PIB');
        $previewAll->assertSee('Bea Masuk &amp; PDRI Talangan', false);
        $previewAll->assertDontSee('Shipment');

        // 2. Download / Preview khusus INVOICE JASA (?scope=jasa)
        $jasaHtml = $this->get(route('pdf.invoice', [$invoice->id, 'scope' => 'jasa']))->assertOk();
        $jasaHtml->assertSee('Invoice Jasa ' . $invoice->invoice_no);
        $jasaHtml->assertSee('Jasa Customs Clearance PIB');
        $jasaHtml->assertDontSee('Bea Masuk &amp; PDRI Talangan', false);
        $jasaHtml->assertSee('2,000,000.00');
        $jasaHtml->assertSee('22,000.00');
        $jasaHtml->assertSee('2,022,000.00');

        $jasaPdf = $this->get(route('pdf.invoice', [$invoice->id, 'scope' => 'jasa', 'download' => 1]))->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $jasaPdf->headers->get('content-type'));
        $this->assertStringContainsString('INVOICE-JASA-', (string) $jasaPdf->headers->get('content-disposition'));
        $this->assertStringStartsWith('%PDF-', (string) $jasaPdf->getContent());

        // 3. Download / Preview khusus DEBIT NOTE / REMBES (?scope=rembes) -> TANPA PPN, tanpa kolom Taxes / baris Untaxed Amount
        $rembesHtml = $this->get(route('pdf.invoice', [$invoice->id, 'scope' => 'rembes']))->assertOk();
        $rembesHtml->assertSee('Debit Note ' . $invoice->invoice_no);
        $rembesHtml->assertSee('Bea Masuk &amp; PDRI Talangan', false);
        $rembesHtml->assertDontSee('Jasa Customs Clearance PIB');
        $rembesHtml->assertSee('5,000,000.00');
        $rembesClean = preg_replace('/data:image\/[^"]+/', '', (string) $rembesHtml->getContent());
        $this->assertStringNotContainsString('<th>Taxes</th>', $rembesClean);
        $this->assertStringNotContainsString('>Taxes<', $rembesClean);
        $this->assertStringNotContainsString('Untaxed Amount', $rembesClean);
        $this->assertStringNotContainsString('PPN', $rembesClean);

        $rembesPdf = $this->get(route('pdf.invoice', [$invoice->id, 'scope' => 'rembes', 'download' => 1]))->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $rembesPdf->headers->get('content-type'));
        $this->assertStringContainsString('DEBIT-NOTE-', (string) $rembesPdf->headers->get('content-disposition'));
        $this->assertStringStartsWith('%PDF-', (string) $rembesPdf->getContent());

        // 4. Invoice khusus JASA saja harus menolak ?scope=rembes dengan redirect + pesan error
        $this->post(route('finance.invoices.store'), [
            'client_id' => $client->id,
            'invoice_type' => 'JASA',
            'tanggal' => now()->format('Y-m-d'),
            'jatuh_tempo' => now()->addDays(14)->format('Y-m-d'),
            'items' => [
                [
                    'description' => 'Jasa Handling Tunggal',
                    'line_kind' => 'JASA',
                    'qty' => 1,
                    'unit_price_idr' => 1000000,
                ],
            ],
        ])->assertStatus(302);

        $jasaOnly = ClientInvoice::where('client_id', $client->id)->where('invoice_type', 'JASA')->firstOrFail();
        $this->get(route('pdf.invoice', [$jasaOnly->id, 'scope' => 'rembes']))
            ->assertRedirect(route('finance.invoices.show', $jasaOnly->id))
            ->assertSessionHas('error');

        // 5. Standalone Invoice bertipe REMBES harus 0 PPN, 0 PPh, & PDF tanpa Taxes / Untaxed Amount
        $this->post(route('finance.invoices.store'), [
            'client_id' => $client->id,
            'invoice_type' => 'REMBES',
            'pph_type' => 'PPH_23',
            'tanggal' => now()->format('Y-m-d'),
            'jatuh_tempo' => now()->addDays(14)->format('Y-m-d'),
            'items' => [
                [
                    'description' => 'Penebusan DO Pelayaran Cost-to-Cost',
                    'line_kind' => 'JASA', // Diabaikan saat invoice_type=REMBES
                    'qty' => 1,
                    'unit_price_idr' => 3000000,
                ],
            ],
        ])->assertStatus(302);

        $rembesOnly = ClientInvoice::where('client_id', $client->id)->where('invoice_type', 'REMBES')->firstOrFail();
        $this->assertEqualsWithDelta(0.0, (float) $rembesOnly->ppn_jasa_idr, 0.01);
        $this->assertEqualsWithDelta(0.0, (float) $rembesOnly->ppn_rate_pct, 0.01);
        $this->assertEqualsWithDelta(0.0, (float) $rembesOnly->pph_amount_idr, 0.01);
        $this->assertEqualsWithDelta(3000000.0, (float) $rembesOnly->total_tagihan_idr, 0.01);

        $this->get(route('finance.invoices.show', $rembesOnly->id))
            ->assertOk()
            ->assertSee('Tanpa PPN (Rembes)');

        $rembesOnlyPdfHtml = $this->get(route('pdf.invoice', $rembesOnly->id))->assertOk();
        $rembesOnlyPdfHtml->assertSee('Debit Note ' . $rembesOnly->invoice_no);
        $rembesOnlyPdfHtml->assertSee('Rp 3,000,000.00');
        $rembesOnlyClean = preg_replace('/data:image\/[^"]+/', '', (string) $rembesOnlyPdfHtml->getContent());
        $this->assertStringNotContainsString('>Taxes<', $rembesOnlyClean);
        $this->assertStringNotContainsString('Untaxed Amount', $rembesOnlyClean);
        $this->assertStringNotContainsString('PPN', $rembesOnlyClean);
    }

    public function test_enforces_one_invoice_per_project_and_shares_single_number_for_jasa_and_debit_note(): void
    {
        $admin = User::where('email', 'admin@agungtrans.co.id')->firstOrFail();
        $this->actingAs($admin);

        $client = Client::create([
            'code' => 'CL-1INV-01',
            'name' => 'PT Satu Nomor Invoice Indonesia',
            'client_type' => 'IMPORTIR_UMUM',
        ]);

        $shipment = Shipment::create([
            'project_no' => 'SHP-ONE-INV-01',
            'client_id' => $client->id,
            'jenis_layanan' => 'IMPORT_BC20',
            'nomor_bl_awb' => 'BL-ONE-INV-01',
            'doc_review_status' => 'APPROVED',
            'status_tahap' => 'BILLING_ISSUED',
            'created_by_user_id' => $admin->id,
        ]);

        // 1. Buat invoice pertama untuk proyek (berisi Jasa & Rembes -> otomatis GABUNGAN, 1 nomor invoice)
        $this->post(route('finance.invoices.store'), [
            'shipment_id' => $shipment->id,
            'client_id' => $client->id,
            'invoice_type' => 'JASA',
            'tanggal' => now()->format('Y-m-d'),
            'jatuh_tempo' => now()->addDays(14)->format('Y-m-d'),
            'items' => [
                [
                    'description' => 'Jasa Handling Customs PIB',
                    'line_kind' => 'JASA',
                    'qty' => 1,
                    'unit_price_idr' => 2000000,
                ],
                [
                    'description' => 'Talangan Bea Masuk & PDRI',
                    'line_kind' => 'REMBES',
                    'qty' => 1,
                    'unit_price_idr' => 6000000,
                ],
            ],
        ])->assertRedirect();

        $primaryInv = ClientInvoice::where('shipment_id', $shipment->id)->firstOrFail();
        $this->assertSame(ClientInvoice::TYPE_GABUNGAN, $primaryInv->invoice_type);

        // 2. Jasa & Debit Note Rembes memakai 1 NOMOR INVOICE yang sama
        $jasaView = $this->get(route('pdf.invoice', [$primaryInv->id, 'scope' => 'jasa']))->assertOk();
        $jasaView->assertSee('Invoice Jasa ' . $primaryInv->invoice_no);
        $jasaView->assertSee('Payment Communication: <strong>' . $primaryInv->invoice_no . '</strong>', false);
        $jasaView->assertSee('22,000.00'); // PPN 1.1% atas Jasa 2jt

        $dnView = $this->get(route('pdf.invoice', [$primaryInv->id, 'scope' => 'rembes']))->assertOk();
        $dnView->assertSee('Debit Note ' . $primaryInv->invoice_no);
        $dnView->assertSee('Debit Note Date');
        $dnView->assertSee('Payment Communication: <strong>' . $primaryInv->invoice_no . '</strong>', false);
        $dnView->assertSee('Rp 6,000,000.00');

        // Portal klien juga mendukung unduh Invoice Jasa & Debit Note dengan nomor invoice yang sama
        $portalToken = $shipment->generatePortalToken(7);
        $portalRes = $this->get(route('portal.track', $portalToken))->assertOk();
        $portalRes->assertSee($primaryInv->invoice_no);
        $portalRes->assertSee('Invoice Jasa');
        $portalRes->assertSee('Debit Note');

        $portalDnPdf = $this->get(route('portal.invoice-pdf', [
            'token' => $portalToken,
            'invoiceId' => $primaryInv->id,
            'scope' => 'rembes',
            'download' => 1,
        ]))->assertOk();
        $this->assertStringContainsString('DEBIT-NOTE-', (string) $portalDnPdf->headers->get('content-disposition'));

        // 3. Tolak pembuatan invoice kedua untuk proyek yang sama (HTML form, JSON, & MCP)
        $this->post(route('finance.invoices.store'), [
            'shipment_id' => $shipment->id,
            'client_id' => $client->id,
            'invoice_type' => 'REMBES',
            'tanggal' => now()->format('Y-m-d'),
            'jatuh_tempo' => now()->addDays(14)->format('Y-m-d'),
            'items' => [
                ['description' => 'Rembes Tambahan', 'line_kind' => 'REMBES', 'qty' => 1, 'unit_price_idr' => 500000],
            ],
        ])->assertRedirect()->assertSessionHas('error');

        $this->postJson(route('finance.invoices.store'), [
            'shipment_id' => $shipment->id,
            'client_id' => $client->id,
            'invoice_type' => 'REMBES',
            'tanggal' => now()->format('Y-m-d'),
            'jatuh_tempo' => now()->addDays(14)->format('Y-m-d'),
            'items' => [
                ['description' => 'Rembes Tambahan JSON', 'line_kind' => 'REMBES', 'qty' => 1, 'unit_price_idr' => 500000],
            ],
        ])->assertStatus(422);

        $this->assertSame(1, ClientInvoice::where('shipment_id', $shipment->id)->count());

        // 4. Mengedit invoice lain agar menautkan shipment_id yang sudah berinvoice juga harus ditolak
        $this->post(route('finance.invoices.store'), [
            'client_id' => $client->id,
            'invoice_type' => 'JASA',
            'tanggal' => now()->format('Y-m-d'),
            'jatuh_tempo' => now()->addDays(14)->format('Y-m-d'),
            'items' => [
                ['description' => 'Standalone Sementara', 'line_kind' => 'JASA', 'qty' => 1, 'unit_price_idr' => 1000000],
            ],
        ])->assertRedirect();
        $standaloneInv = ClientInvoice::whereNull('shipment_id')->where('client_id', $client->id)->firstOrFail();

        $this->putJson(route('finance.invoices.update', $standaloneInv->id), [
            'shipment_id' => $shipment->id,
            'client_id' => $client->id,
            'invoice_type' => 'JASA',
            'tanggal' => now()->format('Y-m-d'),
            'jatuh_tempo' => now()->addDays(14)->format('Y-m-d'),
            'items' => [
                ['description' => 'Pindah Ke Project Sudah Ada Invoice', 'line_kind' => 'JASA', 'qty' => 1, 'unit_price_idr' => 1000000],
            ],
        ])->assertStatus(422);

        // 5. MCP tool create untuk project yang sudah punya invoice ditolak
        $token = McpCredential::generateToken($admin, 'One Project One Inv MCP', ['*'])['token'];
        $this->withToken($token)->postJson('/api/mcp/execute', [
            'jsonrpc' => '2.0',
            'id' => 901,
            'method' => 'tools/call',
            'params' => [
                'name' => 'finance_manage_invoice',
                'arguments' => [
                    'action' => 'create',
                    'shipment_id' => $shipment->id,
                    'invoice_type' => 'REMBES',
                    'items' => [['description' => 'Duplicate MCP', 'line_kind' => 'REMBES', 'qty' => 1, 'unit_price_idr' => 100000]],
                ],
            ],
        ])->assertOk()
            ->assertJsonPath('result.structured_data.success', false)
            ->assertJsonPath('result.structured_data.existing_invoice.invoice_no', $primaryInv->invoice_no);

        // 6. Akses create?create_from_project mengarahkan ke edit (saat belum bayar) atau show (saat sudah lunas)
        $this->get(route('finance.invoices.create', ['create_from_project' => $shipment->id]))
            ->assertRedirect(route('finance.invoices.edit', $primaryInv->id));

        $this->post(route('finance.invoices.pay', $primaryInv->id), [
            'payment_date' => now()->format('Y-m-d'),
            'payment_method' => 'Bank Transfer BCA',
        ])->assertRedirect();

        $this->get(route('finance.invoices.create', ['create_from_project' => $shipment->id]))
            ->assertRedirect(route('finance.invoices.show', $primaryInv->id));

        // 7. Setelah invoice induk di-VOID, proyek boleh membuat invoice pengganti baru
        $primaryInv->update(['status' => ClientInvoice::STATUS_VOID, 'sisa_tagihan_idr' => 0]);

        $this->post(route('finance.invoices.store'), [
            'shipment_id' => $shipment->id,
            'client_id' => $client->id,
            'invoice_type' => 'GABUNGAN',
            'tanggal' => now()->format('Y-m-d'),
            'jatuh_tempo' => now()->addDays(14)->format('Y-m-d'),
            'items' => [
                ['description' => 'Invoice Pengganti Baru', 'line_kind' => 'JASA', 'qty' => 1, 'unit_price_idr' => 1500000],
            ],
        ])->assertRedirect();

        $replacement = ClientInvoice::findActivePrimaryForShipment($shipment->id);
        $this->assertNotNull($replacement);
        $this->assertNotSame($primaryInv->id, $replacement->id);
    }
}

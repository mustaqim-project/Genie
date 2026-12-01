<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\ClientInvoice;
use App\Models\Quotation;
use App\Models\SalesOrder;
use App\Models\User;
use App\Services\Crm\EnterpriseCrmService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EnterpriseCrmTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->admin = User::where('email', 'admin@agungtrans.co.id')->firstOrFail();
    }

    public function test_crm_dashboard_loads_with_pipeline_analytics_and_clv(): void
    {
        $response = $this->actingAs($this->admin)->get(route('crm.index'));

        $response->assertStatus(200);
        $response->assertViewHas(['pipelineAnalytics', 'topClientsClv']);
        $response->assertSee('Nilai Pipeline Penawaran');
        $response->assertSee('Quotation Win Rate');
    }

    public function test_crm_client_search_filter_clv_and_streaming_export(): void
    {
        $client = Client::create([
            'code' => 'CLI-ENT-999',
            'name' => 'PT Samudera Global Cargo',
            'npwp' => '01.234.567.8-901.000',
            'latitude' => -6.1754,
            'longitude' => 106.8272,
            'surat_kuasa_expired_at' => now()->addMonths(6)->toDateString(),
            'is_active' => true,
        ]);

        ClientInvoice::create([
            'invoice_no' => 'INV-CRM-CLV-01',
            'client_id' => $client->id,
            'total_tagihan_idr' => 45000000,
            'sisa_tagihan_idr' => 0,
            'status' => 'PAID',
            'tanggal' => now()->toDateString(),
            'jatuh_tempo' => now()->addDays(30)->toDateString(),
        ]);

        Quotation::create([
            'quotation_no' => 'QUO-ENT-001',
            'client_id' => $client->id,
            'tanggal' => now()->toDateString(),
            'valid_until' => now()->addDays(14)->toDateString(),
            'pelabuhan_asal' => 'IDTPP',
            'pelabuhan_tujuan' => 'SGSIN',
            'rincian_biaya' => [['deskripsi' => 'Jasa PPJK & Freight', 'jumlah' => 30000000]],
            'subtotal_idr' => 30000000,
            'ppn_idr' => 0,
            'total_idr' => 30000000,
            'status' => 'ACCEPTED',
        ]);

        SalesOrder::create([
            'order_number' => 'SO-ENT-001',
            'client_id' => $client->id,
            'order_date' => now()->toDateString(),
            'total_amount_idr' => 30000000,
            'status' => 'CONFIRMED',
        ]);

        // Search filter
        $this->actingAs($this->admin)
            ->get(route('crm.index', ['search' => 'Samudera Global']))
            ->assertStatus(200)
            ->assertSee('PT Samudera Global Cargo');

        // Pipeline analytics & CLV
        $service = app(EnterpriseCrmService::class);
        $analytics = $service->getPipelineAnalytics();
        $this->assertGreaterThanOrEqual(30000000.0, $analytics['pipeline_value_idr']);
        $this->assertGreaterThanOrEqual(30000000.0, $analytics['confirmed_value_idr']);

        $topClv = $service->getTopClientsByClv(10);
        $found = $topClv->firstWhere('id', $client->id);
        $this->assertNotNull($found);
        $this->assertEquals(45000000.0, (float) $found->clv_idr);

        // Streaming CSV export
        $exportRes = $this->actingAs($this->admin)->get(route('crm.clients.export'));
        $exportRes->assertStatus(200);
        $this->assertStringContainsString('text/csv', $exportRes->headers->get('Content-Type'));

        // Quotations page optimized
        $this->actingAs($this->admin)->get(route('crm.quotations.index'))->assertStatus(200);
    }
}

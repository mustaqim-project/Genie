<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Quotation;
use App\Models\SalesOrder;
use App\Models\Shipment;
use App\Models\User;
use App\Services\Shipment\EnterpriseCoreService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EnterpriseCoreFlexibleWorkflowTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->admin = User::where('email', 'admin@agungtrans.co.id')->firstOrFail();
    }

    public function test_core_document_index_renders_simplified_toolbar_and_system_sources(): void
    {
        $this->actingAs($this->admin)
            ->get(route('core.document.index'))
            ->assertStatus(200)
            ->assertViewHas('systemSources')
            ->assertSee('Tarik Data Sistem')
            ->assertSee('Buka Proyek Baru');

        $this->actingAs($this->admin)
            ->getJson(route('core.document.system-sources'))
            ->assertStatus(200)
            ->assertJsonPath('status', 'success');
    }

    public function test_can_pull_data_from_sales_order_and_prevent_duplicate_bl(): void
    {
        $client = Client::create([
            'code' => 'CLI-FLX-01',
            'name' => 'PT Flexi Logistik',
            'surat_kuasa_expired_at' => now()->addMonths(6)->toDateString(),
            'is_active' => true,
        ]);

        $quo = Quotation::create([
            'quotation_no' => 'QUO-FLX-01',
            'client_id' => $client->id,
            'tanggal' => now()->toDateString(),
            'valid_until' => now()->addDays(14)->toDateString(),
            'pelabuhan_asal' => 'CNSHA',
            'pelabuhan_tujuan' => 'IDTPP',
            'rincian_biaya' => [['deskripsi' => 'Ocean Freight', 'jumlah' => 50000000]],
            'subtotal_idr' => 50000000,
            'ppn_idr' => 0,
            'total_idr' => 50000000,
            'status' => 'ACCEPTED',
        ]);

        $so = SalesOrder::create([
            'order_number' => 'SO-FLX-001',
            'quotation_id' => $quo->id,
            'client_id' => $client->id,
            'order_date' => now()->toDateString(),
            'total_amount_idr' => 50000000,
            'status' => 'CONFIRMED',
        ]);

        $res = $this->actingAs($this->admin)->post(route('core.document.create-from-source'), [
            'source_type' => 'sales_order',
            'source_id' => $so->id,
            'bl_number' => 'MAEU-FLX-9001',
            'type' => 'IMPORT',
        ]);

        $shipment = Shipment::where('nomor_bl_awb', 'MAEU-FLX-9001')->firstOrFail();
        $res->assertRedirect(route('core.document.show', $shipment->id));

        $this->assertEquals('CNSHA', $shipment->pelabuhan_muat);
        $this->assertEquals('IDTPP', $shipment->pelabuhan_bongkar);
        $this->assertEquals('CONVERTED_TO_SHIPMENT', $so->fresh()->status);
        $this->assertEquals($shipment->id, $so->fresh()->shipment_id);

        // Duplikasi B/L harus ditolak
        $dupRes = $this->actingAs($this->admin)->post(route('core.document.create-from-source'), [
            'source_type' => 'quotation',
            'source_id' => $quo->id,
            'bl_number' => 'MAEU-FLX-9001',
            'type' => 'IMPORT',
        ]);
        $dupRes->assertSessionHas('error');
    }

    public function test_risk_mitigation_blocks_critical_anomaly_and_allows_valid_advance(): void
    {
        $clientNoSk = Client::create([
            'code' => 'CLI-RISK-01',
            'name' => 'PT Tanpa Surat Kuasa',
            'is_active' => true,
        ]);

        $shipment = Shipment::create([
            'project_no' => 'PRJ-RISK-001',
            'client_id' => $clientNoSk->id,
            'jenis_layanan' => 'IMPORT_BC20',
            'nomor_bl_awb' => 'BL-RISK-001',
            'total_bruto' => 100,
            'total_netto' => 150, // Anomali Netto > Bruto
            'status_tahap' => 'P01_INTAKE',
        ]);

        $this->actingAs($this->admin)
            ->get(route('core.document.show', $shipment->id))
            ->assertStatus(200)
            ->assertViewHas('riskAssessment');

        // Diblokir tanpa override_reason
        $this->actingAs($this->admin)
            ->post(route('core.document.advance-stage', $shipment->id))
            ->assertSessionHas('error');
        $this->assertEquals('P01_INTAKE', $shipment->fresh()->status_tahap);

        // Perbaiki data sehingga risiko rendah -> bisa lanjut tahap berikutnya
        $clientNoSk->update(['surat_kuasa_expired_at' => now()->addMonths(6)->toDateString()]);
        $shipment->update(['total_bruto' => 200, 'total_netto' => 150]);

        $this->actingAs($this->admin)
            ->post(route('core.document.advance-stage', $shipment->id))
            ->assertSessionHas('success');
        $this->assertEquals('P02_DOCS_VERIFIED', $shipment->fresh()->status_tahap);
    }

    public function test_bc20_bc30_ceisa_sync_advances_shipment_waterflow_and_isolates_do_vs_export(): void
    {
        $client = Client::create([
            'code' => 'CLI-WF-01',
            'name' => 'PT Waterflow Nusantara',
            'surat_kuasa_expired_at' => now()->addYear()->toDateString(),
            'is_active' => true,
        ]);

        // 1. Impor BC 2.0: Sync dari CEISA -> BILLING_ISSUED -> TRAFFIC_SPPB, dan masuk antrean DO
        $bc20 = \App\Models\CeisaDocument::create([
            'nomor_aju' => '000020-WF-' . date('Ymd') . '-01',
            'jenis_dokumen' => '20',
            'status' => 'BILLING',
            'jalur' => 'HIJAU',
        ]);
        $impShipment = Shipment::create([
            'project_no' => 'PRJ-WF-IMP-01',
            'client_id' => $client->id,
            'jenis_layanan' => 'IMPORT_BC20',
            'nomor_bl_awb' => 'BL-WF-IMP-01',
            'ceisa_document_id' => $bc20->id,
            'status_tahap' => 'DRAFT_REVIEW',
        ]);

        $ceisaService = app(\App\Services\Ceisa\CeisaDocumentService::class);
        $ceisaService->syncLinkedShipmentStage($bc20);
        $this->assertSame('BILLING_ISSUED', $impShipment->fresh()->status_tahap);

        $bc20->update(['status' => 'SPPB']);
        $ceisaService->syncLinkedShipmentStage($bc20->fresh());
        $this->assertSame('TRAFFIC_SPPB', $impShipment->fresh()->status_tahap);
        $this->assertSame('HIJAU', $impShipment->fresh()->customs_channel);

        // 2. Ekspor BC 3.0: Sync status NPE -> NPE_ISSUED, tampil di Traffic & tidak muncul di antrean DO Impor
        $bc30 = \App\Models\CeisaDocument::create([
            'nomor_aju' => '000030-WF-' . date('Ymd') . '-02',
            'jenis_dokumen' => '30',
            'status' => 'BILLING',
        ]);
        $expShipment = Shipment::create([
            'project_no' => 'PRJ-WF-EXP-01',
            'client_id' => $client->id,
            'jenis_layanan' => 'EKSPORT_BC30',
            'nomor_bl_awb' => 'BL-WF-EXP-01',
            'ceisa_document_id' => $bc30->id,
            'status_tahap' => 'DRAFT_REVIEW',
        ]);

        $ceisaService->syncLinkedShipmentStage($bc30);
        $this->assertSame('BILLING_ISSUED', $expShipment->fresh()->status_tahap);

        // Antrean DO sekarang otomatis menampilkan baik PIB Impor maupun PEB Ekspor
        $this->actingAs($this->admin)
            ->get(route('core.do.index'))
            ->assertOk()
            ->assertSee('PRJ-WF-EXP-01');

        $this->actingAs($this->admin)
            ->get(route('core.do.index', ['jenis' => 'IMPORT']))
            ->assertOk()
            ->assertDontSee('PRJ-WF-EXP-01');

        // Antrean Traffic Ekspor langsung menerima EKSPORT_BC30 BILLING_ISSUED
        $this->actingAs($this->admin)
            ->get(route('core.traffic.index'))
            ->assertOk()
            ->assertSee('PRJ-WF-EXP-01');

        $bc30->update(['status' => 'NPE']);
        $ceisaService->syncLinkedShipmentStage($bc30->fresh());
        $this->assertSame('NPE_ISSUED', $expShipment->fresh()->status_tahap);

        // 3. Stage P01_INTAKE..P09_COMPLETED terpetakan dengan benar di Shipment::stage_index
        $pullShp = new Shipment(['status_tahap' => 'P06_CUSTOMS_CLEARANCE']);
        $this->assertSame(5, $pullShp->stage_index);

        // 4. Sidebar bersih: tidak ada submenu "Import Berkas & OCR" terpisah; tombol batch ada di Semua Proyek
        $this->actingAs($this->admin)
            ->get(route('core.document.index'))
            ->assertOk()
            ->assertDontSee('Import Berkas &amp; OCR')
            ->assertSee('Unggah Arsip Massal (ZIP)');
    }
}

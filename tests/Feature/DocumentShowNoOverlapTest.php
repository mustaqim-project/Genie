<?php

namespace Tests\Feature;

use App\Models\CeisaDocument;
use App\Models\Client;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Shipment;
use App\Models\ShipmentDocument;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class DocumentShowNoOverlapTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private Client $client;

    protected function setUp(): void
    {
        parent::setUp();

        $role = Role::firstOrCreate(
            ['code' => 'R-OWN'],
            ['name' => 'Business Owner', 'description' => 'Full Access']
        );

        $this->admin = User::factory()->create([
            'email' => 'no-overlap-admin@agungtrans.co.id',
            'is_active' => true,
        ]);
        $this->admin->roles()->syncWithoutDetaching([$role->id]);

        $this->client = Client::create([
            'code' => 'CL-NO-OVL',
            'name' => 'PT Klien Tanpa Tumpang Tindih',
            'client_type' => 'IMPORTIR_EKSPORTIR',
            'npwp' => '01.234.567.8-901.000',
            'nib' => '9120001234567',
            'email' => 'ops@klien-ovl.co.id',
        ]);
    }

    public function test_core_document_show_bc20_has_no_approve_buttons_and_no_bc20_overlap(): void
    {
        config(['ceisa.api.read_only' => false]);

        $shipment = Shipment::create([
            'project_no' => 'PRJ-IMP-NOOVL-01',
            'shipment_number' => 'SHP-IMP-NOOVL-01',
            'client_id' => $this->client->id,
            'type' => 'IMPORT',
            'jenis_layanan' => 'IMPORT_BC20',
            'status' => 'DOC_COLLECTING',
            'status_tahap' => 'P01_INTAKE',
            'nomor_bl_awb' => 'BL-NOOVL-20',
            'currency' => 'USD',
            'total_cif' => 12500,
            'total_bruto' => 500,
            'total_netto' => 450,
            'total_kemasan' => 10,
            'free_time_days' => 0,
        ]);

        ShipmentDocument::create([
            'shipment_id' => $shipment->id,
            'jenis_dokumen' => 'INVOICE',
            'status' => 'UPLOADED',
            'nama_file' => 'invoice-test.pdf',
            'file_path' => 'shipments/invoice-test.pdf',
        ]);

        $bc20 = CeisaDocument::create([
            'document_type' => 'BC20',
            'jenis_dokumen' => '20',
            'nomor_aju' => '00002001234520261211000001',
            'kode_kantor' => '040300',
            'status' => 'DRAFT',
            'kode_valuta' => 'USD',
            'nilai_cif' => 12500,
        ]);

        $shipment->update(['ceisa_document_id' => $bc20->id]);

        $response = $this->actingAs($this->admin)->get(route('core.document.show', $shipment->id));

        $response->assertStatus(200)
            // Tidak ada approve document di /core/document/{id}
            ->assertDontSee('Setujui Semua Berkas Sekaligus')
            ->assertDontSee('Verifikasi Tiga Berkas Utama')
            ->assertDontSee('Lolos Verifikasi')
            ->assertDontSee(route('core.document.verify-all', $shipment->id))
            ->assertDontSee('/verify-document/')
            // Tidak ada form/tab tumpang tindih dengan BC 2.0
            ->assertDontSee('Kirim Dokumen ke CEISA 4.0')
            ->assertDontSee('Tambah Item Manual')
            ->assertDontSee('Draf Pabean &amp; Log CEISA', false)
            ->assertDontSee('Lihat Tab HS Code')
            ->assertDontSee('Lihat Tab CEISA')
            // Tidak ada dummy fallback
            ->assertDontSee('MAERSK LINE INDONESIA')
            ->assertDontSee('1x40HC')
            // Menyediakan link langsung ke BC 2.0 sebagai single source of truth
            ->assertSee('Kelengkapan Berkas Pengapalan')
            ->assertSee('Berkas Proyek &amp; Lampiran', false)
            ->assertSee('DO Pelayaran &amp; Lapangan', false)
            ->assertSee(route('bc20.edit', $bc20->id))
            ->assertSee(route('bc20.show', $bc20->id))
            ->assertSee('BC 2.0 (PIB)');
    }

    public function test_core_document_show_bc30_links_to_bc30_without_overlap_or_approve_buttons(): void
    {
        config(['ceisa.api.read_only' => false]);

        $shipment = Shipment::create([
            'project_no' => 'PRJ-EXP-NOOVL-01',
            'shipment_number' => 'SHP-EXP-NOOVL-01',
            'client_id' => $this->client->id,
            'type' => 'EXPORT',
            'jenis_layanan' => 'EKSPORT_BC30',
            'status' => 'DOC_COLLECTING',
            'status_tahap' => 'P01_INTAKE',
            'nomor_bl_awb' => 'BL-NOOVL-30',
            'currency' => 'USD',
            'total_cif' => 25000,
            'total_bruto' => 1200,
            'total_netto' => 1100,
            'total_kemasan' => 20,
            'free_time_days' => 0,
        ]);

        ShipmentDocument::create([
            'shipment_id' => $shipment->id,
            'jenis_dokumen' => 'INVOICE',
            'status' => 'UPLOADED',
            'nama_file' => 'peb-invoice.pdf',
            'file_path' => 'shipments/peb-invoice.pdf',
        ]);

        $bc30 = CeisaDocument::create([
            'document_type' => 'BC30',
            'jenis_dokumen' => '30',
            'nomor_aju' => '00003001234520261211000001',
            'kode_kantor' => '040300',
            'status' => 'DRAFT',
            'kode_valuta' => 'USD',
            'nilai_fob' => 25000,
        ]);

        $shipment->update(['ceisa_document_id' => $bc30->id]);

        $response = $this->actingAs($this->admin)->get(route('core.document.show', $shipment->id));

        $response->assertStatus(200)
            ->assertDontSee('Setujui Semua Berkas Sekaligus')
            ->assertDontSee(route('core.document.verify-all', $shipment->id))
            ->assertDontSee('/verify-document/')
            ->assertDontSee('Kirim Dokumen ke CEISA 4.0')
            ->assertDontSee('Tambah Item Manual')
            ->assertSee(route('bc30.edit', $bc30->id))
            ->assertSee(route('bc30.show', $bc30->id))
            ->assertSee('BC 3.0 (PEB)')
            // Menu /core/document dinonaktifkan dari sidebar (tetap bisa diakses langsung)
            ->assertDontSee('title="Shipment Orders &amp; Customs Documentation"', false);

        // Rute /core/document sendiri tidak dihapus dan tetap aktif saat diakses langsung
        $this->actingAs($this->admin)->get(route('core.document.index'))->assertStatus(200);
    }
}

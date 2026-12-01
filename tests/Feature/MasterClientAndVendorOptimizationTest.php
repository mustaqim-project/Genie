<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Shipment;
use App\Models\ShippingVendor;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MasterClientAndVendorOptimizationTest extends TestCase
{
    use RefreshDatabase;

    private function makeUserWithPerms(string $roleCode, array $permCodes): User
    {
        $role = Role::firstOrCreate(
            ['code' => $roleCode],
            ['name' => $roleCode, 'description' => "Test {$roleCode}"]
        );

        $permIds = [];
        foreach ($permCodes as $code) {
            $perm = Permission::firstOrCreate(
                ['code' => $code],
                ['name' => $code, 'module' => 'Core']
            );
            $permIds[] = $perm->id;
        }
        $role->permissions()->syncWithoutDetaching($permIds);

        $user = User::factory()->create(['is_active' => true]);
        $user->roles()->sync([$role->id]);
        $user->load('roles.permissions');

        return $user;
    }

    public function test_master_vendor_pelayaran_vs_trucking_and_master_client_optimization(): void
    {
        Storage::fake('private');

        $admin = $this->makeUserWithPerms('R-MASTER-OPT', [
            'crm.view', 'crm.manage', 'do.view', 'do.manage', 'traffic.view', 'traffic.process',
        ]);

        // 1. Create Shipping Line Vendor & Trucking Vendor via VendorController
        $this->actingAs($admin)->post(route('vendors.store'), [
            'name' => 'PT Samudera Ocean Line',
            'vendor_type' => ShippingVendor::TYPE_SHIPPING_LINE,
            'pic_name' => 'Rina Kusuma',
            'pic_email' => 'do@oceanline.co.id',
            'pic_phone' => '081111111',
            'fleet_types' => 'FCL 20ft/40ft & Reefer',
            'service_area' => 'CNSHA - IDTPP',
            'npwp' => '01.111.222.3-404.000',
        ])->assertRedirect();

        $this->actingAs($admin)->post(route('vendors.store'), [
            'name' => 'PT Perkasa Trailer Nusantara',
            'vendor_type' => ShippingVendor::TYPE_TRUCKING,
            'pic_name' => 'Dedi Supriyadi',
            'pic_email' => 'dispatch@perkasatruck.co.id',
            'pic_phone' => '082222222',
            'fleet_types' => 'Trailer 40ft, Wingbox, CDD',
            'service_area' => 'Tanjung Priok - Cikarang - Karawang',
            'notes' => 'SLA Gate Out maksimal 4 jam setelah SPPB.',
        ])->assertRedirect();

        $shipVendor = ShippingVendor::where('name', 'PT Samudera Ocean Line')->firstOrFail();
        $truckVendor = ShippingVendor::where('name', 'PT Perkasa Trailer Nusantara')->firstOrFail();
        $this->assertStringStartsWith('SHP-VND-', $shipVendor->code);
        $this->assertStringStartsWith('TRK-VND-', $truckVendor->code);

        // Filter & Stats check
        $this->actingAs($admin)->get(route('vendors.index', ['vendor_type' => 'TRUCKING']))
            ->assertStatus(200)
            ->assertSee('PT Perkasa Trailer Nusantara')
            ->assertDontSee('PT Samudera Ocean Line');

        $this->actingAs($admin)->get(route('vendors.index', ['vendor_type' => 'SHIPPING_LINE']))
            ->assertStatus(200)
            ->assertSee('PT Samudera Ocean Line')
            ->assertDontSee('PT Perkasa Trailer Nusantara');

        // Edit & Show (including trucking assignment lookup) & Export CSV
        $this->actingAs($admin)->put(route('vendors.update', $truckVendor->id), [
            'name' => 'PT Perkasa Trailer Nusantara Tbk',
            'vendor_type' => 'TRUCKING',
            'fleet_types' => 'Trailer 20ft/40ft, Wingbox, Fuso',
            'service_area' => 'Jabodetabek & Jawa Barat',
            'is_active' => 1,
        ])->assertRedirect();
        $this->assertEquals('PT Perkasa Trailer Nusantara Tbk', $truckVendor->fresh()->name);

        $tmpClient = Client::create([
            'code' => 'CLI-TRK-01',
            'name' => 'PT Klien Uji Vendor',
            'is_active' => true,
        ]);

        Shipment::create([
            'project_no' => 'SHP-TRK-001',
            'client_id' => $tmpClient->id,
            'shipping_vendor_id' => $shipVendor->id,
            'nomor_bl_awb' => 'BL-TRK-001',
            'trucking_vendor_name' => 'PT Perkasa Trailer Nusantara Tbk',
            'jenis_layanan' => 'IMPORT_BC20',
            'status_tahap' => 'GATE_OUT',
            'created_by_user_id' => $admin->id,
        ]);

        $this->actingAs($admin)->get(route('vendors.show', $truckVendor->id))
            ->assertStatus(200)
            ->assertSee('SHP-TRK-001')
            ->assertSee('Vendor Pengiriman Truk');

        $this->actingAs($admin)->get(route('core.traffic.index'))
            ->assertStatus(200)
            ->assertViewHas('truckingVendors', fn ($tv) => $tv->contains('id', $truckVendor->id));

        $vendorCsv = $this->actingAs($admin)->get(route('vendors.export', ['vendor_type' => 'TRUCKING']));
        $vendorCsv->assertStatus(200);
        $this->assertStringContainsString('PT Perkasa Trailer Nusantara Tbk', $vendorCsv->streamedContent());

        // 2. Master Client create, filter, real field rendering, detail+legal, update, toggle status, export
        $this->actingAs($admin)->post(route('crm.clients.store'), [
            'name' => 'PT Sumber Makmur Abadi',
            'client_type' => 'IMPORTIR_PRODUSEN',
            'npwp' => '02.333.444.5-606.000',
            'nib' => '812000999888777',
            'pic_name' => 'Ibu Ratna',
            'phone' => '081399998888',
            'email' => 'import@sumbermakmur.co.id',
            'city' => 'Cikarang',
            'payment_terms_days' => 30,
            'surat_kuasa_expired_at' => now()->addMonths(8)->toDateString(),
        ])->assertRedirect();

        $client = Client::where('name', 'PT Sumber Makmur Abadi')->firstOrFail();
        $this->assertEquals('IMPORTIR_PRODUSEN', $client->client_type);
        $this->assertEquals(30, $client->payment_terms_days);

        // Verify fixed table fields & type filter render accurately
        $this->actingAs($admin)->get(route('crm.index', ['client_type' => 'IMPORTIR_PRODUSEN']))
            ->assertStatus(200)
            ->assertSee('Ibu Ratna')
            ->assertSee('Importir Produsen (API-P)')
            ->assertSee('Aktif (PPJK)')
            ->assertSee('Cikarang');

        // Upload legal file + JSON showClient returns it cleanly
        $this->actingAs($admin)->post(route('crm.clients.upload-legal', $client->id), [
            'doc_type' => 'SURAT_KUASA',
            'file' => UploadedFile::fake()->create('sk-ppjk.pdf', 50, 'application/pdf'),
        ])->assertRedirect();

        $detailJson = $this->actingAs($admin)->getJson(route('crm.clients.show', $client->id));
        $detailJson->assertStatus(200)
            ->assertJsonPath('data.client_type_label', 'Importir Produsen (API-P)');
        $this->assertCount(1, $detailJson->json('data.legal_files'));

        // Toggle inactive & confirm badge changes accurately in table
        $this->actingAs($admin)->patch(route('crm.clients.toggle-status', $client->id))->assertRedirect();
        $this->assertFalse($client->fresh()->is_active);
        $this->actingAs($admin)->get(route('crm.index', ['client_status' => 'inactive']))
            ->assertStatus(200)
            ->assertSee('PT Sumber Makmur Abadi')
            ->assertSee('Nonaktif');

        $clientCsv = $this->actingAs($admin)->get(route('crm.clients.export', ['client_type' => 'IMPORTIR_PRODUSEN', 'client_status' => 'inactive']));
        $clientCsv->assertStatus(200);
        $this->assertStringContainsString('PT Sumber Makmur Abadi', $clientCsv->streamedContent());
        $this->assertStringContainsString('Cikarang', $clientCsv->streamedContent());
    }

    public function test_do_and_traffic_roles_see_vendor_menu_and_can_create_shipping_and_trucking_vendors(): void
    {
        $doUser = $this->makeUserWithPerms('R-DO-TEST', ['do.view', 'do.manage']);
        $trfUser = $this->makeUserWithPerms('R-TRF-TEST', ['traffic.view', 'traffic.process']);

        $this->actingAs($doUser)->get(route('vendors.index'))
            ->assertStatus(200)
            ->assertSee('Vendor Pelayaran &amp; Truk', false)
            ->assertSee('+ Vendor Pelayaran')
            ->assertSee('+ Vendor Truk');

        $this->actingAs($doUser)->post(route('vendors.store'), [
            'name' => 'PT Pelayaran Nusantara DO',
            'vendor_type' => ShippingVendor::TYPE_SHIPPING_LINE,
        ])->assertRedirect();

        $this->actingAs($trfUser)->get(route('vendors.index'))
            ->assertStatus(200)
            ->assertSee('Vendor Pelayaran &amp; Truk', false);

        $this->actingAs($trfUser)->post(route('vendors.store'), [
            'name' => 'PT Angkutan Truk Traffic',
            'vendor_type' => ShippingVendor::TYPE_TRUCKING,
        ])->assertRedirect();

        $this->assertDatabaseHas('shipping_vendors', [
            'name' => 'PT Pelayaran Nusantara DO',
            'vendor_type' => ShippingVendor::TYPE_SHIPPING_LINE,
        ]);
        $this->assertDatabaseHas('shipping_vendors', [
            'name' => 'PT Angkutan Truk Traffic',
            'vendor_type' => ShippingVendor::TYPE_TRUCKING,
        ]);
    }
}

<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\ClientWarehouse;
use App\Models\CrmContact;
use App\Models\Permission;
use App\Models\Quotation;
use App\Models\Role;
use App\Models\Shipment;
use App\Models\ShippingVendor;
use App\Models\User;
use App\Models\VendorRate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MasterCommercialCrudTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $fieldUser;

    protected function setUp(): void
    {
        parent::setUp();

        $admRole = Role::firstOrCreate(['code' => 'R-ADM'], ['name' => 'Admin Sistem']);
        $fldRole = Role::firstOrCreate(['code' => 'R-FLD'], ['name' => 'Staff Lapangan']);

        foreach (['crm.view', 'crm.manage', 'crm.deal', 'do.view', 'do.manage', 'setting.view', 'setting.manage'] as $code) {
            $perm = Permission::firstOrCreate(['code' => $code], ['name' => $code, 'module' => 'CRM']);
            $admRole->permissions()->syncWithoutDetaching([$perm->id]);
        }

        $this->admin = User::factory()->create(['is_active' => true]);
        $this->admin->roles()->sync([$admRole->id]);
        $this->admin->load('roles.permissions');

        $this->fieldUser = User::factory()->create(['is_active' => true]);
        $this->fieldUser->roles()->sync([$fldRole->id]);
        $this->fieldUser->load('roles.permissions');
    }

    public function test_client_soft_delete_dependency_guard_and_recycle_bin_restore(): void
    {
        $client = Client::create([
            'code' => 'CLI-TEST-01',
            'name' => 'PT Uji Komersial Nusantara',
            'is_active' => true,
            'surat_kuasa_expired_at' => now()->addDays(60),
        ]);

        // Idle client dapat di-soft delete lalu direstore dari Recycle Bin
        $this->actingAs($this->admin)
            ->deleteJson(route('crm.clients.destroy', $client->id), ['reason' => 'Duplikat'])
            ->assertOk();

        $this->assertSoftDeleted('clients', ['id' => $client->id]);

        $this->actingAs($this->admin)
            ->post(route('settings.recycle-bin.restore', ['entity' => 'client', 'id' => $client->id]))
            ->assertRedirect();

        $this->assertDatabaseHas('clients', ['id' => $client->id, 'deleted_at' => null]);

        // Client dengan shipment aktif tidak boleh dihapus
        Shipment::create([
            'project_no' => 'SHP-LOCK-01',
            'client_id' => $client->id,
            'nomor_bl_awb' => 'BL-LOCK-01',
            'eta_date' => now()->addDays(5),
            'current_stage' => 'P01_PROJECT_OPEN',
        ]);

        $this->actingAs($this->admin)
            ->deleteJson(route('crm.clients.destroy', $client->id))
            ->assertStatus(422);
    }

    public function test_crm_contact_and_client_warehouse_crud(): void
    {
        $client = Client::create(['code' => 'CLI-CW-01', 'name' => 'PT Gudang & Kontak', 'is_active' => true]);

        // Contact CRUD
        $resContact = $this->actingAs($this->admin)
            ->postJson(route('crm.clients.contacts.store', $client->id), [
                'name' => 'Budi Santoso',
                'position' => 'Purchasing Manager',
                'phone' => '081234567890',
                'email' => 'budi@gudangkontak.co.id',
                'is_primary' => true,
            ])
            ->assertOk();

        $contactId = $resContact->json('data.id');
        $this->assertNotNull($contactId);

        $this->actingAs($this->admin)
            ->putJson(route('crm.contacts.update', $contactId), [
                'name' => 'Budi Santoso SE',
                'position' => 'VP Procurement',
                'is_primary' => true,
            ])
            ->assertOk();

        $this->assertDatabaseHas('crm_contacts', ['id' => $contactId, 'name' => 'Budi Santoso SE']);

        $this->actingAs($this->admin)
            ->deleteJson(route('crm.contacts.destroy', $contactId))
            ->assertOk();
        $this->assertSoftDeleted('crm_contacts', ['id' => $contactId]);

        // Warehouse CRUD
        $resWh = $this->actingAs($this->admin)
            ->postJson(route('crm.clients.warehouses.store', $client->id), [
                'code' => 'WH-CKR',
                'name' => 'Gudang Cikarang',
                'address' => 'Jl. Jababeka Raya Blok A1',
                'city' => 'Bekasi',
                'is_default' => true,
            ])
            ->assertOk();

        $whId = $resWh->json('data.id');
        $this->actingAs($this->admin)
            ->putJson(route('crm.warehouses.update', $whId), [
                'name' => 'Gudang Cikarang Hub',
                'address' => 'Jl. Jababeka Raya Blok A1-A2',
                'city' => 'Bekasi',
                'is_default' => true,
            ])
            ->assertOk();

        $this->assertDatabaseHas('client_warehouses', ['id' => $whId, 'name' => 'Gudang Cikarang Hub']);

        $this->actingAs($this->admin)
            ->deleteJson(route('crm.warehouses.destroy', $whId))
            ->assertOk();
        $this->assertSoftDeleted('client_warehouses', ['id' => $whId]);
    }

    public function test_vendor_rate_crud_lookup_and_rbac_enforcement(): void
    {
        $vendor = ShippingVendor::create([
            'code' => 'VND-TRK-99',
            'vendor_type' => ShippingVendor::TYPE_TRUCKING,
            'name' => 'PT Truk Cepat Mandiri',
            'is_active' => true,
        ]);

        // Unauthorized user blocked (403)
        $this->actingAs($this->fieldUser)
            ->postJson(route('vendors.rates.store', $vendor->id), [
                'service_type' => 'TRUCKING',
                'unit' => 'CONTAINER',
                'currency' => 'IDR',
                'rate_amount' => 3000000,
            ])
            ->assertStatus(403);

        // Authorized user CRUD + lookup
        $resRate = $this->actingAs($this->admin)
            ->postJson(route('vendors.rates.store', $vendor->id), [
                'rate_code' => 'TRK-TPP-40',
                'service_type' => 'TRUCKING',
                'route_origin' => 'IDTPP',
                'route_destination' => 'Cikarang',
                'container_size' => '40FT',
                'unit' => 'CONTAINER',
                'currency' => 'IDR',
                'rate_amount' => 2750000,
            ])
            ->assertOk();

        $rateId = $resRate->json('data.id');

        $this->actingAs($this->admin)
            ->getJson(route('vendors.rates.lookup', ['q' => 'TRK-TPP']))
            ->assertOk()
            ->assertJsonFragment(['rate_code' => 'TRK-TPP-40']);

        $this->actingAs($this->admin)
            ->putJson(route('vendors.rates.update', $rateId), [
                'rate_code' => 'TRK-TPP-40',
                'service_type' => 'TRUCKING',
                'unit' => 'CONTAINER',
                'currency' => 'IDR',
                'rate_amount' => 2900000,
            ])
            ->assertOk();

        $this->assertDatabaseHas('vendor_rates', ['id' => $rateId, 'rate_amount' => 2900000]);

        $this->actingAs($this->admin)
            ->patchJson(route('vendors.rates.toggle', $rateId))
            ->assertOk()
            ->assertJson(['is_active' => false]);

        $this->actingAs($this->admin)
            ->deleteJson(route('vendors.rates.destroy', $rateId))
            ->assertOk();

        $this->assertSoftDeleted('vendor_rates', ['id' => $rateId]);

        // Quotation update & delete
        $client = Client::create([
            'code' => 'CLI-Q-01',
            'name' => 'PT Penawaran Jaya',
            'is_active' => true,
            'surat_kuasa_expired_at' => now()->addDays(90),
        ]);
        $quo = Quotation::create([
            'quotation_no' => 'QUO-TEST-001',
            'client_id' => $client->id,
            'tanggal' => now(),
            'valid_until' => now()->addDays(30),
            'pelabuhan_asal' => 'CNSHA',
            'pelabuhan_tujuan' => 'IDTPP',
            'rincian_biaya' => [],
            'subtotal_idr' => 10000000,
            'ppn_idr' => 110000,
            'total_idr' => 10110000,
            'status' => 'DRAFT',
        ]);

        $this->actingAs($this->admin)
            ->put(route('crm.quotations.update', $quo->id), [
                'origin_port' => 'CNSZX',
                'destination_port' => 'IDTPP',
                'total_estimate' => 12000000,
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('quotations', ['id' => $quo->id, 'pelabuhan_asal' => 'CNSZX']);

        $this->actingAs($this->admin)
            ->delete(route('crm.quotations.destroy', $quo->id))
            ->assertRedirect();

        $this->assertSoftDeleted('quotations', ['id' => $quo->id]);
    }
}

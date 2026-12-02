<?php

namespace Tests\Feature;

use App\Models\CeisaReference;
use App\Models\Permission;
use App\Models\Role;
use App\Models\StagePrerequisite;
use App\Models\User;
use Database\Seeders\CeisaReferenceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MasterCustomsWorkflowCrudTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $restrictedUser;

    protected function setUp(): void
    {
        parent::setUp();

        $admRole = Role::firstOrCreate(['code' => 'R-ADM-CUS'], ['name' => 'Customs Admin']);
        $fldRole = Role::firstOrCreate(['code' => 'R-FLD-CUS'], ['name' => 'Restricted']);

        foreach (['setting.view', 'setting.manage', 'document.view', 'document.edit', 'document.create'] as $code) {
            $perm = Permission::firstOrCreate(['code' => $code], ['name' => $code, 'module' => 'Customs']);
            $admRole->permissions()->syncWithoutDetaching([$perm->id]);
        }

        $this->admin = User::factory()->create(['is_active' => true]);
        $this->admin->roles()->sync([$admRole->id]);

        $this->restrictedUser = User::factory()->create(['is_active' => true]);
        $this->restrictedUser->roles()->sync([$fldRole->id]);
    }

    public function test_ceisa_reference_seeder_populates_dynamic_customs_categories_and_crud_works(): void
    {
        $this->seed(CeisaReferenceSeeder::class);

        $this->assertNotEmpty(CeisaReference::options('pelabuhan'));
        $this->assertNotEmpty(CeisaReference::options('incoterm'));
        $this->assertNotEmpty(CeisaReference::options('ukuran_kontainer'));
        $this->assertNotEmpty(CeisaReference::options('fasilitas_tarif'));
        $this->assertNotEmpty(CeisaReference::options('jalur'));
        $this->assertNotEmpty(CeisaReference::options('hold_type'));

        // Restricted role gets 403
        $this->actingAs($this->restrictedUser)
            ->postJson(route('config.references.store'), [
                'category' => 'pelabuhan',
                'code' => 'IDTST',
                'name' => 'Pelabuhan Test',
            ])
            ->assertStatus(403);

        // Admin CRUD
        $res = $this->actingAs($this->admin)
            ->postJson(route('config.references.store'), [
                'category' => 'pelabuhan',
                'code' => 'IDTST',
                'name' => 'Pelabuhan Uji Terpadu',
            ])
            ->assertOk();

        $refId = $res->json('data.id');
        $this->assertArrayHasKey('IDTST', CeisaReference::options('pelabuhan'));

        $this->actingAs($this->admin)
            ->putJson(route('config.references.update', $refId), [
                'category' => 'pelabuhan',
                'code' => 'IDTST',
                'name' => 'Pelabuhan Uji Terpadu Revisi',
            ])
            ->assertOk();

        $this->assertDatabaseHas('ceisa_references', ['id' => $refId, 'name' => 'Pelabuhan Uji Terpadu Revisi']);

        $this->actingAs($this->admin)
            ->patchJson(route('config.references.toggle', $refId))
            ->assertOk()
            ->assertJson(['is_active' => false]);

        $this->actingAs($this->admin)
            ->deleteJson(route('config.references.destroy', $refId))
            ->assertOk();

        $this->assertSoftDeleted('ceisa_references', ['id' => $refId]);

        // BC20 & BC30 create views render cleanly with DB references
        $this->actingAs($this->admin)->get(route('bc20.create'))->assertOk();
        $this->actingAs($this->admin)->get(route('bc30.create'))->assertOk();
    }

    public function test_stage_prerequisite_crud_and_soft_delete(): void
    {
        $res = $this->actingAs($this->admin)
            ->postJson(route('core.tracking.prerequisites.store'), [
                'stage_code' => 'P99_AUDIT',
                'stage_name' => 'Uji Prasyarat Tahap',
                'stage_number' => 12,
                'required_fields_csv' => 'nomor_bl_awb,kode_kantor',
                'required_documents_csv' => 'INVOICE,PACKING_LIST',
                'is_approval_required' => true,
                'approver_role' => 'R-DOC-SPV',
            ])
            ->assertOk();

        $preId = $res->json('data.id');
        $this->assertDatabaseHas('stage_prerequisites', ['id' => $preId, 'stage_code' => 'P99_AUDIT']);

        $this->actingAs($this->admin)
            ->putJson(route('core.tracking.prerequisites.update', $preId), [
                'stage_name' => 'Uji Prasyarat Tahap Revisi',
                'stage_number' => 12,
                'required_fields_csv' => 'nomor_bl_awb',
                'required_documents_csv' => 'INVOICE',
            ])
            ->assertOk();

        $this->assertDatabaseHas('stage_prerequisites', ['id' => $preId, 'stage_name' => 'Uji Prasyarat Tahap Revisi']);

        $this->actingAs($this->admin)
            ->deleteJson(route('core.tracking.prerequisites.destroy', $preId))
            ->assertOk();

        $this->assertSoftDeleted('stage_prerequisites', ['id' => $preId]);
    }
}

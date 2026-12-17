<?php

namespace Tests\Feature;

use App\Models\CeisaDocument;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\Ceisa\DocumentBC20Service;
use App\Services\Ceisa\DocumentBC30Service;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CeisaNomorAjuSequenceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'ceisa.company.default_kode_kantor' => '040300',
            'ceisa.company.id_perusahaan' => '012345',
            'ceisa.nomor_aju.continuous_start_date' => '20261218',
            'ceisa.nomor_aju.continuous_start_seq' => 1,
        ]);
    }

    public function test_daily_sequence_before_continuous_start_date_still_increments_per_day(): void
    {
        try {
            Carbon::setTestNow(Carbon::create(2026, 12, 17, 10, 0, 0, 'Asia/Jakarta'));

            $aju1 = DocumentBC20Service::generateNomorAju('040300');
            $aju2 = DocumentBC20Service::generateNomorAju('040300');
            $peb1 = DocumentBC30Service::generateNomorAju('040300');

            $this->assertSame('04032001234520261217000001', $aju1);
            $this->assertSame('04032001234520261217000002', $aju2);
            $this->assertSame('04033001234520261217000001', $peb1);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_bc20_continuous_sequence_starts_at_000001_on_2026_12_18_and_continues_across_dates_and_offices(): void
    {
        // Legacy doc before cutover + pulled Portal CEISA docs (prefix 0000 / AGO292)
        CeisaDocument::create([
            'nomor_aju' => '04032001234520261217000009',
            'jenis_dokumen' => '20',
            'kode_kantor' => '040300',
            'status' => 'SUBMITTED',
        ]);
        CeisaDocument::create([
            'nomor_aju' => '000020AGO29220261211001652',
            'jenis_dokumen' => '20',
            'kode_kantor' => '040300',
            'status' => 'DRAFT',
        ]);
        CeisaDocument::create([
            'nomor_aju' => '00002001234520261218001670',
            'jenis_dokumen' => '20',
            'kode_kantor' => '040300',
            'status' => 'DRAFT',
        ]);

        try {
            Carbon::setTestNow(Carbon::create(2026, 12, 18, 8, 30, 0, 'Asia/Jakarta'));
            $first = DocumentBC20Service::generateNomorAju('040300');
            $second = DocumentBC20Service::generateNomorAju('040300');

            $this->assertSame('04032001234520261218000001', $first);
            $this->assertSame('04032001234520261218000002', $second);

            // Different date & different customs office continues cleanly without resetting
            Carbon::setTestNow(Carbon::create(2026, 12, 19, 9, 15, 0, 'Asia/Jakarta'));
            $third = DocumentBC20Service::generateNomorAju('050100');
            $this->assertSame('05012001234520261219000003', $third);

            // Crossing into next year continues cleanly without resetting
            Carbon::setTestNow(Carbon::create(2027, 1, 2, 11, 0, 0, 'Asia/Jakarta'));
            $fourth = DocumentBC20Service::generateNomorAju('040300');
            $this->assertSame('04032001234520270102000004', $fourth);

            $seqRow = DB::table('ceisa_aju_sequences')->where('prefix', 'C2001234520261218')->first();
            $this->assertNotNull($seqRow);
            $this->assertLessThanOrEqual(20, strlen($seqRow->prefix));
            $this->assertSame(4, (int) $seqRow->last_seq);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_bc30_has_independent_continuous_sequence_starting_at_000001_from_2026_12_18(): void
    {
        try {
            Carbon::setTestNow(Carbon::create(2026, 12, 18, 8, 0, 0, 'Asia/Jakarta'));
            $pib1 = DocumentBC20Service::generateNomorAju('040300');
            $pib2 = DocumentBC20Service::generateNomorAju('040300');
            $peb1 = DocumentBC30Service::generateNomorAju('040300');

            $this->assertSame('04032001234520261218000001', $pib1);
            $this->assertSame('04032001234520261218000002', $pib2);
            $this->assertSame('04033001234520261218000001', $peb1);

            Carbon::setTestNow(Carbon::create(2026, 12, 19, 10, 0, 0, 'Asia/Jakarta'));
            $peb2 = DocumentBC30Service::generateNomorAju('050100');
            $this->assertSame('05013001234520261219000002', $peb2);

            $seqRow = DB::table('ceisa_aju_sequences')->where('prefix', 'C3001234520261218')->first();
            $this->assertNotNull($seqRow);
            $this->assertLessThanOrEqual(20, strlen($seqRow->prefix));
            $this->assertSame(2, (int) $seqRow->last_seq);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_preview_nomor_aju_and_create_pages_do_not_burn_sequence_numbers(): void
    {
        $this->seed();

        $perms = [];
        foreach (['document.view', 'document.create'] as $code) {
            $perms[] = Permission::firstOrCreate(['code' => $code], ['name' => $code, 'module' => 'core'])->id;
        }
        $role = Role::firstOrCreate(['code' => 'R-SUPER-ADMIN'], ['name' => 'Super Admin']);
        $role->permissions()->syncWithoutDetaching($perms);
        $user = User::factory()->create(['is_active' => true]);
        $user->roles()->sync([$role->id]);

        try {
            Carbon::setTestNow(Carbon::create(2026, 12, 18, 9, 0, 0, 'Asia/Jakarta'));

            $preview1 = DocumentBC20Service::previewNomorAju('040300');
            $preview2 = DocumentBC20Service::previewNomorAju('040300');
            $this->assertSame('04032001234520261218000001', $preview1);
            $this->assertSame('04032001234520261218000001', $preview2);

            $this->actingAs($user)
                ->get(route('bc20.create'))
                ->assertOk()
                ->assertSee('04032001234520261218000001');

            $this->actingAs($user)
                ->get(route('bc30.create'))
                ->assertOk()
                ->assertSee('04033001234520261218000001');

            $this->assertDatabaseMissing('ceisa_aju_sequences', ['prefix' => 'C2001234520261218']);
            $this->assertDatabaseMissing('ceisa_aju_sequences', ['prefix' => 'C3001234520261218']);

            // Actual generate still receives 000001 for both BC 2.0 and BC 3.0
            $this->assertSame('04032001234520261218000001', DocumentBC20Service::generateNomorAju('040300'));
            $this->assertSame('04033001234520261218000001', DocumentBC30Service::generateNomorAju('040300'));
        } finally {
            Carbon::setTestNow();
        }
    }
}

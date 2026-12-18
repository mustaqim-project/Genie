<?php

namespace Tests\Feature;

use App\Models\CeisaDocument;
use App\Models\CeisaReference;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\Ceisa\CustomsItemSanitizer;
use App\Services\Ceisa\DocumentBC20Service;
use App\Services\Ceisa\DocumentBC30Service;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CeisaSatuanCatalogCompletenessTest extends TestCase
{
    use RefreshDatabase;

    public function test_official_ceisa_satuan_catalog_and_cipl_options_cover_full_unece_rec20_list_including_rk(): void
    {
        $catalog = CeisaReference::defaultSatuanCatalog();
        $this->assertGreaterThanOrEqual(2000, count($catalog));

        $expectedCodes = [
            // Roll / Reel / Coil & Packaging (including RK - Roll Metric Measure)
            'RK', 'RO', 'RL', 'ROL', 'RLL', 'NRL', 'BG', 'BL', 'BE', 'CL', 'CS', 'CR', 'PL', 'SA', 'SH', 'ST', 'TU', 'VI',
            // Weight, Dimension, Volume
            'KGM', 'TNE', 'GRM', 'MGM', 'CTM', 'LBR', 'ONZ', 'MTR', 'CMT', 'MMT', 'INH', 'FOT', 'YRD',
            'MTK', 'MTQ', 'LTR', 'MLT', 'KLT', 'GLL', 'BBL', 'LPA',
            // Quantity
            'PCE', 'C62', 'H87', 'EA', 'NMB', 'SET', 'PR', 'NPR', 'DZN', 'GRO', 'MIL', 'T3', 'UN',
            // Energy, Paper, Time
            'KWH', 'MWH', 'RM', 'HUR', 'DAY',
        ];

        foreach ($expectedCodes as $code) {
            $this->assertArrayHasKey($code, $catalog, "Satuan CEISA {$code} wajib tersedia di defaultSatuanCatalog().");
            $this->assertMatchesRegularExpression('/^[A-Z0-9]+\s*-\s*.+/', $catalog[$code]);
        }

        $this->assertStringContainsString('Roll Metric Measure', $catalog['RK']);

        $options = CeisaReference::satuanOptionsWithCipl();
        $this->assertGreaterThanOrEqual(2000, count($options));
        $this->assertArrayHasKey('RK', $options);
        $this->assertStringContainsString('Roll Metric Measure', $options['RK']);
    }

    public function test_satuan_reference_migration_populates_and_preserves_custom_records_idempotently(): void
    {
        CeisaReference::updateOrCreate(
            ['category' => 'satuan', 'code' => 'RO'],
            [
                'name' => 'Roll Custom Admin',
                'version' => 'CUSTOM',
                'source' => 'MANUAL_ADMIN',
                'is_active' => true,
            ]
        );
        CeisaReference::where('category', 'satuan')->whereIn('code', ['RK', 'RL'])->forceDelete();

        $migration = require database_path('migrations/2026_12_18_000002_seed_full_unece_rec20_ceisa_satuan.php');
        $migration->up();
        $migration->up(); // Idempotent re-run check

        $totalSatuan = CeisaReference::where('category', 'satuan')->count();
        $this->assertGreaterThanOrEqual(2000, $totalSatuan);

        // Existing active admin-customized record must remain untouched
        $this->assertDatabaseHas('ceisa_references', [
            'category' => 'satuan',
            'code' => 'RO',
            'name' => 'Roll Custom Admin',
        ]);
        $this->assertDatabaseHas('ceisa_references', [
            'category' => 'satuan',
            'code' => 'RK',
            'is_active' => true,
        ]);
        $this->assertDatabaseHas('ceisa_references', [
            'category' => 'satuan',
            'code' => 'RL',
            'is_active' => true,
        ]);
    }

    public function test_bc20_and_bc30_edit_views_render_complete_searchable_ceisa_satuan_options_including_rk(): void
    {
        $pView = Permission::firstOrCreate(['code' => 'document.view'], ['name' => 'View Document', 'module' => 'core']);
        $pEdit = Permission::firstOrCreate(['code' => 'document.edit'], ['name' => 'Edit Document', 'module' => 'core']);
        $role = Role::firstOrCreate(['code' => 'R-DOC-EDITOR'], ['name' => 'Editor Dokumen']);
        $role->permissions()->syncWithoutDetaching([$pView->id, $pEdit->id]);

        $user = User::factory()->create(['is_active' => true]);
        $user->roles()->attach($role->id);

        $bc20Payload = DocumentBC20Service::buildPayload([
            'kode_kantor' => '040300',
            'supplier_nama' => 'SUPPLIER TEST',
            'supplier_negara' => 'CN',
            'nama_sarana_pengangkut' => 'MV SATUAN',
            'pelabuhan_muat' => 'CNSHA',
            'pelabuhan_bongkar' => 'IDTPP',
            'barang' => [
                ['hs_code' => '68071000', 'uraian' => 'MEMBRANE ROLL', 'satuan' => 'RK', 'fob' => 17800, 'netto' => 4400],
            ],
        ]);
        $doc20 = CeisaDocument::create([
            'nomor_aju' => $bc20Payload['nomorAju'],
            'jenis_dokumen' => '20',
            'kode_kantor' => '040300',
            'status' => 'DRAFT',
            'kode_valuta' => 'USD',
            'ndbm_kurs' => 16000,
            'total_nilai' => 17800,
            'total_nilai_idr' => 284800000,
            'raw_payload' => $bc20Payload,
        ]);

        $res20 = $this->actingAs($user)->get(route('bc20.edit', $doc20->id));
        $res20->assertOk();
        $res20->assertSee('id="bc20_brg_satuan"', false);
        foreach (['RK - Roll Metric Measure', 'RO - Roll (ROLL)', 'RL - Reel / Roll', 'ROL - Roll', 'NRL - Number of Rolls', 'MTK - Square Metre', 'KWH - Kilowatt Hour'] as $expectedText) {
            $res20->assertSee($expectedText);
        }

        $bc30Payload = DocumentBC30Service::buildPayload([
            'kode_kantor' => '040300',
            'buyer_nama' => 'BUYER TEST',
            'buyer_negara' => 'SG',
            'nama_sarana_pengangkut' => 'MV EXPORT',
            'pelabuhan_muat' => 'IDTPP',
            'pelabuhan_bongkar' => 'SGSIN',
            'barang' => [
                ['hs_code' => '15111000', 'uraian' => 'PALM OIL', 'satuan' => 'KGM', 'fob' => 10000, 'netto' => 1000],
            ],
        ]);
        $doc30 = CeisaDocument::create([
            'nomor_aju' => $bc30Payload['nomorAju'],
            'jenis_dokumen' => '30',
            'kode_kantor' => '040300',
            'status' => 'DRAFT',
            'kode_valuta' => 'USD',
            'ndbm_kurs' => 16000,
            'total_nilai' => 10000,
            'total_nilai_idr' => 160000000,
            'raw_payload' => $bc30Payload,
        ]);

        $res30 = $this->actingAs($user)->get(route('bc30.edit', $doc30->id));
        $res30->assertOk();
        $res30->assertSee('id="bc30_brg_satuan"', false);
        foreach (['RK - Roll Metric Measure', 'RO - Roll (ROLL)', 'RL - Reel / Roll', 'ROL - Roll', 'NRL - Number of Rolls', 'MTK - Square Metre', 'KWH - Kilowatt Hour'] as $expectedText) {
            $res30->assertSee($expectedText);
        }
    }

    public function test_customs_item_sanitizer_formats_expanded_satuan_labels_cleanly(): void
    {
        $this->assertSame('RK (Roll Metric Measure)', CustomsItemSanitizer::formatSatuanLabel('RK'));
        $this->assertSame('RL (Reel / Roll)', CustomsItemSanitizer::formatSatuanLabel('RL'));
        $this->assertSame('CL (Coil)', CustomsItemSanitizer::formatSatuanLabel('CL'));
        $this->assertSame('PCE (Piece)', CustomsItemSanitizer::formatSatuanLabel('PCE'));
        $this->assertSame('NRL (Number of Rolls)', CustomsItemSanitizer::formatSatuanLabel('NRL'));
    }
}

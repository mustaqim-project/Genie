<?php

namespace Tests\Feature;

use App\Models\Asset;
use App\Models\CalendarEvent;
use App\Models\Employee;
use App\Models\GoogleCalendarToken;
use App\Models\Project;
use App\Models\Todo;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class EnterpriseAssetsProjectsCalendarTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->admin = User::where('email', 'admin@agungtrans.co.id')->firstOrFail();
    }

    public function test_company_building_and_employee_assets_lifecycle_and_depreciation(): void
    {
        // 1. Daftarkan Aset Perusahaan (Bangunan)
        $this->actingAs($this->admin)->post(route('assets.store'), [
            'code' => 'AST-BLD-001',
            'name' => 'Gudang Logistik Tanjung Priok',
            'category' => 'BUILDING',
            'ownership_scope' => 'COMPANY_FACILITY',
            'serial_or_cert_no' => 'SHM-99881/JKT',
            'location' => 'Jakarta Utara',
            'purchase_value' => 2400000000,
            'purchase_date' => now()->subYear()->toDateString(),
            'useful_life_years' => 20,
            'salvage_value' => 0,
        ])->assertRedirect();

        $building = Asset::where('code', 'AST-BLD-001')->firstOrFail();
        $this->assertEquals('COMPANY_FACILITY', $building->ownership_scope);
        // Setelah 1 tahun dari 20 tahun masa manfaat, nilai buku ~ 2.280.000.000
        $this->assertLessThan(2400000000.0, $building->book_value);
        $this->assertGreaterThan(2000000000.0, $building->book_value);

        // 2. Daftarkan Aset Karyawan & Serah Terima
        $this->actingAs($this->admin)->post(route('assets.store'), [
            'code' => 'AST-IT-001',
            'name' => 'MacBook Pro M3',
            'category' => 'IT_EQUIPMENT',
            'ownership_scope' => 'EMPLOYEE_ASSIGNABLE',
            'purchase_value' => 25000000,
        ])->assertRedirect();

        $laptop = Asset::where('code', 'AST-IT-001')->firstOrFail();
        $emp = Employee::create([
            'nik' => 'EMP-AST-01',
            'full_name' => 'Andi Operasional',
            'position' => 'Staff IT',
            'team' => 'IT',
            'status' => 'ACTIVE',
        ]);

        $this->actingAs($this->admin)->post(route('assets.assign', $laptop->id), [
            'employee_id' => $emp->id,
        ])->assertRedirect();

        $this->assertEquals('ASSIGNED', $laptop->fresh()->status);

        $this->actingAs($this->admin)->post(route('assets.return', $laptop->id))->assertRedirect();
        $this->assertEquals('AVAILABLE', $laptop->fresh()->status);

        $this->actingAs($this->admin)->get(route('assets.index'))->assertStatus(200);
        $this->actingAs($this->admin)->get(route('assets.export'))->assertStatus(200);

        // 3. Simpan metode depresiasi + nilai residu dan jalankan depresiasi bulanan berjurnal 5-4100 / 1-2200
        $this->actingAs($this->admin)->post(route('assets.store'), [
            'code' => 'AST-VEH-01',
            'name' => 'Mobil Box Operasional',
            'category' => 'VEHICLE',
            'ownership_scope' => 'COMPANY_FACILITY',
            'purchase_value' => 300000000,
            'useful_life_years' => 5,
            'depreciation_method' => 'DECLINING_BALANCE',
            'salvage_value' => 30000000,
        ])->assertRedirect();

        $vehicle = Asset::where('code', 'AST-VEH-01')->firstOrFail();
        $this->assertSame('DECLINING_BALANCE', $vehicle->depreciation_method);
        $this->assertSame(30000000.0, (float) $vehicle->salvage_value);

        $periodYm = now()->format('Y-m');
        $this->actingAs($this->admin)->post(route('accounting.governance.depreciate'), [
            'period_ym' => $periodYm,
        ])->assertSessionHas('success');

        $depLog = \App\Models\AssetDepreciationLog::where('asset_id', $vehicle->id)
            ->where('period_ym', $periodYm)
            ->firstOrFail();
        // Declining balance: (2 / 5) / 12 * 300.000.000 = 10.000.000
        $this->assertEquals(10000000.0, (float) $depLog->depreciation_amount_idr);
        $journal = \App\Models\JournalEntry::with('lines')->findOrFail($depLog->journal_entry_id);
        $depExpCoaId = \App\Services\Accounting\AccountingService::getCoaId('5-4100');
        $accumCoaId = \App\Services\Accounting\AccountingService::getCoaId('1-2200');
        $this->assertTrue($journal->lines->contains(fn ($l) => $l->account_id === $depExpCoaId && (float) $l->debit === 10000000.0));
        $this->assertTrue($journal->lines->contains(fn ($l) => $l->account_id === $accumCoaId && (float) $l->credit === 10000000.0));
    }

    public function test_asset_revaluation_up_and_impairment_down_with_auto_journal_and_reversal(): void
    {
        $land = Asset::create([
            'code' => 'AST-LND-01',
            'name' => 'Tanah Pool Truk Marunda',
            'category' => 'LAND',
            'ownership_scope' => 'COMPANY_FACILITY',
            'purchase_value' => 1000000000,
            'purchase_date' => now()->subYear()->toDateString(),
            'status' => 'AVAILABLE',
        ]);

        // 1. Revaluasi NAIK melalui mode APPRAISAL (1.000.000.000 -> 1.250.000.000)
        $this->actingAs($this->admin)->post(route('accounting.governance.valuations.store'), [
            'asset_id' => $land->id,
            'valuation_date' => now()->toDateString(),
            'valuation_mode' => 'APPRAISAL',
            'amount_idr' => 1250000000,
            'reason' => 'Appraisal KJPP Pasar 2026',
            'appraisal_ref' => 'KJPP-2026-01',
        ])->assertSessionHas('success');

        $land->refresh();
        $this->assertEquals(1000000000.0, (float) $land->purchase_value);
        $this->assertEquals(250000000.0, (float) $land->valuation_adjustment_idr);
        $this->assertEquals(1250000000.0, $land->book_value);

        $upLog = \App\Models\AssetValuationLog::where('asset_id', $land->id)->where('direction', 'UP')->firstOrFail();
        $upJournal = \App\Models\JournalEntry::with('lines')->findOrFail($upLog->journal_entry_id);
        $landCoaId = \App\Services\Accounting\AccountingService::getCoaId('1-2120') ?? \App\Services\Accounting\AccountingService::getCoaId('1-2100');
        $surplusCoaId = \App\Services\Accounting\AccountingService::getCoaId('3-2200');
        $this->assertTrue($upJournal->lines->contains(fn ($l) => $l->account_id === $landCoaId && (float) $l->debit === 250000000.0));
        $this->assertTrue($upJournal->lines->contains(fn ($l) => $l->account_id === $surplusCoaId && (float) $l->credit === 250000000.0));

        // 2. Penurunan nilai (DOWN) melalui mode DELTA sebesar 100.000.000 -> Nilai Buku jadi 1.150.000.000
        $this->actingAs($this->admin)->post(route('accounting.governance.valuations.store'), [
            'asset_id' => $land->id,
            'valuation_date' => now()->toDateString(),
            'valuation_mode' => 'DELTA',
            'direction' => 'DOWN',
            'amount_idr' => 100000000,
            'reason' => 'Koreksi NJOP & akses jalan',
        ])->assertSessionHas('success');

        $land->refresh();
        $this->assertEquals(150000000.0, (float) $land->valuation_adjustment_idr);
        $this->assertEquals(1150000000.0, $land->book_value);

        $downLog = \App\Models\AssetValuationLog::where('asset_id', $land->id)->where('direction', 'DOWN')->firstOrFail();
        $downJournal = \App\Models\JournalEntry::with('lines')->findOrFail($downLog->journal_entry_id);
        $impairCoaId = \App\Services\Accounting\AccountingService::getCoaId('5-4200');
        $this->assertTrue($downJournal->lines->contains(fn ($l) => $l->account_id === $impairCoaId && (float) $l->debit === 100000000.0));
        $this->assertTrue($downJournal->lines->contains(fn ($l) => $l->account_id === $landCoaId && (float) $l->credit === 100000000.0));

        // 3. Penurunan melebihi nilai buku harus ditolak
        $this->actingAs($this->admin)->post(route('accounting.governance.valuations.store'), [
            'asset_id' => $land->id,
            'valuation_date' => now()->toDateString(),
            'valuation_mode' => 'DELTA',
            'direction' => 'DOWN',
            'amount_idr' => 2000000000,
            'reason' => 'Terlalu besar',
        ])->assertSessionHas('error');

        // 4. Reversal log penurunan nilai mengembalikan nilai buku ke 1.250.000.000 & buat jurnal REVERSAL
        $this->actingAs($this->admin)->post(route('accounting.governance.valuations.reverse', $downLog->id), [
            'reason' => 'Salah input nilai NJOP',
        ])->assertSessionHas('success');

        $this->assertSoftDeleted('asset_valuation_logs', ['id' => $downLog->id]);
        $this->assertEquals(1250000000.0, $land->fresh()->book_value);
        $this->assertTrue(\App\Models\JournalEntry::where('source_type', 'REVERSAL')->where('source_id', $downJournal->id)->exists());

        // 5. Render halaman /assets dan /accounting/governance & verifikasi guard RBAC (R-DOC ditolak 403)
        $this->actingAs($this->admin)->get(route('assets.index'))->assertOk()->assertSee('Revaluasi');
        $this->actingAs($this->admin)->get(route('accounting.governance.index'))->assertOk()->assertSee('KJPP-2026-01');

        $docRole = \App\Models\Role::where('code', 'R-DOC')->first();
        $docUser = User::factory()->create();
        $docUser->roles()->attach($docRole->id);
        $this->actingAs($docUser)->post(route('accounting.governance.valuations.store'), [
            'asset_id' => $land->id,
            'valuation_date' => now()->toDateString(),
            'valuation_mode' => 'DELTA',
            'direction' => 'UP',
            'amount_idr' => 1000000,
            'reason' => 'Unauthorized',
        ])->assertStatus(403);
    }

    public function test_enterprise_project_management_and_todo_progress_sync(): void
    {
        $this->actingAs($this->admin)->post(route('projects.store'), [
            'name' => 'Ekspansi Gudang Surabaya',
            'category' => 'EXPANSION',
            'priority' => 'HIGH',
            'budget_idr' => 500000000,
            'due_date' => now()->addMonths(2)->toDateString(),
        ])->assertRedirect();

        $project = Project::where('name', 'Ekspansi Gudang Surabaya')->firstOrFail();

        // Tambah 2 tugas ke proyek
        $this->actingAs($this->admin)->post(route('projects.tasks.store', $project->id), [
            'title' => 'Survey Lokasi Gudang',
            'priority' => 'HIGH',
        ]);
        $this->actingAs($this->admin)->post(route('projects.tasks.store', $project->id), [
            'title' => 'Izin Operasional Gudang',
            'priority' => 'MEDIUM',
        ]);

        $tasks = Todo::where('project_id', $project->id)->get();
        $this->assertCount(2, $tasks);

        // Selesaikan 1 dari 2 tugas -> progress harus otomatis 50%
        $this->actingAs($this->admin)->post(route('todos.status', $tasks->first()->id), [
            'status' => 'DONE',
        ]);

        $this->assertEquals(50, $project->fresh()->progress_pct);
        $this->actingAs($this->admin)->get(route('projects.index', ['project_id' => $project->id]))->assertStatus(200);
    }

    public function test_calendar_events_ics_export_and_google_calendar_sync(): void
    {
        $this->actingAs($this->admin)->post(route('calendar.store'), [
            'title' => 'Rapat Evaluasi Kuartal',
            'event_type' => 'MEETING',
            'location' => 'Ruang Rapat Utama',
            'start_at' => now()->addDay()->format('Y-m-d H:i:s'),
        ])->assertRedirect();

        $event = CalendarEvent::where('title', 'Rapat Evaluasi Kuartal')->firstOrFail();
        $this->assertStringContainsString('calendar.google.com/calendar/render', $event->google_calendar_template_url);

        // Export .ics
        $icsRes = $this->actingAs($this->admin)->get(route('calendar.ics'));
        $icsRes->assertStatus(200);
        $this->assertStringContainsString('BEGIN:VCALENDAR', $icsRes->getContent());
        $this->assertStringContainsString('Rapat Evaluasi Kuartal', $icsRes->getContent());

        // Simulasi Google Calendar Token & Sinkronisasi Dua Arah
        GoogleCalendarToken::create([
            'user_id' => $this->admin->id,
            'google_email' => 'admin@agungtrans.co.id',
            'access_token' => 'fake-access-token',
            'refresh_token' => 'fake-refresh-token',
            'token_expires_at' => now()->addHour(),
            'is_active' => true,
        ]);

        Http::fake([
            'https://www.googleapis.com/calendar/v3/calendars/*/events*' => function ($request) {
                if ($request->method() === 'POST') {
                    return Http::response(['id' => 'gcal-ev-101'], 200);
                }
                return Http::response([
                    'items' => [
                        [
                            'id' => 'gcal-pulled-202',
                            'summary' => 'Audit Eksternal Google Cal',
                            'start' => ['dateTime' => now()->addDays(2)->toRfc3339String()],
                            'end' => ['dateTime' => now()->addDays(2)->addHour()->toRfc3339String()],
                        ],
                    ],
                ], 200);
            },
        ]);

        $this->actingAs($this->admin)->post(route('calendar.google.sync'))->assertSessionHas('success');

        $this->assertEquals('SYNCED', $event->fresh()->sync_status);
        $this->assertEquals('gcal-ev-101', $event->fresh()->google_event_id);
        $this->assertDatabaseHas('calendar_events', [
            'user_id' => $this->admin->id,
            'google_event_id' => 'gcal-pulled-202',
            'title' => 'Audit Eksternal Google Cal',
        ]);
    }
}

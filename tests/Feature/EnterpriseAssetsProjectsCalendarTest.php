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

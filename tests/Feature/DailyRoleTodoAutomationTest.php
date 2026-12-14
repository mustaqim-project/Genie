<?php

namespace Tests\Feature;

use App\Mail\DailyRoleTodoMail;
use App\Models\Client;
use App\Models\ClientInvoice;
use App\Models\ErpNotification;
use App\Models\SalesVisit;
use App\Models\Shipment;
use App\Models\Todo;
use App\Models\User;
use App\Models\VendorBill;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class DailyRoleTodoAutomationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_daily_todo_command_generates_role_specific_tasks_for_finance_field_and_am(): void
    {
        Mail::fake();

        $client = Client::firstOrFail();
        $shipment = Shipment::withoutGlobalScopes()->firstOrFail();
        $financeUser = User::where('email', 'finance@agungtrans.co.id')->firstOrFail();
        $fieldUser = User::where('email', 'field.staff@agungtrans.co.id')->firstOrFail();
        $amUser = User::where('email', 'am@agungtrans.co.id')->firstOrFail();

        // 1. Data Finance: Invoice jatuh tempo hari ini & VendorBill hutang jatuh tempo besok
        ClientInvoice::create([
            'invoice_no' => 'INV-DUE-TODAY-001',
            'invoice_type' => ClientInvoice::TYPE_JASA,
            'shipment_id' => $shipment->id,
            'client_id' => $client->id,
            'tanggal' => now()->subDays(14),
            'jatuh_tempo' => now()->toDateString(),
            'total_tagihan_idr' => 15750000,
            'sisa_tagihan_idr' => 15750000,
            'status' => 'UNPAID',
        ]);

        VendorBill::create([
            'vendor_type' => 'SHIPPING_LINE',
            'shipment_id' => $shipment->id,
            'ref_no' => 'VB-DUE-TOMORROW-009',
            'amount' => 8400000,
            'due_date' => now()->addDay()->toDateString(),
            'status' => 'APPROVED',
        ]);

        // 2. Data Staff Lapangan: SPJM / Behandle TPS dijadwalkan hari ini
        $shipment->update([
            'spjm_received' => true,
            'status_tahap' => 'INSPECTION_CUSTOMS',
            'inspection_scheduled_at' => now(),
            'free_time_expired_at' => now()->addDay(),
        ]);

        // 3. Data Account Manager: Follow-up kunjungan lapangan & Surat Kuasa mendekati expired
        SalesVisit::create([
            'sales_user_id' => $amUser->id,
            'client_id' => $client->id,
            'check_in_time' => now()->subDay(),
            'latitude' => -6.2088,
            'longitude' => 106.8456,
            'result_status' => 'FOLLOW_UP_REQUIRED',
            'notes' => 'Klien minta follow up tarif pengiriman port-to-door',
        ]);
        $client->update(['surat_kuasa_expired_at' => now()->addDays(5)]);

        // Jalankan command automasi harian
        $this->artisan('todos:send-daily-briefing')
            ->assertExitCode(0);

        // Verifikasi R-FIN mendapatkan tagihan piutang & hutang vendor
        $finTodo = Todo::with('checklists')
            ->where('assigned_to_user_id', $financeUser->id)
            ->where('category', 'DAILY_BRIEFING')
            ->first();

        $this->assertNotNull($finTodo);
        $finTexts = $finTodo->checklists->pluck('item_text')->implode(' | ');
        $this->assertStringContainsString('INV-DUE-TODAY-001', $finTexts);
        $this->assertStringContainsString('VB-DUE-TOMORROW-009', $finTexts);

        // Verifikasi R-FLD mendapatkan agenda ke lapangan behandle TPS
        $fldTodo = Todo::with('checklists')
            ->where('assigned_to_user_id', $fieldUser->id)
            ->where('category', 'DAILY_BRIEFING')
            ->first();

        $this->assertNotNull($fldTodo);
        $this->assertStringContainsString('KE LAPANGAN: BEHANDLE TPS', $fldTodo->checklists->pluck('item_text')->implode(' | '));

        // Verifikasi R-AM mendapatkan follow-up kunjungan & perpanjangan Surat Kuasa PPJK
        $amTodo = Todo::with('checklists')
            ->where('assigned_to_user_id', $amUser->id)
            ->where('category', 'DAILY_BRIEFING')
            ->first();

        $this->assertNotNull($amTodo);
        $amTexts = $amTodo->checklists->pluck('item_text')->implode(' | ');
        $this->assertStringContainsString('FOLLOW UP KUNJUNGAN', $amTexts);
        $this->assertStringContainsString('PERPANJANG SURAT KUASA PPJK', $amTexts);

        // Verifikasi Email & In-App Notification terkirim per user aktif
        Mail::assertSent(DailyRoleTodoMail::class, function (DailyRoleTodoMail $mail) use ($financeUser) {
            return $mail->hasTo($financeUser->email);
        });
        Mail::assertSent(DailyRoleTodoMail::class, function (DailyRoleTodoMail $mail) use ($fieldUser) {
            return $mail->hasTo($fieldUser->email);
        });

        $this->assertDatabaseHas('erp_notifications', [
            'user_id' => $financeUser->id,
            'kind' => 'DAILY_TODO',
            'channel' => 'IN_APP',
        ]);
    }

    public function test_daily_briefing_is_idempotent_unless_forced(): void
    {
        Mail::fake();

        $this->artisan('todos:send-daily-briefing', ['--role' => 'R-FIN'])->assertExitCode(0);
        $initialEmails = Mail::sent(DailyRoleTodoMail::class)->count();
        $this->assertGreaterThanOrEqual(1, $initialEmails);

        // Jalankan ulang di hari yang sama tanpa --force -> harus dilewati (tidak kirim email duplikat)
        $this->artisan('todos:send-daily-briefing', ['--role' => 'R-FIN'])->assertExitCode(0);
        $this->assertSame($initialEmails, Mail::sent(DailyRoleTodoMail::class)->count());

        // Jalankan dengan --force -> kirim ulang
        $this->artisan('todos:send-daily-briefing', ['--role' => 'R-FIN', '--force' => true])->assertExitCode(0);
        $this->assertGreaterThan($initialEmails, Mail::sent(DailyRoleTodoMail::class)->count());
    }

    public function test_scheduler_registers_daily_0700_todo_briefing_and_ui_endpoints_work(): void
    {
        Mail::fake();

        Artisan::call('schedule:list');
        $scheduleOutput = preg_replace('/\s+/', ' ', (string) Artisan::output());
        $this->assertStringContainsString('todos:send-daily-briefing', $scheduleOutput);
        $this->assertStringContainsString('0 7 * * *', $scheduleOutput);

        // Staff non-admin tidak boleh trigger massal untuk semua role
        $fieldStaff = User::where('email', 'field.staff@agungtrans.co.id')->firstOrFail();
        $this->actingAs($fieldStaff)
            ->post(route('todos.trigger-daily-briefing'))
            ->assertStatus(403);

        // Admin boleh trigger briefing dari UI
        $admin = User::where('email', 'admin@agungtrans.co.id')->firstOrFail();
        $this->actingAs($admin)
            ->post(route('todos.trigger-daily-briefing'), ['force' => 1])
            ->assertRedirect()
            ->assertSessionHas('success');

        // Finance membuka dashboard & topbar notifikasi
        $finance = User::where('email', 'finance@agungtrans.co.id')->firstOrFail();
        $notif = ErpNotification::where('user_id', $finance->id)->where('kind', 'DAILY_TODO')->firstOrFail();

        $this->actingAs($finance)
            ->get(route('dashboard'))
            ->assertStatus(200)
            ->assertSee('To-Do List Kegiatan Hari Ini');

        $this->actingAs($finance)
            ->post(route('todos.notifications.read', $notif->id))
            ->assertRedirect();

        $this->assertNotNull($notif->fresh()->read_at);
    }

    public function test_customs_sla_deadline_and_director_role_and_universal_todo_menu_work(): void
    {
        Mail::fake();

        $dirRole = \App\Models\Role::firstOrCreate(
            ['code' => 'R-DIR'],
            ['name' => 'Pimpinan (direktur)', 'description' => 'Direktur']
        );
        $dirPerms = \App\Models\Permission::whereIn('code', [
            'dashboard.financial',
            'document.view',
            'document.approve',
            'finance.view',
            'do.view',
            'traffic.view',
            'accounting.view',
        ])->pluck('id')->all();
        $dirRole->permissions()->sync($dirPerms);

        $dirUser = User::create([
            'name' => 'Pak Renhard Direktur',
            'email' => 'renhard.dir@agungtrans.co.id',
            'password' => \Illuminate\Support\Facades\Hash::make('atrans2018'),
            'is_active' => true,
        ]);
        $dirUser->roles()->sync([$dirRole->id]);

        $docStaff = User::where('email', 'doc.staff@agungtrans.co.id')->firstOrFail();

        // Buat shipment Pabean DOC_COLLECTING yang sudah melewati batas SLA (updated 72 jam lalu)
        $shipment = Shipment::withoutGlobalScopes()->firstOrFail();
        $shipment->update([
            'status_tahap' => 'DOC_COLLECTING',
            'closed_at' => null,
        ]);
        \Illuminate\Support\Facades\DB::table('shipments')
            ->where('id', $shipment->id)
            ->update(['updated_at' => now()->subHours(72)]);

        $this->artisan('todos:send-daily-briefing', ['--force' => true])
            ->assertExitCode(0);

        $docTodo = Todo::with('checklists')
            ->where('assigned_to_user_id', $docStaff->id)
            ->where('category', 'DAILY_BRIEFING')
            ->firstOrFail();
        $this->assertStringContainsString('DEADLINE SLA TERLEWAT', $docTodo->checklists->pluck('item_text')->implode(' | '));

        $dirTodo = Todo::with('checklists')
            ->where('assigned_to_user_id', $dirUser->id)
            ->where('category', 'DAILY_BRIEFING')
            ->firstOrFail();
        $this->assertStringContainsString('DEADLINE SLA TERLEWAT', $dirTodo->checklists->pluck('item_text')->implode(' | '));

        // Pastikan R-DIR & semua role (termasuk R-FIN) bisa membuka menu To-Do List (/todos) dan melihat menu "To-Do List"
        $finance = User::where('email', 'finance@agungtrans.co.id')->firstOrFail();
        $this->actingAs($dirUser)->get(route('todos.index'))->assertStatus(200)->assertSee('To-Do List');
        $this->actingAs($finance)->get(route('todos.index'))->assertStatus(200)->assertSee('To-Do List');
    }

    public function test_daily_todo_tasks_are_assigned_by_user_permissions_regardless_of_custom_role_code(): void
    {
        Mail::fake();

        $customRole = \App\Models\Role::firstOrCreate(
            ['code' => 'R-CUSTOM-PERM'],
            ['name' => 'Custom Koordinator AR & Pabean', 'description' => 'Role kustom untuk uji permission-based To-Do']
        );
        $customPerms = \App\Models\Permission::whereIn('code', ['finance.invoice', 'document.approve'])
            ->pluck('id')
            ->all();
        $customRole->permissions()->sync($customPerms);

        $customUser = User::create([
            'name' => 'Custom Staff Permission',
            'email' => 'custom.perm@agungtrans.co.id',
            'password' => \Illuminate\Support\Facades\Hash::make('atrans2018'),
            'is_active' => true,
        ]);
        $customUser->roles()->sync([$customRole->id]);

        $client = Client::firstOrFail();
        $shipment = Shipment::withoutGlobalScopes()->firstOrFail();
        $shipment->update(['status_tahap' => 'DOC_READY', 'closed_at' => null]);

        ClientInvoice::create([
            'invoice_no' => 'INV-CUSTOM-PERM-01',
            'invoice_type' => ClientInvoice::TYPE_JASA,
            'shipment_id' => $shipment->id,
            'client_id' => $client->id,
            'tanggal' => now()->subDays(10),
            'jatuh_tempo' => now()->toDateString(),
            'total_tagihan_idr' => 9500000,
            'sisa_tagihan_idr' => 9500000,
            'status' => 'UNPAID',
        ]);

        $this->artisan('todos:send-daily-briefing', ['--user' => $customUser->email, '--force' => true])
            ->assertExitCode(0);

        $customTodo = Todo::with('checklists')
            ->where('assigned_to_user_id', $customUser->id)
            ->where('category', 'DAILY_BRIEFING')
            ->firstOrFail();

        $texts = $customTodo->checklists->pluck('item_text')->implode(' | ');
        // Mendapat tugas AR & Approval Pabean sesuai permission-nya, TIDAK mendapat tugas HR atau CS
        $this->assertStringContainsString('INV-CUSTOM-PERM-01', $texts);
        $this->assertStringContainsString('APPROVAL & KIRIM CEISA 4.0', $texts);
        $this->assertStringNotContainsString('APPROVE CUTI/IZIN', $texts);
        $this->assertStringNotContainsString('BALAS PESAN', $texts);
    }

    public function test_morning_0700_schedule_syncs_eta_before_todos_and_updates_eta_alerts(): void
    {
        Mail::fake();
        \Illuminate\Support\Facades\Cache::flush();
        \Illuminate\Support\Facades\Config::set('services.radar.ais_provider', 'openwaters');
        \Illuminate\Support\Facades\Http::fake([
            'ais.openwaters.io/v1/vessels*' => \Illuminate\Support\Facades\Http::response([
                'type' => 'FeatureCollection',
                'features' => [[
                    'type' => 'Feature',
                    'geometry' => ['type' => 'Point', 'coordinates' => [103.85, 1.26]],
                    'properties' => [
                        'mmsi' => 416036000,
                        'imo' => 9784128,
                        'name' => 'MV SYNC PAGI',
                        'flag' => 'TW',
                        'eta' => now()->utc()->addDay()->format('m-d H:i'),
                        'nav_status' => 0,
                        'sog' => 14.2,
                        'seen' => now()->toIso8601String(),
                    ],
                ]],
            ], 200),
            '*' => \Illuminate\Support\Facades\Http::response([], 200),
        ]);

        // 1. Pastikan 3 command 07:00 WIB terdaftar berurutan: tracking ETA -> CEISA released ETA -> daily To-Do briefing
        Artisan::call('schedule:list');
        $scheduleOutput = preg_replace('/\s+/', ' ', (string) Artisan::output());

        $posLiveEta = strpos($scheduleOutput, 'tracking:sync-live-eta');
        $posCeisaEta = strpos($scheduleOutput, 'ceisa:sync-released-eta');
        $posTodos = strpos($scheduleOutput, 'todos:send-daily-briefing');

        $this->assertNotFalse($posLiveEta);
        $this->assertNotFalse($posCeisaEta);
        $this->assertNotFalse($posTodos);
        $this->assertTrue($posLiveEta < $posCeisaEta && $posCeisaEta < $posTodos, 'Schedule order must sync ETA before sending daily To-Do briefing.');
        $this->assertMatchesRegularExpression('/0\s+7\s+\*\s+\*\s+\*.*tracking:sync-live-eta/', $scheduleOutput);
        $this->assertMatchesRegularExpression('/0\s+7\s+\*\s+\*\s+\*.*ceisa:sync-released-eta/', $scheduleOutput);
        $this->assertMatchesRegularExpression('/0\s+7\s+\*\s+\*\s+\*.*todos:send-daily-briefing/', $scheduleOutput);

        // 2. Pastikan shipment DO_RELEASED dengan ETA H-1 otomatis masuk ETA_ALERT_HIGH To-Do saat sinkronisasi 07:00
        $client = Client::firstOrFail();
        $shipment = Shipment::create([
            'project_no' => 'PRJ-0700-SYNC',
            'type' => 'IMPORT',
            'status_tahap' => 'DO_RELEASED',
            'client_id' => $client->id,
            'nama_kapal' => 'MV SYNC PAGI',
            'voyage_no' => 'V.070',
            'nomor_bl_awb' => 'BL-0700-SYNC',
            'eta_date' => now()->addDay()->setTime(10, 0),
        ]);

        $this->artisan('tracking:sync-live-eta', ['--shipment' => $shipment->id])
            ->assertExitCode(0);

        $doStaff = User::where('email', 'do.staff@agungtrans.co.id')->firstOrFail();
        $this->assertTrue(
            Todo::where('category', 'ETA_ALERT_HIGH')
                ->where('shipment_id', $shipment->id)
                ->where('assigned_to_user_id', $doStaff->id)
                ->exists(),
            'ETA sync must create HIGH ETA To-Do card for DO/Traffic staff.'
        );

        // 3. Tombol UI Sync ETA & Kirim Briefing 07:00 WIB berjalan mulus untuk admin
        $admin = User::where('email', 'admin@agungtrans.co.id')->firstOrFail();
        $this->actingAs($admin)
            ->post(route('todos.trigger-daily-briefing'), ['force' => 1, 'sync_eta' => 1])
            ->assertRedirect()
            ->assertSessionHas('success');
    }
}

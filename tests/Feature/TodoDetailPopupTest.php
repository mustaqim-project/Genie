<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Shipment;
use App\Models\Todo;
use App\Models\TodoChecklist;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TodoDetailPopupTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_todos_index_renders_clickable_cards_detail_popup_json_and_checklist_toggle_metadata(): void
    {
        $user = User::where('email', 'admin@agungtrans.co.id')->firstOrFail();
        $this->actingAs($user);

        $client = Client::create([
            'code' => 'CL-TODO-POP',
            'name' => 'PT Uji Popup Todo Sejahtera',
            'client_type' => 'IMPORTIR_UMUM',
        ]);

        $shipment = Shipment::create([
            'project_no' => 'SHP-TODO-POP-01',
            'client_id' => $client->id,
            'jenis_layanan' => 'IMPORT_BC20',
            'nomor_bl_awb' => 'BL-TODO-991',
            'nama_kapal' => 'MV POPUP GLORY',
            'voyage_no' => 'V.77',
            'eta_date' => now()->addDays(2),
            'created_by_user_id' => $user->id,
        ]);

        $todo = Todo::create([
            'title' => 'Tindak Lanjut DO & PIB <script>alert(1)</script>',
            'description' => "Baris pertama instruksi operasional lengkap.\nBaris kedua: pastikan validitas DO & SPPB sudah terverifikasi <script>alert(2)</script>.",
            'priority' => 'HIGH',
            'status' => 'TODO',
            'due_date' => now()->addDay(),
            'assigned_to_user_id' => $user->id,
            'created_by_user_id' => $user->id,
            'shipment_id' => $shipment->id,
            'category' => 'DO',
        ]);

        $chk1 = TodoChecklist::create([
            'todo_id' => $todo->id,
            'item_text' => 'Cek invoice pelayaran',
            'is_completed' => false,
        ]);
        $chk2 = TodoChecklist::create([
            'todo_id' => $todo->id,
            'item_text' => 'Upload Valid DO ke portal',
            'is_completed' => true,
            'completed_by_user_id' => $user->id,
            'completed_at' => now(),
        ]);

        $res = $this->get(route('todos.index', ['scope' => 'my_tasks']))->assertOk();

        // Card & Modal hooks exist
        $res->assertSee('data-todo-card="' . $todo->id . '"', false);
        $res->assertSee('handleTodoCardClick(event, \'' . $todo->id . '\')', false);
        $res->assertSee('data-checklist-id="' . $chk1->id . '"', false);
        $res->assertSee('id="modalTodoDetail"', false);
        $res->assertSee('id="genieTodoDetailsData"', false);

        // Shipment show_url and metadata present in JSON island
        $res->assertSee('SHP-TODO-POP-01');
        $res->assertSee(route('core.document.show', $shipment->id), false);
        $res->assertSee('Cek invoice pelayaran');
        $res->assertSee('Upload Valid DO ke portal');

        // Script injection payload must be escaped inside HTML and JSON
        $res->assertDontSee('<script>alert(1)</script>', false);
        $res->assertDontSee('<script>alert(2)</script>', false);
        $res->assertSee('\u003Cscript\u003Ealert(1)\u003C\/script\u003E', false);

        // Checklist toggle returns completed_by and completed_at metadata
        $toggleRes = $this->postJson(route('todos.toggle-checklist', $chk1->id))
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('is_completed', true)
            ->assertJsonPath('completed_by', $user->name);

        $this->assertNotEmpty($toggleRes->json('completed_at'));
        $this->assertTrue((bool) $chk1->fresh()->is_completed);
    }
}

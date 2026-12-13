<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\DoExtension;
use App\Models\Role;
use App\Models\Shipment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DoExpiryAlertAndDatesTest extends TestCase
{
    use RefreshDatabase;

    private User $staff;
    private Client $client;

    protected function setUp(): void
    {
        parent::setUp();

        $role = Role::firstOrCreate(
            ['code' => 'R-OWN'],
            ['name' => 'Business Owner', 'description' => 'Owner']
        );

        $this->staff = User::factory()->create([
            'email' => 'do-alert-staff@agungtrans.co.id',
            'is_active' => true,
        ]);
        $this->staff->roles()->syncWithoutDetaching([$role->id]);

        $this->client = Client::create([
            'code' => 'CL-DO-ALERT',
            'name' => 'PT Uji Alert DO',
            'client_type' => 'IMPORTIR_UMUM',
        ]);
    }

    public function test_do_expiry_alerts_follow_h2_red_h5_yellow_and_above_h5_green(): void
    {
        // 1. Merah (<= H-2 / 48 jam)
        Shipment::create([
            'project_no' => 'SHP-DO-RED-H2',
            'client_id' => $this->client->id,
            'jenis_layanan' => 'IMPORT_BC20',
            'status_tahap' => 'DO_RELEASED',
            'status_do' => 'DO_RELEASED',
            'nomor_bl_awb' => 'BL-RED-H2',
            'do_expired_at' => now()->addHours(36),
            'total_bruto' => 100,
            'total_netto' => 90,
            'total_kemasan' => 5,
            'free_time_days' => 5,
        ]);

        // 2. Kuning (> H-2 s/d H-5)
        Shipment::create([
            'project_no' => 'SHP-DO-YLW-H4',
            'client_id' => $this->client->id,
            'jenis_layanan' => 'IMPORT_BC20',
            'status_tahap' => 'DO_RELEASED',
            'status_do' => 'DO_RELEASED',
            'nomor_bl_awb' => 'BL-YLW-H4',
            'do_expired_at' => now()->addDays(4),
            'total_bruto' => 100,
            'total_netto' => 90,
            'total_kemasan' => 5,
            'free_time_days' => 5,
        ]);

        // 3. Hijau (> H-5)
        Shipment::create([
            'project_no' => 'SHP-DO-GRN-H7',
            'client_id' => $this->client->id,
            'jenis_layanan' => 'IMPORT_BC20',
            'status_tahap' => 'DO_RELEASED',
            'status_do' => 'DO_RELEASED',
            'nomor_bl_awb' => 'BL-GRN-H7',
            'do_expired_at' => now()->addDays(7),
            'total_bruto' => 100,
            'total_netto' => 90,
            'total_kemasan' => 5,
            'free_time_days' => 5,
        ]);

        $response = $this->actingAs($this->staff)->get(route('core.do.index'));

        $response->assertStatus(200)
            ->assertViewHas('validDoSummary', function ($summary) {
                return ($summary['critical_count'] ?? 0) === 1
                    && ($summary['warning_count'] ?? 0) === 1
                    && ($summary['expired_count'] ?? 0) === 0;
            })
            ->assertSee('Merah H-2: 1')
            ->assertSee('KRITIS H-2')
            ->assertSee('H-2 (')
            ->assertSee('AMAN (7h lagi)');
    }

    public function test_staff_can_input_do_dates_and_edit_do_extension_data(): void
    {
        $shipment = Shipment::create([
            'project_no' => 'SHP-DO-EDIT-01',
            'client_id' => $this->client->id,
            'jenis_layanan' => 'IMPORT_BC20',
            'status_tahap' => 'DO_RELEASED',
            'status_do' => 'DO_RELEASED',
            'nomor_bl_awb' => 'BL-DO-EDIT-01',
            'nomor_do' => 'DO-OLD-01',
            'do_expired_at' => now()->addDays(2),
            'total_bruto' => 100,
            'total_netto' => 90,
            'total_kemasan' => 5,
            'free_time_days' => 5,
        ]);

        // 1. Staff input/edit tanggal DO langsung
        $this->actingAs($this->staff)
            ->post(route('core.do.dates.update', $shipment->id), [
                'nomor_do' => 'DO-STAFF-99',
                'do_requested_at' => '2026-12-13T09:15',
                'do_expired_at' => '2026-12-20T17:00',
            ])
            ->assertSessionHas('success');

        $shipment->refresh();
        $this->assertSame('DO-STAFF-99', $shipment->nomor_do);
        $this->assertSame('2026-12-13 09:15', $shipment->do_requested_at?->format('Y-m-d H:i'));
        $this->assertSame('2026-12-20 17:00', $shipment->do_expired_at?->format('Y-m-d H:i'));

        // 2. Edit data perpanjangan DO oleh Tim e-DO
        $ext = DoExtension::create([
            'shipment_id' => $shipment->id,
            'extension_no' => 1,
            'previous_expired_at' => $shipment->do_expired_at,
            'requested_expired_at' => now()->addDays(5),
            'approved_expired_at' => now()->addDays(5),
            'reason' => 'Alasan awal',
            'status' => 'EXTENDED',
            'extended_at' => now(),
        ]);

        $this->actingAs($this->staff)
            ->post(route('core.do.extensions.update', [$shipment->id, $ext->id]), [
                'approved_expired_at' => '2026-12-28T16:30',
                'nomor_do' => 'DO-EXT-REV-88',
                'reason' => 'Revisi tanggal valid dari pelayaran',
            ])
            ->assertSessionHas('success');

        $ext->refresh();
        $shipment->refresh();
        $this->assertSame('2026-12-28 16:30', $ext->approved_expired_at?->format('Y-m-d H:i'));
        $this->assertSame('Revisi tanggal valid dari pelayaran', $ext->reason);
        $this->assertSame('DO-EXT-REV-88', $shipment->nomor_do);
        $this->assertSame('2026-12-28 16:30', $shipment->do_expired_at?->format('Y-m-d H:i'));
    }
}

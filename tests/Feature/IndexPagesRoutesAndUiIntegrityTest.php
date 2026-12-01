<?php

namespace Tests\Feature;

use App\Models\Shipment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class IndexPagesRoutesAndUiIntegrityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_all_authenticated_index_pages_render_without_errors(): void
    {
        $admin = User::where('email', 'admin@agungtrans.co.id')->first() ?? User::firstOrFail();
        $this->actingAs($admin);

        $indexRoutes = [
            'dashboard',
            'accounting.index',
            'accounting.governance.index',
            'ai.index',
            'assets.index',
            'bc20.index',
            'bc30.index',
            'calendar.index',
            'config.index',
            'core.client-hs-codes.index',
            'core.do.index',
            'core.document.index',
            'core.import.index',
            'core.import.jump-requests.index',
            'core.tracking.index',
            'core.traffic.index',
            'core.traffic.ops',
            'crm.index',
            'crm.quotations.index',
            'crm.sales-tracking.index',
            'crm.sales-visits.index',
            'email-center.index',
            'finance.index',
            'finance.bills.index',
            'finance.cash-bank.index',
            'finance.cash-bank.recon.index',
            'finance.deposits.index',
            'finance.invoices.index',
            'finance.tax.index',
            'hrm.index',
            'hrm.ops.index',
            'hrm.portal',
            'inbox.index',
            'mcp.hub',
            'projects.index',
            'reports.division.index',
            'setting.index',
            'settings.mcp',
            'settings.roles.index',
            'settings.templates.index',
            'social-media.index',
            'todos.index',
            'vendors.index',
            'whatsapp.index',
        ];

        foreach ($indexRoutes as $routeName) {
            $response = $this->get(route($routeName));
            $this->assertContains(
                $response->getStatusCode(),
                [200, 302],
                "Route [{$routeName}] returned unexpected status {$response->getStatusCode()}"
            );

            if ($response->getStatusCode() === 200) {
                $content = $response->getContent();
                $this->assertNotEmpty($content, "Route [{$routeName}] returned empty HTML");
                $this->assertStringNotContainsString('Illuminate\\', $content, "Route [{$routeName}] leaked exception trace");
            }
        }
    }

    public function test_alias_and_portal_routes_behave_as_expected(): void
    {
        $admin = User::where('email', 'admin@agungtrans.co.id')->first() ?? User::firstOrFail();
        $this->actingAs($admin);

        foreach (['do.index', 'traffic.index', 'my-portal'] as $aliasRoute) {
            $response = $this->get(route($aliasRoute));
            $this->assertContains($response->getStatusCode(), [200, 302], "Alias route [{$aliasRoute}] failed");
        }

        // Tokenless /portal intentionally returns 404 (portal.expired)
        $this->get(route('portal.index'))->assertStatus(404);

        // Tokenized /portal/track/{token} returns 200
        $shipment = Shipment::firstOrFail();
        $token = $shipment->generatePortalToken(7);
        $this->get(route('portal.track', $token))->assertStatus(200);
    }
}

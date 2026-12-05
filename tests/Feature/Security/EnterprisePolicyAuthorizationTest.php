<?php

namespace Tests\Feature\Security;

use App\Models\Asset;
use App\Models\CashBankAccount;
use App\Models\CeisaDocument;
use App\Models\Client;
use App\Models\ClientDeposit;
use App\Models\ClientInvoice;
use App\Models\Employee;
use App\Models\JournalEntry;
use App\Models\PayrollRun;
use App\Models\Quotation;
use App\Models\Role;
use App\Models\Shipment;
use App\Models\User;
use App\Models\VendorBill;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

class EnterprisePolicyAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    protected User $superAdmin;
    protected User $owner;
    protected User $finance;
    protected User $hr;
    protected User $am;
    protected User $doc;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();

        $this->superAdmin = User::where('email', 'admin@agungtrans.co.id')->firstOrFail();
        $this->owner = $this->makeUserWithRole('R-OWN', 'owner.policy@agungtrans.test');
        $this->finance = $this->makeUserWithRole('R-FIN', 'finance.policy@agungtrans.test');
        $this->hr = $this->makeUserWithRole('R-HR', 'hr.policy@agungtrans.test');
        $this->am = $this->makeUserWithRole('R-AM', 'am.policy@agungtrans.test');
        $this->doc = $this->makeUserWithRole('R-DOC', 'doc.policy@agungtrans.test');
    }

    protected function makeUserWithRole(string $roleCode, string $email): User
    {
        $role = Role::where('code', $roleCode)->firstOrFail();
        $user = User::factory()->create(['email' => $email, 'is_active' => true]);
        $user->roles()->sync([$role->id]);
        return $user->fresh('roles.permissions');
    }

    public function test_all_12_policies_are_registered_and_super_admin_bypasses_all(): void
    {
        $models = [
            CeisaDocument::class => new CeisaDocument(),
            ClientInvoice::class => new ClientInvoice(),
            Quotation::class => new Quotation(),
            Shipment::class => new Shipment(),
            VendorBill::class => new VendorBill(),
            Client::class => new Client(),
            Employee::class => new Employee(),
            JournalEntry::class => new JournalEntry(),
            CashBankAccount::class => new CashBankAccount(),
            Asset::class => new Asset(),
            PayrollRun::class => new PayrollRun(),
            ClientDeposit::class => new ClientDeposit(),
        ];

        $this->assertCount(12, $models);

        foreach ($models as $class => $instance) {
            $this->assertNotNull(Gate::getPolicyFor($class), "Policy must be resolved for {$class}");
            $this->assertTrue(Gate::forUser($this->superAdmin)->allows('viewAny', $class));
            $this->assertTrue(Gate::forUser($this->superAdmin)->allows('view', $instance));
            $this->assertTrue(Gate::forUser($this->superAdmin)->allows('delete', $instance));
        }
    }

    public function test_finance_and_owner_policies_enforce_sod_and_role_boundaries(): void
    {
        $bill = new VendorBill();
        $deposit = new ClientDeposit();
        $journal = new JournalEntry();
        $bank = new CashBankAccount();
        $invoice = new ClientInvoice();

        // Finance user can create/pay bills, manage invoices, journals, bank accounts, deposits — but NOT approve AP bills or delete
        $this->assertTrue(Gate::forUser($this->finance)->allows('create', VendorBill::class));
        $this->assertTrue(Gate::forUser($this->finance)->allows('pay', $bill));
        $this->assertFalse(Gate::forUser($this->finance)->allows('approve', $bill));
        $this->assertFalse(Gate::forUser($this->finance)->allows('delete', $bill));

        // Owner holds finance.ap_approve + R-OWN delete authority
        $this->assertTrue(Gate::forUser($this->owner)->allows('approve', $bill));
        $this->assertTrue(Gate::forUser($this->owner)->allows('delete', $bill));

        // Finance authorized on accounting, cash bank, deposits, and client invoices
        $this->assertTrue(Gate::forUser($this->finance)->allows('create', ClientInvoice::class));
        $this->assertTrue(Gate::forUser($this->finance)->allows('pay', $invoice));
        $this->assertTrue(Gate::forUser($this->finance)->allows('create', JournalEntry::class));
        $this->assertTrue(Gate::forUser($this->finance)->allows('reverse', $journal));
        $this->assertTrue(Gate::forUser($this->finance)->allows('mutate', $bank));
        $this->assertTrue(Gate::forUser($this->finance)->allows('reconcile', $bank));
        $this->assertTrue(Gate::forUser($this->finance)->allows('confirm', $deposit));
        $this->assertTrue(Gate::forUser($this->finance)->allows('deduct', $deposit));

        // Non-finance roles denied
        $this->assertFalse(Gate::forUser($this->hr)->allows('viewAny', VendorBill::class));
        $this->assertFalse(Gate::forUser($this->hr)->allows('viewAny', JournalEntry::class));
        $this->assertFalse(Gate::forUser($this->hr)->allows('viewAny', CashBankAccount::class));
        $this->assertFalse(Gate::forUser($this->hr)->allows('viewAny', ClientDeposit::class));
        $this->assertFalse(Gate::forUser($this->am)->allows('create', ClientInvoice::class));
    }

    public function test_hrm_employee_asset_and_payroll_policies(): void
    {
        $ownEmployee = new Employee(['user_id' => $this->am->id]);
        $otherEmployee = new Employee(['user_id' => $this->doc->id]);
        $asset = new Asset();
        $payroll = new PayrollRun();

        // HR manages employees, assets, and payroll runs
        $this->assertTrue(Gate::forUser($this->hr)->allows('viewAny', Employee::class));
        $this->assertTrue(Gate::forUser($this->hr)->allows('create', Employee::class));
        $this->assertTrue(Gate::forUser($this->hr)->allows('view', $otherEmployee));
        $this->assertTrue(Gate::forUser($this->hr)->allows('create', Asset::class));
        $this->assertTrue(Gate::forUser($this->hr)->allows('assign', $asset));
        $this->assertTrue(Gate::forUser($this->hr)->allows('generate', PayrollRun::class));
        $this->assertTrue(Gate::forUser($this->hr)->allows('disburse', $payroll));

        // Self-service employee view allowed only on own employee record
        $this->assertTrue(Gate::forUser($this->am)->allows('view', $ownEmployee));
        $this->assertFalse(Gate::forUser($this->am)->allows('view', $otherEmployee));
        $this->assertFalse(Gate::forUser($this->am)->allows('create', Asset::class));
        $this->assertFalse(Gate::forUser($this->doc)->allows('viewAny', PayrollRun::class));

        // HTTP enforcement via AssetManagementController
        $this->actingAs($this->am)->get('/assets')->assertStatus(403);
        $this->actingAs($this->hr)->get('/assets')->assertStatus(200);
    }

    public function test_crm_and_customs_policies(): void
    {
        $client = new Client();
        $quotation = new Quotation();
        $shipment = new Shipment();
        $ceisa = new CeisaDocument();

        $this->assertTrue(Gate::forUser($this->am)->allows('viewAny', Client::class));
        $this->assertTrue(Gate::forUser($this->am)->allows('update', $client));
        $this->assertTrue(Gate::forUser($this->am)->allows('downloadLegal', $client));
        $this->assertTrue(Gate::forUser($this->am)->allows('create', Quotation::class));
        $this->assertFalse(Gate::forUser($this->hr)->allows('viewAny', Client::class));
        $this->assertFalse(Gate::forUser($this->hr)->allows('update', $client));

        // Document staff can create shipments & customs docs, not manage clients
        $this->assertTrue(Gate::forUser($this->doc)->allows('create', Client::class)); // document.create allowed for onboarding
        $this->assertFalse(Gate::forUser($this->doc)->allows('update', $client));
        $this->assertTrue(Gate::forUser($this->doc)->allows('create', Shipment::class));
        $this->assertTrue(Gate::forUser($this->doc)->allows('view', $ceisa));
    }
}

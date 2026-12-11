<?php

namespace Tests\Feature\Projects;

use App\Livewire\Admin\Index;
use App\Livewire\Projects\Show;
use App\Models\Customer;
use App\Models\OrganizationSetting;
use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ProjectInvoiceDocumentTest extends TestCase
{
    use RefreshDatabase;

    public function test_invoice_shows_contact_details_and_compact_payment_line(): void
    {
        $admin = User::factory()->admin()->create();
        $customer = Customer::query()->create([
            'name' => 'Acme Household',
            'email' => 'billing@acme.test',
            'telephone' => '0117 000 0000',
            'type' => 'domestic',
        ]);

        OrganizationSetting::query()->create([
            'organisation_name' => 'Huddle CIC',
            'address' => "1 Quay Street\nBristol",
            'account_name' => 'Huddle Trading',
            'bank_name' => 'Example Bank',
            'sort_code' => '12-34-56',
            'account_number' => '12345678',
            'contact_email' => 'hello@huddle.test',
            'finance_email' => 'accounts@huddle.test',
            'contact_phone' => '0117 111 2222',
            'payment_instructions' => 'Use the project name as the reference.',
        ]);

        $project = Project::query()->create([
            'name' => 'Kitchen refresh',
            'description' => 'Replace units',
            'created_by' => $admin->id,
            'leader_id' => $admin->id,
            'customer_id' => $customer->id,
            'project_status' => 'outstanding',
            'volunteer_required' => false,
            'invoice_amount' => 450,
        ]);

        $this->actingAs($admin)
            ->get(route('projects.invoice', $project))
            ->assertOk()
            ->assertSee('Invoice')
            ->assertDontSee('Proforma invoice')
            ->assertSee('Huddle CIC')
            ->assertSee('1 Quay Street')
            ->assertSee('Bristol')
            ->assertSee('Email: accounts@huddle.test')
            ->assertDontSee('hello@huddle.test')
            ->assertSee('Phone: 0117 111 2222')
            ->assertSee('Email: billing@acme.test')
            ->assertSee('Phone: 0117 000 0000')
            ->assertSee('Account name: Huddle Trading · Bank: Example Bank · Sort code: 12-34-56 · Account: 12345678', false)
            ->assertSee('Use the project name as the reference.')
            ->assertDontSee('Replace units')
            ->assertSee('Kitchen refresh');
    }

    public function test_line_items_are_shown_instead_of_the_project_description(): void
    {
        $admin = User::factory()->admin()->create();

        $project = Project::query()->create([
            'name' => 'Kitchen refresh',
            'description' => 'Replace units',
            'created_by' => $admin->id,
            'leader_id' => $admin->id,
            'project_status' => 'outstanding',
            'volunteer_required' => false,
            'quote_amount' => 10,
            'invoice_amount' => 10,
        ]);

        $this->actingAs($admin);

        Livewire::test(Show::class, ['project' => $project])
            ->set('lineItems', [
                ['description' => 'Labour', 'quantity' => '2', 'unit_price' => '40'],
                ['description' => 'Materials', 'quantity' => '1', 'unit_price' => '25'],
            ])
            ->call('saveFinancials')
            ->assertHasNoErrors();

        $project->refresh();

        $this->assertEquals(105, (float) $project->quote_amount);
        $this->assertEquals(105, (float) $project->invoice_amount);
        $this->assertSame(['Labour', 'Materials'], $project->lineItems()->orderBy('sort_order')->pluck('description')->all());

        $this->get(route('projects.invoice', $project))
            ->assertOk()
            ->assertSee('Labour')
            ->assertSee('Materials')
            ->assertDontSee('Replace units')
            ->assertSee($project->formatMoney(80))
            ->assertSee($project->formatMoney(105));

        $this->get(route('projects.quote', $project))
            ->assertOk()
            ->assertSee('Labour')
            ->assertSee('Materials')
            ->assertDontSee('Replace units');
    }

    public function test_proforma_invoice_uses_invoice_amount_and_is_not_a_tax_invoice(): void
    {
        $admin = User::factory()->admin()->create();

        OrganizationSetting::query()->create([
            'organisation_name' => 'Huddle CIC',
            'contact_email' => 'accounts@huddle.test',
            'contact_phone' => '0117 111 2222',
        ]);

        $project = Project::query()->create([
            'name' => 'Kitchen refresh',
            'description' => 'Replace units',
            'created_by' => $admin->id,
            'leader_id' => $admin->id,
            'project_status' => 'outstanding',
            'volunteer_required' => false,
            'invoice_amount' => 450,
            'deposit_amount' => 100,
        ]);

        $this->actingAs($admin)
            ->get(route('projects.proforma', $project))
            ->assertOk()
            ->assertSee('Proforma invoice')
            ->assertSee('This proforma invoice is a request for payment and is not a tax invoice.')
            ->assertSee('Huddle CIC')
            ->assertSee('Email: accounts@huddle.test')
            ->assertSee('Phone: 0117 111 2222')
            ->assertSee($project->formatMoney($project->balanceDue()));
    }

    public function test_finance_tab_offers_proforma_invoice_actions(): void
    {
        $admin = User::factory()->admin()->create();

        $project = Project::query()->create([
            'name' => 'Kitchen refresh',
            'description' => 'Replace units',
            'created_by' => $admin->id,
            'leader_id' => $admin->id,
            'project_status' => 'outstanding',
            'volunteer_required' => false,
            'invoice_amount' => 450,
        ]);

        $this->actingAs($admin);

        Livewire::test(Show::class, ['project' => $project])
            ->call('setTab', 'finance')
            ->assertSee('Proforma invoice')
            ->assertSee('Line items')
            ->assertSee('Add line item')
            ->assertSee('No line items yet')
            ->call('addLineItem')
            ->assertSee('Item 1')
            ->assertSee('Description')
            ->assertSee('Quantity')
            ->assertSee('Unit price (£)')
            ->assertSee('Remove')
            ->call('toggleLineItem', 0)
            ->assertDontSee('What is this charge for?')
            ->call('toggleLineItem', 0)
            ->assertSee('What is this charge for?')
            ->assertSee(route('projects.proforma', $project), false);
    }

    public function test_admin_can_save_invoice_contact_details(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin);

        Livewire::test(Index::class)
            ->call('setTab', 'details')
            ->assertSee('Organisation name')
            ->assertSee('Finance email')
            ->set('organisation_name', 'Huddle CIC')
            ->set('address', "1 Quay Street\nBristol")
            ->set('contact_email', 'hello@huddle.test')
            ->set('contact_phone', '0117 111 2222')
            ->set('finance_email', 'accounts@huddle.test')
            ->call('saveOrganisationDetails');

        $settings = OrganizationSetting::instance()->refresh();

        $this->assertSame('Huddle CIC', $settings->organisation_name);
        $this->assertSame("1 Quay Street\nBristol", $settings->address);
        $this->assertSame('hello@huddle.test', $settings->contact_email);
        $this->assertSame('0117 111 2222', $settings->contact_phone);
        $this->assertSame('accounts@huddle.test', $settings->finance_email);
        $this->assertSame('accounts@huddle.test', $settings->invoiceEmail());
    }
}

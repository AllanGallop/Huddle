<?php

namespace Tests\Feature\Membership;

use App\Livewire\Admin\Index;
use App\Livewire\Admin\Members\Index as MemberRegister;
use App\Livewire\Admin\Members\Show;
use App\Models\MembershipPayment;
use App\Models\MembershipRenewal;
use App\Models\OrganizationSetting;
use App\Models\User;
use App\Services\Membership\MemberRegistrar;
use App\Services\Membership\MembershipAssignmentService;
use App\Services\Membership\MembershipRate;
use App\Services\Membership\RenewalService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

class MembershipRateTest extends TestCase
{
    use RefreshDatabase;

    public function test_returning_members_pay_less_until_the_late_date(): void
    {
        $rates = app(MembershipRate::class);
        $year = $this->period('2026', '2026-01-01', '2026-12-31');
        $previous = $this->period('2025', '2025-01-01', '2025-12-31');
        $returning = app(MemberRegistrar::class)->create(['name' => 'Returning']);
        $newcomer = app(MemberRegistrar::class)->create(['name' => 'Newcomer']);
        app(MembershipAssignmentService::class)->assign($returning, $previous);

        $this->assertSame(2000, $rates->quote($newcomer, $year, Carbon::parse('2026-01-15'))['amount_minor']);
        $this->assertSame('new', $rates->quote($newcomer, $year, Carbon::parse('2026-01-15'))['reason']);
        $this->assertSame(1000, $rates->quote($returning, $year, Carbon::parse('2026-01-31'))['amount_minor']);
        $this->assertSame('returning', $rates->quote($returning, $year, Carbon::parse('2026-01-31'))['reason']);
        $this->assertSame(2000, $rates->quote($returning, $year, Carbon::parse('2026-02-01'))['amount_minor']);
        $this->assertSame('late_renewal', $rates->quote($returning, $year, Carbon::parse('2026-02-01'))['reason']);
    }

    public function test_an_open_next_year_uses_the_returning_rate_before_its_late_date(): void
    {
        Carbon::setTestNow('2026-12-11');
        $current = $this->period('2026', '2026-01-01', '2026-12-31');
        $current->forceFill([
            'opens_on' => '2025-12-01',
            'closes_on' => '2026-01-31',
            'self_service_enabled' => false,
        ])->save();
        $next = $this->period('2027', '2027-01-01', '2027-12-31');
        $next->forceFill([
            'opens_on' => '2026-12-11',
            'closes_on' => '2027-01-31',
            'self_service_enabled' => true,
            'payment_required' => true,
        ])->save();
        $member = app(MemberRegistrar::class)->create(['name' => 'Renewing']);
        app(MembershipAssignmentService::class)->assign($member, $current);

        $payable = app(MembershipRate::class)->payablePeriod();

        $this->assertSame($next->id, $payable->id);
        $quote = app(MembershipRate::class)->quote($member, $payable);
        $this->assertSame('returning', $quote['reason']);
        $this->assertSame(1000, $quote['amount_minor']);
    }

    public function test_register_shows_the_open_year_when_the_current_year_did_not_take_payment(): void
    {
        Carbon::setTestNow('2026-12-11');
        $admin = User::factory()->admin()->create();
        $current = $this->period('2026', '2026-01-01', '2026-12-31');
        $next = $this->period('2027', '2027-01-01', '2027-12-31');
        $next->forceFill([
            'opens_on' => '2026-12-11',
            'closes_on' => '2027-01-31',
            'self_service_enabled' => true,
            'payment_required' => true,
        ])->save();
        $record = app(MemberRegistrar::class)->create(['name' => 'Next Year Payer']);
        app(MembershipAssignmentService::class)->assign($record, $current);
        app(RenewalService::class)->markPaid($record, $next->fresh(), $admin, 'cash');

        Livewire::actingAs($admin)
            ->test(MemberRegister::class)
            ->assertSee('2027')
            ->assertSee('Paid')
            ->assertDontSee('Unpaid');
    }

    public function test_admin_can_change_the_global_rates(): void
    {
        $admin = User::factory()->admin()->create();

        Livewire::actingAs($admin)
            ->test(Index::class)
            ->call('setTab', 'membership')
            ->set('membership_new_fee', '25.00')
            ->set('membership_existing_fee', '12.50')
            ->set('membership_late_month', 1)
            ->set('membership_late_day', 31)
            ->call('saveMembershipRates')
            ->assertHasNoErrors();

        $settings = OrganizationSetting::instance()->fresh();
        $this->assertSame(2500, $settings->membership_new_fee_minor);
        $this->assertSame(1250, $settings->membership_existing_fee_minor);

        $member = app(MemberRegistrar::class)->create(['name' => 'Priced']);
        $period = $this->period('2026', '2026-01-01', '2026-12-31');
        $this->assertSame(2500, app(MembershipRate::class)->quote($member, $period, Carbon::parse('2026-03-01'))['amount_minor']);
    }

    public function test_admin_can_mark_a_cash_payment_as_paid_once(): void
    {
        Carbon::setTestNow('2026-02-02');
        $admin = User::factory()->admin()->create();
        $memberUser = User::factory()->create();
        $record = app(MemberRegistrar::class)->create(['name' => 'Cash Payer', 'email' => 'cash.payer@example.test']);
        $this->period('2026', '2026-01-01', '2026-12-31');

        Livewire::actingAs($memberUser)
            ->test(Show::class, ['member' => $record])
            ->assertForbidden();

        Livewire::actingAs($admin)
            ->test(Show::class, ['member' => $record])
            ->set('payment_method', 'cash')
            ->set('payment_reference', 'desk-1')
            ->call('markPaid')
            ->assertHasNoErrors();

        Livewire::actingAs($admin)
            ->test(Show::class, ['member' => $record->fresh()])
            ->call('markPaid')
            ->assertHasNoErrors();

        $this->assertSame(1, MembershipPayment::query()->where('status', 'paid')->count());
        $this->assertSame(2000, MembershipPayment::query()->value('amount_minor'));
        $this->assertSame('cash', MembershipPayment::query()->value('method'));
        $this->assertSame('active', $record->fresh()->coverageLabel());
        $this->assertTrue(app(MembershipRate::class)->isPaid($record->fresh(), MembershipRenewal::query()->where('name', '2026')->first()));
    }

    public function test_register_marks_the_current_year_paid_by_the_chosen_method(): void
    {
        Carbon::setTestNow('2026-01-10');
        $admin = User::factory()->admin()->create();
        $previous = $this->period('2025', '2025-01-01', '2025-12-31');
        $this->period('2026', '2026-01-01', '2026-12-31');
        $record = app(MemberRegistrar::class)->create(['name' => 'Early Payer']);
        app(MembershipAssignmentService::class)->assign($record, $previous);

        Livewire::actingAs($admin)
            ->test(MemberRegister::class)
            ->set('paid_method', 'bank_transfer')
            ->call('markPaid', $record->id)
            ->assertHasNoErrors()
            ->assertSee('Paid');

        $this->assertSame(1000, MembershipPayment::query()->value('amount_minor'));
        $this->assertSame('bank_transfer', MembershipPayment::query()->value('method'));
        $this->assertSame(2, $record->fresh()->assignments()->count());
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function period(string $name, string $start, string $end): MembershipRenewal
    {
        return MembershipRenewal::query()->create([
            'name' => $name,
            'start_date' => $start,
            'end_date' => $end,
            'currency' => 'GBP',
            'payment_required' => false,
            'self_service_enabled' => false,
        ]);
    }
}

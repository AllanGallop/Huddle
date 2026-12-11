<?php

namespace Tests\Feature\Admin;

use App\Livewire\Admin\Index;
use App\Models\MembershipRenewal;
use App\Models\User;
use App\Services\Membership\MembershipAssignmentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class MembershipRenewalsTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_create_membership_period_and_assign_to_user(): void
    {
        $admin = User::factory()->admin()->create();
        $member = User::factory()->create();

        Livewire::actingAs($admin)
            ->test(Index::class)
            ->call('setTab', 'membership')
            ->call('openCreateRenewalModal')
            ->set('renewal_name', '2026')
            ->set('renewal_start_date', '2026-01-01')
            ->set('renewal_end_date', '2026-12-31')
            ->call('saveRenewal')
            ->assertHasNoErrors();

        $renewal = MembershipRenewal::query()->where('name', '2026')->first();
        $this->assertNotNull($renewal);

        Livewire::actingAs($admin)
            ->test(Index::class)
            ->call('setTab', 'membership')
            ->call('setMembershipTab', 'assignments')
            ->call('openCreateMembershipAssignmentModal')
            ->set('membership_assignment_user_id', $member->id)
            ->set('membership_assignment_renewal_id', $renewal->id)
            ->call('saveMembershipAssignment')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('membership_renewal_assignments', [
            'user_id' => $member->id,
            'membership_renewal_id' => $renewal->id,
        ]);
    }

    public function test_membership_status_uses_coverage_dates(): void
    {
        $member = User::factory()->create();
        $assignments = app(MembershipAssignmentService::class);

        $past = MembershipRenewal::create([
            'name' => 'Past',
            'start_date' => now()->subYears(2)->startOfYear()->toDateString(),
            'end_date' => now()->subYears(2)->endOfYear()->toDateString(),
        ]);

        $current = MembershipRenewal::create([
            'name' => 'Current',
            'start_date' => now()->startOfYear()->toDateString(),
            'end_date' => now()->endOfYear()->toDateString(),
        ]);

        $future = MembershipRenewal::create([
            'name' => 'Future',
            'start_date' => now()->addYear()->startOfYear()->toDateString(),
            'end_date' => now()->addYear()->endOfYear()->toDateString(),
        ]);

        $assignments->assignToUser($member, $past);
        $assignments->assignToUser($member, $future);
        $member->unsetRelation('member');
        $this->assertSame('expired', $member->membershipStatus());

        $assignments->assignToUser($member, $current);
        $member->unsetRelation('member');
        $this->assertSame('active', $member->membershipStatus());

        $member->member->assignments()->where('membership_renewal_id', $current->id)->delete();
        $member->unsetRelation('member');
        $this->assertSame('expired', $member->membershipStatus());
    }
}

<?php

namespace Tests\Feature\Members;

use App\Livewire\Members\Index;
use App\Models\MembershipRenewal;
use App\Models\User;
use App\Models\UserFlags;
use App\Services\Membership\MembershipAssignmentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class MembersDirectoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_cannot_view_members_directory(): void
    {
        $this->get(route('members.index'))
            ->assertRedirect(route('login'));
    }

    public function test_authenticated_user_can_browse_and_filter_members(): void
    {
        $viewer = User::factory()->create();

        $activeMember = User::factory()->create([
            'name' => 'Active Alex',
        ]);

        $expiredMember = User::factory()->admin()->create([
            'name' => 'Expired Erin',
        ]);

        $tag = UserFlags::create(['name' => 'Mentor', 'description' => 'Mentor tag']);
        $activeMember->flags()->attach($tag);

        $currentRenewal = MembershipRenewal::create([
            'name' => 'Current',
            'start_date' => now()->startOfYear()->toDateString(),
            'end_date' => now()->endOfYear()->toDateString(),
        ]);

        $pastRenewal = MembershipRenewal::create([
            'name' => 'Past',
            'start_date' => now()->subYears(2)->startOfYear()->toDateString(),
            'end_date' => now()->subYears(2)->endOfYear()->toDateString(),
        ]);

        $assignments = app(MembershipAssignmentService::class);
        $assignments->assignToUser($activeMember, $currentRenewal);
        $assignments->assignToUser($expiredMember, $pastRenewal);

        $this->actingAs($viewer)
            ->get(route('members.index'))
            ->assertOk()
            ->assertSee('Members')
            ->assertSee('Active Alex')
            ->assertSee('Expired Erin')
            ->assertSee('Member')
            ->assertSee('Admin')
            ->assertSee('Mentor');

        $activeMember->member->forceFill(['telephone' => '07000 000000'])->save();

        Livewire::actingAs($viewer)
            ->test(Index::class)
            ->assertDontSee('07000 000000');

        Livewire::actingAs($viewer)
            ->test(Index::class)
            ->set('membershipFilter', 'active')
            ->assertSee('Active Alex')
            ->assertDontSee('Expired Erin');

        Livewire::actingAs($viewer)
            ->test(Index::class)
            ->set('search', 'Mentor')
            ->assertSee('Active Alex')
            ->assertDontSee('Expired Erin');

        Livewire::actingAs($viewer)
            ->test(Index::class)
            ->set('tagFilter', (string) $tag->id)
            ->assertSee('Active Alex')
            ->assertDontSee('Expired Erin');
    }
}

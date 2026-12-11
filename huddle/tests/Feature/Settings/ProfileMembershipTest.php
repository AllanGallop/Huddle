<?php

namespace Tests\Feature\Settings;

use App\Livewire\Settings\Profile;
use App\Models\Accreditation;
use App\Models\AccreditationAssignment;
use App\Models\MembershipRenewal;
use App\Models\User;
use App\Models\UserFlags;
use App\Services\Membership\MembershipAssignmentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ProfileMembershipTest extends TestCase
{
    use RefreshDatabase;

    public function test_profile_settings_shows_user_tags_and_accreditations(): void
    {
        $user = User::factory()->create();

        $tag = UserFlags::create(['name' => 'Mentor', 'description' => 'Accreditation Mentor']);
        $user->flags()->attach($tag);

        $accreditation = Accreditation::create([
            'name' => 'First Aid',
            'description' => 'Basic training',
            'is_active' => true,
        ]);

        AccreditationAssignment::create([
            'user_id' => $user->id,
            'accreditation_id' => $accreditation->id,
            'is_active' => true,
        ]);

        $renewal = MembershipRenewal::create([
            'name' => 'Current',
            'start_date' => now()->startOfYear()->toDateString(),
            'end_date' => now()->endOfYear()->toDateString(),
        ]);

        app(MembershipAssignmentService::class)->assignToUser($user, $renewal);

        $this->actingAs($user);

        Livewire::test(Profile::class)
            ->assertSee('Your membership')
            ->assertSee('Current')
            ->assertSee('Mentor')
            ->assertSee('First Aid')
            ->assertSee('Active');
    }
}

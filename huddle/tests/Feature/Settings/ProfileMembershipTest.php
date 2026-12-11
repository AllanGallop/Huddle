<?php

namespace Tests\Feature\Settings;

use App\Livewire\Settings\Profile;
use App\Models\Accreditation;
use App\Models\AccreditationAssignment;
use App\Models\MembershipRenewal;
use App\Models\User;
use App\Models\UserFlags;
use App\Services\Membership\MemberRegistrar;
use App\Services\Membership\MembershipAssignmentService;
use App\Services\Membership\RenewalService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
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

    public function test_a_member_can_update_contact_details_from_their_profile(): void
    {
        $user = User::factory()->create();
        $member = app(MemberRegistrar::class)->create([
            'name' => 'Member Person',
            'email' => 'member.person@example.test',
            'telephone' => '07000 000000',
        ]);
        $member->forceFill(['user_id' => $user->id])->save();

        Livewire::actingAs($user)
            ->test(Profile::class)
            ->set('telephone', '07111 222333')
            ->set('date_of_birth', '1981-05-04')
            ->set('address_line_1', '1 Shed Lane')
            ->set('address_line_2', 'Unit 2')
            ->set('locality', 'Milton Keynes')
            ->set('region', 'Buckinghamshire')
            ->set('postal_code', 'MK1 1AA')
            ->set('country', 'United Kingdom')
            ->set('emergency_contact_name', 'Pat')
            ->set('emergency_contact_relationship', 'Partner')
            ->set('emergency_contact_telephone', '07222 333444')
            ->call('updateMemberDetails')
            ->assertHasNoErrors();

        $member->refresh();
        $this->assertSame('07111 222333', $member->telephone);
        $this->assertSame('1981-05-04', $member->date_of_birth->toDateString());
        $this->assertSame('1 Shed Lane', $member->address_line_1);
        $this->assertSame('Unit 2', $member->address_line_2);
        $this->assertSame('Milton Keynes', $member->locality);
        $this->assertSame('MK1 1AA', $member->postal_code);
        $this->assertSame('Pat', $member->emergency_contact_name);
        $this->assertSame('Partner', $member->emergency_contact_relationship);
        $this->assertSame('07222 333444', $member->emergency_contact_telephone);
        $this->assertSame('member.person@example.test', $member->email);
    }

    public function test_profile_shows_whether_the_open_year_is_paid(): void
    {
        Carbon::setTestNow('2026-12-11');
        $user = User::factory()->create();
        $member = app(MemberRegistrar::class)->create([
            'name' => $user->name,
            'email' => $user->email,
        ]);
        $member->forceFill(['user_id' => $user->id])->save();
        $period = MembershipRenewal::query()->create([
            'name' => '2027',
            'start_date' => '2027-01-01',
            'end_date' => '2027-12-31',
            'opens_on' => '2026-12-01',
            'closes_on' => '2027-01-31',
            'self_service_enabled' => true,
            'payment_required' => true,
        ]);

        Livewire::actingAs($user)
            ->test(Profile::class)
            ->assertSee('Save membership details')
            ->assertSee('2027')
            ->assertSee('Unpaid');

        app(RenewalService::class)->markPaid($member, $period, $user, 'cash');

        Livewire::actingAs($user)
            ->test(Profile::class)
            ->assertSee('Paid')
            ->assertDontSee('Unpaid');

        Carbon::setTestNow();
    }
}

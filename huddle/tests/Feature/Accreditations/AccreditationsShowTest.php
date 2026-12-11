<?php

namespace Tests\Feature\Accreditations;

use App\Livewire\Accreditations\Show;
use App\Models\Accreditation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class AccreditationsShowTest extends TestCase
{
    use RefreshDatabase;

    public function test_page_lists_details_mentors_and_accredited_members(): void
    {
        $member = User::factory()->create();
        $mentor = User::factory()->create(['name' => 'Casey Coach']);
        $otherMentor = User::factory()->create(['name' => 'Other Mentor']);
        $holder = User::factory()->create(['name' => 'Aaron Holder']);
        $newerHolder = User::factory()->create(['name' => 'Zoe Holder']);
        $inactiveHolder = User::factory()->create(['name' => 'Former Holder']);

        $accreditation = Accreditation::query()->create([
            'name' => 'First Aid',
            'description' => 'Basic first aid',
            'is_active' => true,
        ]);
        $accreditation->mentors()->attach($mentor);
        $olderAssignment = $accreditation->assignments()->create([
            'user_id' => $holder->id,
            'is_active' => true,
        ]);
        $olderAssignment->forceFill(['created_at' => now()->subDay()])->save();
        $accreditation->assignments()->create([
            'user_id' => $newerHolder->id,
            'is_active' => true,
        ]);
        $accreditation->assignments()->create([
            'user_id' => $inactiveHolder->id,
            'is_active' => false,
        ]);

        $other = Accreditation::query()->create([
            'name' => 'Woodshop',
            'description' => 'Machine training',
            'is_active' => true,
        ]);
        $other->mentors()->attach($otherMentor);

        $this->actingAs($member)
            ->get(route('accreditations.show', $accreditation))
            ->assertOk()
            ->assertSee('First Aid')
            ->assertSee('Basic first aid');

        Livewire::actingAs($member)
            ->test(Show::class, ['accreditation' => $accreditation])
            ->assertSee('Casey Coach')
            ->assertDontSee('Other Mentor')
            ->assertSee('Aaron Holder')
            ->assertSee('Zoe Holder')
            ->assertDontSee('Former Holder')
            ->assertDontSee('You hold this accreditation.')
            ->set('mentorSearch', 'Nobody')
            ->assertDontSee('Casey Coach')
            ->set('mentorSearch', 'Casey')
            ->assertSee('Casey Coach')
            ->set('memberSearch', 'Aaron')
            ->assertSee('Aaron Holder')
            ->assertDontSee('Zoe Holder')
            ->set('memberSearch', '')
            ->assertSeeInOrder(['Aaron Holder', 'Zoe Holder'])
            ->call('sort', 'accredited_at')
            ->assertSet('sortBy', 'accredited_at')
            ->assertSet('sortDirection', 'desc')
            ->assertSeeInOrder(['Zoe Holder', 'Aaron Holder']);
    }

    public function test_page_highlights_when_the_viewer_holds_the_accreditation(): void
    {
        $member = User::factory()->create(['name' => 'Member One']);

        $accreditation = Accreditation::query()->create([
            'name' => 'First Aid',
            'description' => 'Basic first aid',
            'is_active' => true,
        ]);
        $accreditation->assignments()->create([
            'user_id' => $member->id,
            'is_active' => true,
        ]);

        Livewire::actingAs($member)
            ->test(Show::class, ['accreditation' => $accreditation])
            ->assertSee('You hold this accreditation.')
            ->assertSee('You')
            ->assertSee('Member One');
    }

    public function test_accredited_members_table_is_paginated(): void
    {
        $member = User::factory()->create();

        $accreditation = Accreditation::query()->create([
            'name' => 'First Aid',
            'description' => 'Basic first aid',
            'is_active' => true,
        ]);

        foreach (range(1, Show::PER_PAGE + 1) as $number) {
            $holder = User::factory()->create([
                'name' => sprintf('Holder %02d', $number),
            ]);
            $accreditation->assignments()->create([
                'user_id' => $holder->id,
                'is_active' => true,
            ]);
        }

        Livewire::actingAs($member)
            ->test(Show::class, ['accreditation' => $accreditation])
            ->assertSee('Holder 01')
            ->assertDontSee('Holder 16')
            ->call('gotoPage', 2)
            ->assertSee('Holder 16')
            ->assertDontSee('Holder 01');
    }

    public function test_inactive_accreditation_is_not_public(): void
    {
        $member = User::factory()->create();

        $accreditation = Accreditation::query()->create([
            'name' => 'Archived skill',
            'description' => 'No longer offered',
            'is_active' => false,
        ]);

        $this->actingAs($member)
            ->get(route('accreditations.show', $accreditation))
            ->assertNotFound();
    }
}

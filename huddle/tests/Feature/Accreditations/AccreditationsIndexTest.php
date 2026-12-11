<?php

namespace Tests\Feature\Accreditations;

use App\Livewire\Accreditations\Index;
use App\Models\Accreditation;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class AccreditationsIndexTest extends TestCase
{
    use RefreshDatabase;

    public function test_search_filters_by_accreditation_name_holder_and_mentor(): void
    {
        $member = User::factory()->create();
        $mentor = User::factory()->create(['name' => 'Alex Mentor']);
        $holder = User::factory()->create(['name' => 'Blair Holder']);

        $firstAid = Accreditation::query()->create([
            'name' => 'First Aid',
            'description' => 'Basic first aid',
            'is_active' => true,
        ]);
        $firstAid->mentors()->attach($mentor);
        $firstAid->assignments()->create([
            'user_id' => $holder->id,
            'is_active' => true,
        ]);

        Accreditation::query()->create([
            'name' => 'Woodshop',
            'description' => 'Machine training',
            'is_active' => true,
        ]);

        Accreditation::query()->create([
            'name' => 'Archived skill',
            'description' => 'No longer offered',
            'is_active' => false,
        ]);

        Livewire::actingAs($member)
            ->test(Index::class)
            ->assertSee('First Aid')
            ->assertSee('Woodshop')
            ->assertDontSee('Archived skill')
            ->set('search', 'First')
            ->assertSee('First Aid')
            ->assertDontSee('Woodshop')
            ->set('search', 'Alex')
            ->assertSee('First Aid')
            ->assertDontSee('Woodshop')
            ->set('search', 'Blair')
            ->assertSee('First Aid')
            ->assertDontSee('Woodshop');
    }

    public function test_browse_table_sorts_and_highlights_accreditations_the_user_holds(): void
    {
        $member = User::factory()->create();

        $alpha = Accreditation::query()->create([
            'name' => 'Alpha',
            'description' => 'Alpha accreditation',
            'is_active' => true,
        ]);
        $zebra = Accreditation::query()->create([
            'name' => 'Zebra',
            'description' => 'Zebra accreditation',
            'is_active' => true,
        ]);
        $zebra->assignments()->create([
            'user_id' => $member->id,
            'is_active' => true,
        ]);
        $alpha->assignments()->create([
            'user_id' => $member->id,
            'is_active' => false,
        ]);

        $component = Livewire::actingAs($member)
            ->test(Index::class)
            ->assertSeeInOrder(['Alpha', 'Zebra'])
            ->assertSee('Yes')
            ->call('sort', 'not-a-column')
            ->assertSet('sortBy', 'name')
            ->call('sort', 'held')
            ->assertSet('sortBy', 'held')
            ->assertSet('sortDirection', 'desc')
            ->assertSeeInOrder(['Zebra', 'Alpha']);

        $this->assertSame(1, substr_count($component->html(), __('Yes')));
    }

    public function test_browse_table_is_paginated(): void
    {
        $member = User::factory()->create();

        foreach (range(1, Index::PER_PAGE + 1) as $number) {
            Accreditation::query()->create([
                'name' => sprintf('Accreditation %02d', $number),
                'description' => 'Training',
                'is_active' => true,
            ]);
        }

        Livewire::actingAs($member)
            ->test(Index::class)
            ->assertSee('Accreditation 01')
            ->assertDontSee('Accreditation 16')
            ->call('gotoPage', 2)
            ->assertSee('Accreditation 16')
            ->assertDontSee('Accreditation 01');
    }

    public function test_clicking_a_row_opens_the_accreditation_page(): void
    {
        $member = User::factory()->create();

        $firstAid = Accreditation::query()->create([
            'name' => 'First Aid',
            'description' => 'Basic first aid',
            'is_active' => true,
        ]);

        Livewire::actingAs($member)
            ->test(Index::class)
            ->call('viewAccreditation', $firstAid->id)
            ->assertRedirect(route('accreditations.show', $firstAid));
    }

    public function test_inactive_accreditation_cannot_be_opened_from_browse(): void
    {
        $member = User::factory()->create();

        $inactive = Accreditation::query()->create([
            'name' => 'Archived skill',
            'description' => 'No longer offered',
            'is_active' => false,
        ]);

        $this->expectException(ModelNotFoundException::class);

        Livewire::actingAs($member)
            ->test(Index::class)
            ->call('viewAccreditation', $inactive->id);
    }

    public function test_mentors_tab_lists_mentors_with_accreditations(): void
    {
        $member = User::factory()->create();
        $mentor = User::factory()->create(['name' => 'Casey Coach']);
        User::factory()->create(['name' => 'Not A Mentor']);

        $firstAid = Accreditation::query()->create([
            'name' => 'First Aid',
            'description' => 'Basic first aid',
            'is_active' => true,
        ]);
        $firstAid->mentors()->attach($mentor);

        Livewire::actingAs($member)
            ->test(Index::class, ['tab' => 'mentors'])
            ->assertSee('Casey Coach')
            ->assertSee('First Aid')
            ->assertDontSee('Not A Mentor')
            ->set('search', 'First')
            ->assertSee('Casey Coach')
            ->set('search', 'Nobody')
            ->assertDontSee('Casey Coach');
    }
}

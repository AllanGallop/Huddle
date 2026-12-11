<?php

namespace Tests\Feature\Gdpr;

use App\Livewire\Admin\Gdpr\Index;
use App\Models\ErasureMarker;
use App\Models\PrivacyRetentionHold;
use App\Models\PrivacyRetentionRule;
use App\Models\User;
use App\Services\Gdpr\MemberErasureService;
use App\Services\Gdpr\PrivacyPackageService;
use App\Services\Gdpr\RetentionReviewer;
use App\Services\Membership\MemberRegistrar;
use App\Services\UserDataErasureService;
use App\Services\UserDataExportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class MemberGdprTest extends TestCase
{
    use RefreshDatabase;

    public function test_export_includes_a_member_without_an_account_and_existing_user_export_still_works(): void
    {
        $admin = User::factory()->admin()->create();
        $record = app(MemberRegistrar::class)->create([
            'name' => 'Export Only',
            'email' => 'export.only@example.test',
            'telephone' => '01234 567890',
        ]);
        $user = User::factory()->create(['name' => 'Alex Member']);

        $package = app(PrivacyPackageService::class)->prepare($record, $admin);
        $this->assertNull($package->reviewed_at);
        $this->actingAs($admin)->get(route('gdpr.exports.download', $package))->assertForbidden();

        app(PrivacyPackageService::class)->review($package, $admin, ['telephone']);
        $package = $package->fresh();
        $this->actingAs($admin)->get(route('gdpr.exports.download', $package))->assertOk();
        $packageBody = Storage::disk('local')->get($package->stored_path);
        $this->assertStringContainsString('Export Only', $packageBody);
        $this->assertStringContainsString('not_included', $packageBody);

        $export = app(UserDataExportService::class)->export($user);
        $this->assertSame('Alex Member', $export['profile']['name']);
        $this->assertArrayHasKey('membership_record', $export);
        $this->assertNull($export['membership_record']);
    }

    public function test_account_erasure_detaches_membership_instead_of_deleting_it(): void
    {
        $user = User::factory()->create();
        $record = app(MemberRegistrar::class)->create([
            'name' => $user->name,
            'email' => 'kept@example.test',
        ], ['user_id' => $user->id]);

        app(UserDataErasureService::class)->erase($user);

        $this->assertDatabaseMissing('users', ['id' => $user->id]);
        $this->assertNull($record->fresh()->user_id);
        $this->assertSame('kept@example.test', $record->fresh()->email);
    }

    public function test_retention_hold_and_review_do_not_delete_and_erasure_can_be_previewed(): void
    {
        $admin = User::factory()->admin()->create();
        $record = app(MemberRegistrar::class)->create([
            'name' => 'Old Member',
            'email' => 'old.member@example.test',
        ]);
        $record->forceFill(['created_at' => now()->subYears(5)])->save();

        $rule = PrivacyRetentionRule::query()->create([
            'category' => 'members',
            'clock_event' => 'created_at',
            'days' => 30,
            'enabled' => false,
        ]);

        $this->assertSame([], app(RetentionReviewer::class)->preview());

        $rule->forceFill(['enabled' => true, 'approved_by' => $admin->id, 'approved_at' => now()])->save();
        $due = app(RetentionReviewer::class)->preview();
        $this->assertNotEmpty($due);
        $this->assertFalse($due[0]['held']);

        app(RetentionReviewer::class)->hold($record, 'Open complaint', $admin);
        $held = app(RetentionReviewer::class)->preview();
        $this->assertTrue($held[0]['held']);
        $this->assertSame(1, PrivacyRetentionHold::query()->count());
        $this->assertSame('Old Member', $record->fresh()->name);

        $preview = app(MemberErasureService::class)->preview($record, false);
        $this->assertContains('email', $preview['anonymise']);
        $this->assertArrayHasKey('payments', $preview['retain']);

        app(MemberErasureService::class)->erase($record, $admin, 'Request completed', false);
        $this->assertSame('Erased member', $record->fresh()->name);
        $this->assertNull($record->fresh()->email);
        $this->assertNotNull(ErasureMarker::query()->where('subject_id', $record->id)->first());

        $record->forceFill(['name' => 'Restored Name', 'email' => 'restored@example.test', 'erased_at' => null])->save();
        $this->artisan('gdpr:apply-erasure-markers')->assertSuccessful();
        $this->assertSame('Erased member', $record->fresh()->name);
    }

    public function test_privacy_dashboard_is_restricted(): void
    {
        $member = User::factory()->create();
        $admin = User::factory()->admin()->create();

        $this->actingAs($member)->get(route('gdpr.index'))->assertForbidden();

        Livewire::actingAs($admin)
            ->test(Index::class)
            ->set('request_type', 'access')
            ->set('received_on', now()->toDateString())
            ->call('saveRequest')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('privacy_requests', ['type' => 'access']);
    }

    public function test_linked_user_export_contains_member_contact_details(): void
    {
        $user = User::factory()->create(['name' => 'Linked Export']);
        app(MemberRegistrar::class)->create([
            'name' => 'Linked Export',
            'email' => 'linked.export@example.test',
        ], ['user_id' => $user->id]);

        $export = app(UserDataExportService::class)->export($user->fresh());

        $this->assertSame('linked.export@example.test', $export['membership_record']['member']['email']);
    }
}

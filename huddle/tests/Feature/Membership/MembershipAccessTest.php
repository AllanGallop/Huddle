<?php

namespace Tests\Feature\Membership;

use App\Livewire\Admin\Members\Import;
use App\Livewire\Admin\Members\Index as MemberRegister;
use App\Livewire\Admin\Members\Show;
use App\Livewire\Membership\Claim;
use App\Livewire\Membership\Renew;
use App\Mail\MemberClaimVerificationMail;
use App\Models\Member;
use App\Models\MemberClaimToken;
use App\Models\MemberImport;
use App\Models\MembershipDocument;
use App\Models\MembershipPayment;
use App\Models\MembershipRenewal;
use App\Models\OrganizationSetting;
use App\Models\User;
use App\Services\Membership\MemberBackfill;
use App\Services\Membership\MemberClaimService;
use App\Services\Membership\MemberImporter;
use App\Services\Membership\MemberRegistrar;
use App\Services\Membership\MembershipAssignmentService;
use App\Services\Membership\RenewalService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class MembershipAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_member_without_account_and_user_without_membership_stay_separate(): void
    {
        $user = User::factory()->create();
        $member = app(MemberRegistrar::class)->create([
            'name' => 'No Account',
            'email' => 'shared@example.test',
        ]);

        $this->assertNull($member->user_id);
        $this->assertNull($user->member);
        $this->assertSame('none', $user->membershipStatus());
        $this->assertSame('none', $member->coverageLabel());
    }

    public function test_backfill_is_idempotent_and_skips_users_without_membership(): void
    {
        User::factory()->create();
        $user = User::factory()->create();
        $period = $this->period();
        app(MembershipAssignmentService::class)->assignToUser($user, $period);

        $report = app(MemberBackfill::class)->apply();

        $this->assertCount(0, $report['created']);
        $this->assertGreaterThan(0, $report['users_without_membership']);
        $this->assertSame(1, Member::query()->count());
    }

    public function test_register_is_permission_controlled_and_hides_nothing_from_admins(): void
    {
        $member = User::factory()->create();
        $admin = User::factory()->admin()->create();

        $this->actingAs($member)->get(route('membership.members.index'))->assertForbidden();

        Livewire::actingAs($admin)
            ->test(MemberRegister::class)
            ->set('name', 'New Person')
            ->set('email', 'new.person@example.test')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('members', [
            'name' => 'New Person',
            'email' => 'new.person@example.test',
            'user_id' => null,
        ]);
    }

    public function test_selected_export_is_private_and_escapes_formulas(): void
    {
        $admin = User::factory()->admin()->create();
        $memberUser = User::factory()->create();
        $record = app(MemberRegistrar::class)->create([
            'name' => '=cmd',
            'telephone' => '07000 111222',
        ], [], $admin);

        $this->actingAs($memberUser)->get(route('membership.members.export'))->assertForbidden();

        $response = $this->actingAs($admin)
            ->withSession(['member_export_ids' => [$record->id]])
            ->get(route('membership.members.export'));

        $response->assertOk();
        $this->assertStringContainsString("'=cmd", $response->streamedContent());
        $this->assertDatabaseHas('audit_events', ['action' => 'members.exported']);
    }

    public function test_import_preview_rejects_invalid_uk_dates_and_does_not_create_accounts(): void
    {
        Mail::fake();
        Storage::fake('local');
        $admin = User::factory()->admin()->create();
        $users = User::query()->count();

        $csv = "\xEF\xBB\xBFmembership_number,name,date_of_birth,email\n"
            ."100,Ada Lovelace,31/02/2024,ada@example.test\n"
            ."\n"
            ."101,Grace Hopper,02/12/2024,shared@example.test\n"
            ."102,Another Person,02/12/2024,shared@example.test\n";

        $import = $this->storeImport($admin, $csv, 'd/m/Y');
        $preview = app(MemberImporter::class)->preview($import);

        $this->assertNotEmpty($preview['preview'][0]['errors']);
        $this->assertSame([], $preview['preview'][1]['errors']);
        $this->assertNotEmpty($preview['preview'][2]['warnings']);

        app(MemberImporter::class)->confirm($import->fresh(), $admin);
        app(MemberImporter::class)->confirm($this->storeImport($admin, $csv, 'd/m/Y'), $admin);

        $this->assertSame($users, User::query()->count());
        $this->assertSame(2, Member::query()->where('email', 'shared@example.test')->count());
        Mail::assertNothingSent();
    }

    public function test_repeat_import_does_not_duplicate_members_or_clear_blanks(): void
    {
        Storage::fake('local');
        $admin = User::factory()->admin()->create();
        $period = $this->period();
        $csv = "membership_number,name,email,telephone,period_name\n200,Kim,kim@example.test,555,{$period->name}\n";
        $blank = "membership_number,name,email,telephone,period_name\n200,Kim,,,{$period->name}\n";

        app(MemberImporter::class)->confirm($this->storeImport($admin, $csv, 'Y-m-d'), $admin);
        app(MemberImporter::class)->confirm($this->storeImport($admin, $blank, 'Y-m-d'), $admin);

        $member = Member::query()->where('membership_number', '200')->firstOrFail();
        $this->assertSame('kim@example.test', $member->email);
        $this->assertSame('555', $member->telephone);
        $this->assertSame(1, $member->assignments()->count());
        $this->assertSame(0, MembershipPayment::query()->count());
    }

    public function test_import_page_does_not_use_the_invitation_flow(): void
    {
        Storage::fake('local');
        $admin = User::factory()->admin()->create();

        Livewire::actingAs($admin)
            ->test(Import::class)
            ->set('upload', UploadedFile::fake()->createWithContent('members.csv', "membership_number,name\n300,Import Person\n"))
            ->call('preview')
            ->call('confirm')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('members', ['membership_number' => '300']);
        $this->assertDatabaseMissing('users', ['name' => 'Import Person']);
    }

    public function test_matching_details_send_a_verification_email_without_revealing_the_record(): void
    {
        Mail::fake();
        config(['membership.mail_enabled' => true]);
        $admin = User::factory()->admin()->create();
        $record = app(MemberRegistrar::class)->create([
            'name' => 'Claim Person',
            'email' => 'claim.person@example.test',
            'date_of_birth' => '1980-04-02',
            'telephone' => '07000 999888',
        ]);

        Livewire::test(Claim::class)
            ->set('name', 'Claim Person')
            ->set('date_of_birth', '1980-04-02')
            ->set('email', 'wrong@example.test')
            ->call('lookup')
            ->assertDontSee('claim.person@example.test')
            ->assertDontSee('07000 999888');

        Mail::assertNothingSent();

        Livewire::test(Claim::class)
            ->set('name', 'Claim Person')
            ->set('date_of_birth', '1980-04-02')
            ->set('email', 'claim.person@example.test')
            ->call('lookup')
            ->assertSee('verification message has been sent')
            ->assertDontSee('07000 999888');

        Mail::assertSent(MemberClaimVerificationMail::class);
        $this->assertSame(1, MemberClaimToken::query()->count());
        $this->assertDatabaseHas('audit_events', ['action' => 'member.claim_sent']);

        Livewire::actingAs($admin)
            ->test(Show::class, ['member' => $record])
            ->call('createClaimLink')
            ->assertHasNoErrors()
            ->assertSee('membership/claim/');
    }

    public function test_claim_tokens_expire_and_cannot_be_reused(): void
    {
        config(['membership.mail_enabled' => true]);
        $record = app(MemberRegistrar::class)->create([
            'name' => 'Token Person',
            'email' => 'token.person@example.test',
            'date_of_birth' => '1975-01-01',
        ]);
        $issued = app(MemberClaimService::class)->issue($record);

        $this->assertNotNull(app(MemberClaimService::class)->peekToken($issued['token']));
        $this->assertNotNull(app(MemberClaimService::class)->consumeToken($issued['token']));
        $this->assertNull(app(MemberClaimService::class)->consumeToken($issued['token']));

        $again = app(MemberClaimService::class)->issue($record);
        MemberClaimToken::query()->update(['expires_at' => now()->subMinute()]);
        $this->assertNull(app(MemberClaimService::class)->peekToken($again['token']));
    }

    public function test_claim_lookup_is_throttled_and_a_second_account_link_fails(): void
    {
        config([
            'membership.mail_enabled' => false,
            'membership.claim_lookup_per_minute' => 1,
        ]);

        $first = app(MemberClaimService::class)->lookup('Nobody', '1990-01-01', 'nobody@example.test', 'throttle-key');
        $second = app(MemberClaimService::class)->lookup('Nobody', '1990-01-01', 'nobody@example.test', 'throttle-key');

        $this->assertSame('assisted', $first);
        $this->assertSame('throttled', $second);

        config(['membership.mail_enabled' => true]);
        $record = app(MemberRegistrar::class)->create([
            'name' => 'Once Only',
            'email' => 'once.only@example.test',
            'date_of_birth' => '1988-08-08',
        ]);
        $issued = app(MemberClaimService::class)->issue($record);
        $claims = app(MemberClaimService::class);
        $claims->createAccount($record, 'password-password', $issued['token']);

        $this->expectException(ValidationException::class);
        $claims->createAccount($record->fresh(), 'password-password', $issued['token']);
    }

    public function test_linking_an_existing_account_does_not_replace_its_email(): void
    {
        $record = app(MemberRegistrar::class)->create([
            'name' => 'Link Me',
            'email' => 'member.mail@example.test',
            'date_of_birth' => '1970-03-03',
        ]);
        $user = User::factory()->create([
            'email' => 'account.mail@example.test',
        ]);
        $issued = app(MemberClaimService::class)->issue($record);

        $this->actingAs($user);
        app(MemberClaimService::class)->linkAuthenticatedAccount($record, $user, $issued['token']);

        $this->assertSame($user->id, $record->fresh()->user_id);
        $this->assertSame('account.mail@example.test', $user->fresh()->email);
        $this->assertSame('member.mail@example.test', $record->fresh()->email);
        $this->assertNull($user->fresh()->two_factor_confirmed_at);
    }

    public function test_shared_or_missing_email_is_not_sent_a_claim_message(): void
    {
        Mail::fake();
        config(['membership.mail_enabled' => true]);
        app(MemberRegistrar::class)->create([
            'name' => 'Shared One',
            'email' => 'house@example.test',
            'date_of_birth' => '1960-01-01',
        ]);
        app(MemberRegistrar::class)->create([
            'name' => 'Shared Two',
            'email' => 'house@example.test',
            'date_of_birth' => '1962-01-01',
        ]);
        app(MemberRegistrar::class)->create([
            'name' => 'No Email',
            'date_of_birth' => '1964-01-01',
        ]);

        $this->assertSame('assisted', app(MemberClaimService::class)->lookup('Shared One', '1960-01-01', 'house@example.test', 'shared'));
        $this->assertSame('assisted', app(MemberClaimService::class)->lookup('No Email', '1964-01-01', 'missing@example.test', 'missing'));
        Mail::assertNothingSent();
    }

    public function test_assisted_renewal_records_the_actor_and_optional_consent_is_not_required(): void
    {
        $admin = User::factory()->admin()->create();
        $record = app(MemberRegistrar::class)->create([
            'name' => 'Renewed Person',
            'email' => 'renewed@example.test',
        ]);
        $period = $this->period(paymentRequired: false);
        MembershipDocument::query()->create([
            'document_key' => 'membership_rules',
            'version' => '2.0',
            'title' => 'Membership rules',
            'body' => 'Rules text',
            'required_for_renewal' => true,
            'is_active' => true,
        ]);

        $users = User::query()->count();
        $renewal = app(RenewalService::class)->recordAssisted($record, $period, $admin, 'Confirmed on the telephone');

        $this->assertSame('completed', $renewal->state);
        $this->assertSame($admin->id, $renewal->acknowledgements()->first()->actor_user_id);
        $this->assertSame('2.0', $renewal->acknowledgements()->first()->document_version);
        $this->assertSame($users, User::query()->count());
        $this->assertNull($record->communicationPreferences()->first());
        $this->assertSame('active', $record->fresh()->coverageLabel());
    }

    public function test_online_renewal_page_requires_a_linked_member(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->get(route('membership.renew'))->assertForbidden();

        $period = MembershipRenewal::query()->create([
            'name' => 'Open',
            'start_date' => now()->startOfYear()->toDateString(),
            'end_date' => now()->endOfYear()->toDateString(),
            'opens_on' => now()->subDay()->toDateString(),
            'closes_on' => now()->addMonth()->toDateString(),
            'self_service_enabled' => true,
            'payment_required' => false,
        ]);
        app(MembershipAssignmentService::class)->assignToUser($user, MembershipRenewal::query()->create([
            'name' => 'Old',
            'start_date' => now()->subYears(3)->toDateString(),
            'end_date' => now()->subYears(2)->toDateString(),
        ]));

        Livewire::actingAs($user->fresh())
            ->test(Renew::class)
            ->assertSee($period->name)
            ->call('pay')
            ->assertHasErrors('payment');

        OrganizationSetting::instance()->forceFill([
            'membership_new_fee_minor' => 0,
            'membership_existing_fee_minor' => 0,
        ])->save();

        Livewire::actingAs($user->fresh())
            ->test(Renew::class)
            ->call('saveDetails')
            ->call('pay')
            ->assertHasNoErrors();

        $this->assertSame('completed', $user->fresh()->member->renewals()->first()->state);
    }

    public function test_dashboard_notifies_a_linked_member_when_the_year_is_unpaid(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->get(route('dashboard'))->assertDontSee('Membership payment is due');

        $record = app(MemberRegistrar::class)->create([
            'name' => 'Due Person',
            'email' => 'due.person@example.test',
            'date_of_birth' => '1972-06-06',
        ]);
        $record->forceFill(['user_id' => $user->id])->save();
        MembershipRenewal::query()->create([
            'name' => 'This year',
            'start_date' => now()->startOfYear()->toDateString(),
            'end_date' => now()->endOfYear()->toDateString(),
            'opens_on' => now()->subDay()->toDateString(),
            'closes_on' => now()->addMonth()->toDateString(),
            'payment_required' => true,
            'self_service_enabled' => true,
        ]);

        $this->actingAs($user->fresh())
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Membership payment is due')
            ->assertSee('This year')
            ->assertSee('GBP 20.00')
            ->assertSee('New member rate.');
    }

    private function period(bool $paymentRequired = false): MembershipRenewal
    {
        return MembershipRenewal::query()->create([
            'name' => 'Period '.uniqid(),
            'start_date' => now()->startOfYear()->toDateString(),
            'end_date' => now()->endOfYear()->toDateString(),
            'opens_on' => now()->subDay()->toDateString(),
            'closes_on' => now()->addMonth()->toDateString(),
            'fee_minor' => 1500,
            'currency' => 'GBP',
            'payment_required' => $paymentRequired,
            'self_service_enabled' => true,
        ]);
    }

    private function storeImport(User $admin, string $csv, string $format): MemberImport
    {
        $path = 'member-imports/'.uniqid().'.csv';
        Storage::disk('local')->put($path, $csv);

        return MemberImport::query()->create([
            'user_id' => $admin->id,
            'original_filename' => 'members.csv',
            'stored_path' => $path,
            'status' => 'uploaded',
            'date_format' => $format,
            'expires_at' => now()->addHour(),
        ]);
    }
}

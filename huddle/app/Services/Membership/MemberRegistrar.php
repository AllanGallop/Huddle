<?php

namespace App\Services\Membership;

use App\Models\Member;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class MemberRegistrar
{
    public function __construct(private AuditLogger $audit) {}

    /**
     * @param  array<string, mixed>  $contact
     * @param  array<string, mixed>  $admin
     */
    public function create(array $contact, array $admin = [], ?User $actor = null): Member
    {
        return DB::transaction(function () use ($contact, $admin, $actor) {
            $member = new Member($this->onlyContact($contact));
            $member->forceFill([
                'membership_number' => $admin['membership_number'] ?? 'pending-'.Str::uuid(),
                'lifecycle' => $admin['lifecycle'] ?? Member::LIFECYCLE_CURRENT,
                'renewal_eligibility' => $admin['renewal_eligibility'] ?? Member::ELIGIBLE,
                'renewal_restriction_reason' => $admin['renewal_restriction_reason'] ?? null,
                'import_source' => $admin['import_source'] ?? null,
                'imported_at' => $admin['imported_at'] ?? null,
                'user_id' => $admin['user_id'] ?? null,
            ]);
            $member->save();

            if (! isset($admin['membership_number'])) {
                $member->forceFill([
                    'membership_number' => $this->generatedNumber($member),
                ])->save();
            }

            $this->audit->record($actor, 'member.created', $member, [
                'fields' => array_keys($member->getAttributes()),
            ]);

            return $member;
        });
    }

    /**
     * @param  array<string, mixed>  $contact
     */
    public function updateContact(Member $member, array $contact, ?User $actor = null, bool $overwriteBlanks = false): Member
    {
        $incoming = $this->onlyContact($contact);

        if (! $overwriteBlanks) {
            $incoming = array_filter(
                $incoming,
                fn (mixed $value): bool => $value !== null && $value !== '',
            );
        }

        $member->fill($incoming);
        $changed = array_keys($member->getDirty());
        $member->save();

        if ($changed !== []) {
            $this->audit->record($actor, 'member.updated', $member, [
                'fields' => $changed,
            ]);
        }

        return $member;
    }

    public function updateLifecycle(Member $member, string $lifecycle, User $actor): Member
    {
        if (! in_array($lifecycle, Member::LIFECYCLES, true)) {
            throw ValidationException::withMessages([
                'lifecycle' => __('Choose a valid membership lifecycle.'),
            ]);
        }

        $member->forceFill(['lifecycle' => $lifecycle])->save();
        $this->audit->record($actor, 'member.lifecycle_changed', $member, [
            'lifecycle' => $lifecycle,
        ]);

        return $member;
    }

    public function updateEligibility(Member $member, string $eligibility, ?string $reason, User $actor): Member
    {
        if (! in_array($eligibility, [Member::ELIGIBLE, Member::RESTRICTED], true)) {
            throw ValidationException::withMessages([
                'renewal_eligibility' => __('Choose a valid renewal eligibility.'),
            ]);
        }

        if ($eligibility === Member::RESTRICTED && ! filled($reason)) {
            throw ValidationException::withMessages([
                'renewal_restriction_reason' => __('A restriction needs a reason.'),
            ]);
        }

        $member->forceFill([
            'renewal_eligibility' => $eligibility,
            'renewal_restriction_reason' => $eligibility === Member::RESTRICTED ? $reason : null,
        ])->save();

        $this->audit->record($actor, 'member.eligibility_changed', $member, [
            'eligibility' => $eligibility,
        ]);

        return $member;
    }

    public function linkUser(Member $member, User $user, User $actor, string $verification): Member
    {
        return DB::transaction(function () use ($member, $user, $actor, $verification) {
            $member = Member::query()->whereKey($member->id)->lockForUpdate()->firstOrFail();

            if ($member->user_id !== null) {
                throw ValidationException::withMessages([
                    'user_id' => __('This membership is already linked to an account.'),
                ]);
            }

            if (Member::query()->where('user_id', $user->id)->lockForUpdate()->exists()) {
                throw ValidationException::withMessages([
                    'user_id' => __('That account is already linked to a membership.'),
                ]);
            }

            $member->forceFill(['user_id' => $user->id])->save();
            $member->assignments()->whereNull('user_id')->update(['user_id' => $user->id]);

            $this->audit->record($actor, 'member.linked', $member, [
                'user_id' => $user->id,
                'verification' => Str::limit(trim($verification), 500),
                'emails_match' => filled($member->email) && strcasecmp((string) $member->email, $user->email) === 0,
            ]);

            return $member;
        });
    }

    public function unlinkUser(Member $member, User $actor, string $verification): Member
    {
        return DB::transaction(function () use ($member, $actor, $verification) {
            $userId = $member->user_id;
            $member->assignments()->update(['user_id' => null]);
            $member->forceFill(['user_id' => null])->save();

            $this->audit->record($actor, 'member.unlinked', $member, [
                'user_id' => $userId,
                'verification' => Str::limit(trim($verification), 500),
            ]);

            return $member;
        });
    }

    public function confirmDetails(Member $member, ?User $actor = null): Member
    {
        $member->forceFill(['details_confirmed_at' => now()])->save();
        $this->audit->record($actor, 'member.details_confirmed', $member);

        return $member;
    }

    /**
     * @param  array<string, mixed>  $contact
     * @return array<string, mixed>
     */
    public function onlyContact(array $contact): array
    {
        $contact = array_intersect_key($contact, array_flip(Member::CONTACT_FIELDS));

        if (isset($contact['name']) && is_string($contact['name'])) {
            $contact['name'] = preg_replace('/\s+/', ' ', trim($contact['name'])) ?? trim($contact['name']);
        }

        if (isset($contact['email']) && is_string($contact['email'])) {
            $contact['email'] = trim($contact['email']) === '' ? null : mb_strtolower(trim($contact['email']));
        }

        foreach (['date_of_birth', 'joined_on'] as $date) {
            if (array_key_exists($date, $contact) && $contact[$date] === '') {
                $contact[$date] = null;
            }
        }

        return $contact;
    }

    private function generatedNumber(Member $member): string
    {
        $prefix = (string) config('membership.number_prefix', 'M');
        $candidate = $prefix.str_pad((string) $member->id, 6, '0', STR_PAD_LEFT);

        $taken = Member::query()
            ->where('membership_number', $candidate)
            ->whereKeyNot($member->id)
            ->exists();

        return $taken
            ? $prefix.$member->id.'-'.Str::lower(Str::random(4))
            : $candidate;
    }
}

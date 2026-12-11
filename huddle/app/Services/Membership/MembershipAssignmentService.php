<?php

namespace App\Services\Membership;

use App\Models\Member;
use App\Models\MembershipRenewal;
use App\Models\MembershipRenewalAssignment;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MembershipAssignmentService
{
    public function __construct(private MemberRegistrar $members) {}

    public function ensureMemberForUser(User $user): Member
    {
        $existing = Member::query()->where('user_id', $user->id)->first();

        if ($existing !== null) {
            return $existing;
        }

        if (strcasecmp($user->email, (string) config('gdpr.placeholder_email')) === 0) {
            throw ValidationException::withMessages([
                'user_id' => __('The placeholder account cannot become a member.'),
            ]);
        }

        return $this->members->create([
            'name' => $user->name,
            'email' => $user->email,
        ], [
            'user_id' => $user->id,
            'lifecycle' => Member::LIFECYCLE_CURRENT,
            'renewal_eligibility' => Member::ELIGIBLE,
        ]);
    }

    public function assign(Member $member, MembershipRenewal $period, ?User $user = null): MembershipRenewalAssignment
    {
        return DB::transaction(function () use ($member, $period, $user) {
            $existing = MembershipRenewalAssignment::query()
                ->where('member_id', $member->id)
                ->where('membership_renewal_id', $period->id)
                ->first();

            if ($existing !== null) {
                if ($existing->user_id === null && ($user?->id ?? $member->user_id) !== null) {
                    $existing->user_id = $user?->id ?? $member->user_id;
                    $existing->save();
                }

                return $existing;
            }

            return MembershipRenewalAssignment::query()->create([
                'member_id' => $member->id,
                'user_id' => $user?->id ?? $member->user_id,
                'membership_renewal_id' => $period->id,
            ]);
        });
    }

    public function assignToUser(User $user, MembershipRenewal $period): MembershipRenewalAssignment
    {
        $member = $this->ensureMemberForUser($user);

        return $this->assign($member, $period, $user);
    }
}

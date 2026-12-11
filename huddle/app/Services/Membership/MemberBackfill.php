<?php

namespace App\Services\Membership;

use App\Models\Member;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class MemberBackfill
{
    public function __construct(private AuditLogger $audit) {}

    /**
     * @return array{
     *     created: list<array{user_id: int, name: string, membership_number: ?string}>,
     *     linked: list<array{user_id: int, member_id: int}>,
     *     skipped_placeholder: list<array{user_id: int, name: string}>,
     *     ambiguous: list<array{user_id: int, assignment_id: int, reason: string}>,
     *     users_without_membership: int
     * }
     */
    public function apply(bool $dryRun = false): array
    {
        $report = [
            'created' => [],
            'linked' => [],
            'skipped_placeholder' => [],
            'ambiguous' => [],
            'users_without_membership' => User::query()->whereDoesntHave('membershipRenewalAssignments')->count(),
        ];

        if (! Schema::hasTable('members')) {
            return $this->planBeforeSchema($report);
        }

        $placeholder = mb_strtolower((string) config('gdpr.placeholder_email'));
        $hasMemberColumn = Schema::hasColumn('membership_renewal_assignments', 'member_id');

        $users = User::query()
            ->whereHas('membershipRenewalAssignments')
            ->with(['membershipRenewalAssignments', 'member'])
            ->orderBy('id')
            ->get();

        foreach ($users as $user) {
            if (mb_strtolower($user->email) === $placeholder) {
                $report['skipped_placeholder'][] = [
                    'user_id' => $user->id,
                    'name' => $user->name,
                ];

                continue;
            }

            if ($user->member !== null) {
                if (! $dryRun && $hasMemberColumn) {
                    $this->linkAssignments($user->member, $user, $report);
                } else {
                    $report['linked'][] = [
                        'user_id' => $user->id,
                        'member_id' => $user->member->id,
                    ];
                }

                continue;
            }

            $number = null;

            if (! $dryRun) {
                $member = DB::transaction(function () use ($user) {
                    return $this->createFromUser($user);
                });
                $number = $member->membership_number;

                if ($hasMemberColumn) {
                    $this->linkAssignments($member, $user, $report);
                }
            }

            $report['created'][] = [
                'user_id' => $user->id,
                'name' => $user->name,
                'membership_number' => $number,
            ];
        }

        if (! $dryRun && $report['created'] !== []) {
            $this->audit->record(null, 'members.backfill', null, [
                'created' => count($report['created']),
                'skipped_placeholder' => count($report['skipped_placeholder']),
                'ambiguous' => count($report['ambiguous']),
            ]);
        }

        return $report;
    }

    /**
     * @param  array<string, mixed>  $report
     * @return array<string, mixed>
     */
    private function planBeforeSchema(array $report): array
    {
        $placeholder = mb_strtolower((string) config('gdpr.placeholder_email'));

        User::query()
            ->whereHas('membershipRenewalAssignments')
            ->orderBy('id')
            ->each(function (User $user) use (&$report, $placeholder): void {
                if (mb_strtolower($user->email) === $placeholder) {
                    $report['skipped_placeholder'][] = [
                        'user_id' => $user->id,
                        'name' => $user->name,
                    ];

                    return;
                }

                $report['created'][] = [
                    'user_id' => $user->id,
                    'name' => $user->name,
                    'membership_number' => null,
                ];
            });

        return $report;
    }

    private function createFromUser(User $user): Member
    {
        $member = new Member([
            'name' => preg_replace('/\s+/', ' ', trim($user->name)) ?: $user->name,
            'email' => $user->email,
        ]);
        $member->forceFill([
            'lifecycle' => Member::LIFECYCLE_CURRENT,
            'renewal_eligibility' => Member::ELIGIBLE,
            'user_id' => $user->id,
            'membership_number' => 'pending-'.Str::uuid(),
        ]);
        $member->save();
        $member->forceFill([
            'membership_number' => $this->numberFor($member),
        ])->save();

        return $member;
    }

    private function numberFor(Member $member): string
    {
        $prefix = (string) config('membership.number_prefix', 'M');
        $candidate = $prefix.str_pad((string) $member->id, 6, '0', STR_PAD_LEFT);

        $taken = Member::query()
            ->where('membership_number', $candidate)
            ->whereKeyNot($member->id)
            ->exists();

        if ($taken) {
            return $prefix.$member->id.'-'.Str::lower(Str::random(4));
        }

        return $candidate;
    }

    /**
     * @param  array<string, mixed>  $report
     */
    private function linkAssignments(Member $member, User $user, array &$report): void
    {
        foreach ($user->membershipRenewalAssignments as $assignment) {
            if ($assignment->member_id !== null && (int) $assignment->member_id !== (int) $member->id) {
                $report['ambiguous'][] = [
                    'user_id' => $user->id,
                    'assignment_id' => $assignment->id,
                    'reason' => 'Assignment already belongs to a different member.',
                ];

                continue;
            }

            if ((int) $assignment->member_id === (int) $member->id) {
                continue;
            }

            $assignment->member_id = $member->id;
            $assignment->save();
            $report['linked'][] = [
                'user_id' => $user->id,
                'member_id' => $member->id,
            ];
        }
    }
}

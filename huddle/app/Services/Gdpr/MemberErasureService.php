<?php

namespace App\Services\Gdpr;

use App\Models\ErasureMarker;
use App\Models\Member;
use App\Models\PrivacyExport;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\UserDataErasureService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class MemberErasureService
{
    public function __construct(
        private AuditLogger $audit,
        private UserDataErasureService $users,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function preview(Member $member, bool $includeAccount): array
    {
        $member->loadCount(['assignments', 'payments', 'renewals']);

        return [
            'member_id' => $member->id,
            'has_account' => $member->user_id !== null,
            'anonymise' => [
                'name',
                'date_of_birth',
                'email',
                'telephone',
                'address',
                'emergency_contact',
            ],
            'retain' => [
                'coverage_periods' => $member->assignments_count,
                'payments' => $member->payments_count,
                'renewal_workflow_rows' => $member->renewals_count,
                'reason' => 'Financial and coverage history stays linked by internal id after personal details are removed.',
            ],
            'delete' => [
                'claim_tokens',
                'private_exports',
            ],
            'account' => $includeAccount && $member->user_id !== null
                ? 'The linked Huddle account will be erased and its activity reassigned to the placeholder account.'
                : 'The linked Huddle account, if any, will be unlinked and left in place.',
        ];
    }

    public function erase(Member $member, User $actor, string $justification, bool $includeAccount = false): void
    {
        DB::transaction(function () use ($member, $actor, $includeAccount): void {
            $member = Member::query()->whereKey($member->id)->lockForUpdate()->firstOrFail();

            if ($member->erased_at !== null) {
                return;
            }

            $user = $member->user;

            $member->claimTokens()->delete();
            $this->deleteExports($member);

            $member->forceFill([
                'name' => 'Erased member',
                'date_of_birth' => null,
                'email' => null,
                'telephone' => null,
                'address_line_1' => null,
                'address_line_2' => null,
                'locality' => null,
                'region' => null,
                'postal_code' => null,
                'country' => null,
                'emergency_contact_name' => null,
                'emergency_contact_relationship' => null,
                'emergency_contact_telephone' => null,
                'renewal_restriction_reason' => null,
                'import_source' => null,
                'membership_number' => 'ERASED-'.$member->id,
                'erased_at' => now(),
                'user_id' => null,
            ])->save();

            $member->assignments()->update(['user_id' => null]);

            ErasureMarker::query()->updateOrCreate(
                ['subject_type' => $member->getMorphClass(), 'subject_id' => $member->id],
                ['action' => 'anonymised', 'created_at' => now()],
            );

            $this->audit->record($actor, 'member.erased', $member, [
                'include_account' => $includeAccount,
            ]);

            if ($includeAccount && $user instanceof User) {
                $this->users->erase($user);
            }
        });
    }

    public function applyMarkers(): int
    {
        $count = 0;

        ErasureMarker::query()
            ->where('subject_type', (new Member)->getMorphClass())
            ->orderBy('id')
            ->each(function (ErasureMarker $marker) use (&$count): void {
                $member = Member::query()->find($marker->subject_id);

                if ($member === null || $member->erased_at !== null) {
                    return;
                }

                $member->forceFill([
                    'name' => 'Erased member',
                    'date_of_birth' => null,
                    'email' => null,
                    'telephone' => null,
                    'address_line_1' => null,
                    'address_line_2' => null,
                    'locality' => null,
                    'region' => null,
                    'postal_code' => null,
                    'country' => null,
                    'emergency_contact_name' => null,
                    'emergency_contact_relationship' => null,
                    'emergency_contact_telephone' => null,
                    'membership_number' => 'ERASED-'.$member->id,
                    'erased_at' => $marker->created_at ?? now(),
                    'user_id' => null,
                ])->save();
                $count++;
            });

        return $count;
    }

    private function deleteExports(Member $member): void
    {
        PrivacyExport::query()->where('member_id', $member->id)->each(function (PrivacyExport $export): void {
            Storage::disk('local')->delete($export->stored_path);
            $export->delete();
        });
    }
}

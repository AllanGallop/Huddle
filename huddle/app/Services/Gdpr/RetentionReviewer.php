<?php

namespace App\Services\Gdpr;

use App\Models\Member;
use App\Models\PrivacyRetentionDecision;
use App\Models\PrivacyRetentionHold;
use App\Models\PrivacyRetentionRule;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Support\Carbon;

class RetentionReviewer
{
    public function __construct(private AuditLogger $audit) {}

    /**
     * @return list<array{rule_id: int, category: string, subject_type: string, subject_id: int, due_on: string, reason: string, held: bool}>
     */
    public function preview(): array
    {
        $rows = [];

        PrivacyRetentionRule::query()
            ->where('enabled', true)
            ->whereNotNull('approved_at')
            ->orderBy('id')
            ->each(function (PrivacyRetentionRule $rule) use (&$rows): void {
                if ($rule->category !== 'members') {
                    return;
                }

                Member::query()->orderBy('id')->each(function (Member $member) use ($rule, &$rows): void {
                    $started = $this->clock($member, $rule->clock_event);

                    if ($started === null) {
                        return;
                    }

                    $due = $started->copy()->addDays($rule->days);

                    if ($due->isFuture()) {
                        return;
                    }

                    $held = PrivacyRetentionHold::query()
                        ->where('subject_type', $member->getMorphClass())
                        ->where('subject_id', $member->id)
                        ->whereNull('released_at')
                        ->exists();

                    $rows[] = [
                        'rule_id' => $rule->id,
                        'category' => $rule->category,
                        'subject_type' => $member->getMorphClass(),
                        'subject_id' => $member->id,
                        'due_on' => $due->toDateString(),
                        'reason' => 'Clock "'.$rule->clock_event.'" started '.$started->toDateString().' and the configured '.$rule->days.' days have passed.',
                        'held' => $held,
                    ];
                });
            });

        return $rows;
    }

    public function decide(PrivacyRetentionRule $rule, Member $member, string $decision, string $justification, User $reviewer): PrivacyRetentionDecision
    {
        $record = PrivacyRetentionDecision::query()->create([
            'category' => $rule->category,
            'subject_type' => $member->getMorphClass(),
            'subject_id' => $member->id,
            'decision' => $decision,
            'justification' => $justification,
            'reviewer_user_id' => $reviewer->id,
        ]);

        $this->audit->record($reviewer, 'retention.decided', $record, [
            'decision' => $decision,
            'member_id' => $member->id,
        ]);

        return $record;
    }

    public function hold(Member $member, string $reason, User $actor, ?int $requestId = null): PrivacyRetentionHold
    {
        $hold = PrivacyRetentionHold::query()->create([
            'subject_type' => $member->getMorphClass(),
            'subject_id' => $member->id,
            'reason' => $reason,
            'privacy_request_id' => $requestId,
            'placed_by' => $actor->id,
        ]);

        $this->audit->record($actor, 'retention.held', $hold, [
            'member_id' => $member->id,
        ]);

        return $hold;
    }

    private function clock(Member $member, string $event): ?Carbon
    {
        $value = match ($event) {
            'created_at' => $member->created_at,
            'imported_at' => $member->imported_at,
            'details_confirmed_at' => $member->details_confirmed_at,
            'erased_at' => $member->erased_at,
            default => null,
        };

        return $value instanceof Carbon ? $value : ($value ? Carbon::parse($value) : null);
    }
}

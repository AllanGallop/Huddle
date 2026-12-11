<?php

namespace App\Services\Membership;

use App\Models\Member;
use App\Models\MemberAcknowledgement;
use App\Models\MemberCommunicationPreference;
use App\Models\MemberRenewal;
use App\Models\MembershipDocument;
use App\Models\MembershipPayment;
use App\Models\MembershipRenewal;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RenewalService
{
    public function __construct(
        private AuditLogger $audit,
        private MembershipAssignmentService $assignments,
        private MemberRegistrar $members,
        private MembershipRate $rates,
    ) {}

    public function open(Member $member, MembershipRenewal $period): MemberRenewal
    {
        return MemberRenewal::query()->firstOrCreate(
            [
                'member_id' => $member->id,
                'membership_renewal_id' => $period->id,
            ],
            [
                'state' => MemberRenewal::DRAFT,
                'donation_minor' => 0,
            ],
        );
    }

    public function confirmDetails(MemberRenewal $renewal, array $contact, ?User $actor = null): MemberRenewal
    {
        $renewal->loadMissing('member');
        $this->members->updateContact($renewal->member, $contact, $actor);
        $this->members->confirmDetails($renewal->member, $actor);

        if ($renewal->state === MemberRenewal::DRAFT) {
            $renewal->state = MemberRenewal::DETAILS_CONFIRMED;
        }

        $renewal->details_confirmed_at = now();
        $renewal->save();

        return $renewal;
    }

    public function acknowledge(
        MemberRenewal $renewal,
        MembershipDocument $document,
        User $actor,
        string $method,
        ?string $confirmationNote = null,
    ): MemberAcknowledgement {
        if ($method === 'assisted' && (! filled($confirmationNote))) {
            throw ValidationException::withMessages([
                'confirmation_note' => __('Record how the member confirmed this declaration.'),
            ]);
        }

        $acknowledgement = MemberAcknowledgement::query()->updateOrCreate(
            [
                'member_renewal_id' => $renewal->id,
                'document_key' => $document->document_key,
                'document_version' => $document->version,
            ],
            [
                'member_id' => $renewal->member_id,
                'membership_document_id' => $document->id,
                'acknowledged_at' => now(),
                'actor_user_id' => $actor->id,
                'method' => $method,
                'confirmation_note' => $confirmationNote,
            ],
        );

        $this->audit->record($actor, 'renewal.acknowledgement', $renewal, [
            'document_key' => $document->document_key,
            'document_version' => $document->version,
            'method' => $method,
        ]);

        $this->refreshState($renewal->fresh());

        return $acknowledgement;
    }

    public function setDonation(MemberRenewal $renewal, int $donationMinor): MemberRenewal
    {
        $renewal->donation_minor = max(0, $donationMinor);
        $renewal->save();

        return $renewal;
    }

    public function setCommunicationPreference(Member $member, bool $granted, ?User $actor, ?string $version = null): MemberCommunicationPreference
    {
        $preference = MemberCommunicationPreference::query()->firstOrNew([
            'member_id' => $member->id,
            'purpose' => 'communications',
        ]);

        $preference->granted = $granted;
        $preference->version = $version;
        $preference->actor_user_id = $actor?->id;
        $preference->granted_at = $granted ? now() : $preference->granted_at;
        $preference->withdrawn_at = $granted ? null : now();
        $preference->save();

        $this->audit->record($actor, $granted ? 'consent.granted' : 'consent.withdrawn', $member, [
            'purpose' => 'communications',
        ]);

        return $preference;
    }

    public function requirementsMet(MemberRenewal $renewal): bool
    {
        $renewal->loadMissing('member', 'period', 'acknowledgements', 'payments');

        if ($renewal->details_confirmed_at === null && $renewal->member->details_confirmed_at === null) {
            return false;
        }

        $required = MembershipDocument::query()
            ->where('is_active', true)
            ->where('required_for_renewal', true)
            ->get()
            ->groupBy('document_key')
            ->map(fn ($documents) => $documents->sortByDesc('id')->first());

        foreach ($required as $document) {
            $acknowledged = $renewal->acknowledgements->contains(
                fn (MemberAcknowledgement $acknowledgement): bool => $acknowledgement->document_key === $document->document_key
                    && $acknowledgement->document_version === $document->version
                    && $acknowledgement->actor_user_id !== null,
            );

            if (! $acknowledged) {
                return false;
            }
        }

        if ($renewal->period->payment_required) {
            $paid = $renewal->payments
                ->where('kind', MembershipPayment::FEE)
                ->where('status', MembershipPayment::PAID)
                ->sum('amount_minor');

            if ($paid < $this->rates->dueMinor($renewal->member, $renewal->period)) {
                return false;
            }
        }

        return true;
    }

    public function complete(MemberRenewal $renewal, string $method, ?User $actor, ?string $confirmationNote = null): MemberRenewal
    {
        return DB::transaction(function () use ($renewal, $method, $actor, $confirmationNote) {
            $locked = MemberRenewal::query()->whereKey($renewal->id)->lockForUpdate()->firstOrFail();

            if ($locked->state === MemberRenewal::COMPLETED) {
                return $locked;
            }

            $member = Member::query()->whereKey($locked->member_id)->lockForUpdate()->firstOrFail();

            if (! $member->canRenew()) {
                $locked->state = MemberRenewal::NEEDS_REVIEW;
                $locked->save();
                $this->audit->record($actor, 'renewal.needs_review', $locked, [
                    'reason' => 'eligibility',
                ]);

                return $locked;
            }

            if (! $this->requirementsMet($locked)) {
                throw ValidationException::withMessages([
                    'renewal' => __('This renewal still has outstanding requirements.'),
                ]);
            }

            if ($method === 'assisted' && ! filled($confirmationNote)) {
                throw ValidationException::withMessages([
                    'confirmation_note' => __('Record how the member confirmed the renewal.'),
                ]);
            }

            $this->assignments->assign($member, $locked->period, $member->user);

            $locked->forceFill([
                'state' => MemberRenewal::COMPLETED,
                'completed_at' => now(),
                'method' => $method,
                'administered_by' => $method === 'assisted' ? $actor?->id : $locked->administered_by,
                'confirmation_note' => $confirmationNote,
            ])->save();

            $this->audit->record($actor, 'renewal.completed', $locked, [
                'method' => $method,
                'period_id' => $locked->membership_renewal_id,
            ]);

            return $locked;
        });
    }

    public function recordAssisted(
        Member $member,
        MembershipRenewal $period,
        User $actor,
        string $note,
        string $paymentMethod = 'cash',
        ?string $reference = null,
        ?int $amountMinor = null,
    ): MemberRenewal {
        $renewal = $this->prepareAssisted($member, $period, $actor, $note);

        if ($period->payment_required) {
            app(ManualPaymentService::class)->record(
                $renewal,
                $paymentMethod,
                $amountMinor ?? $this->rates->dueMinor($member, $period),
                MembershipPayment::FEE,
                $actor,
                $reference,
                $paymentMethod === 'waiver' ? $note : null,
                now()->toDateString(),
            );
        }

        return $this->complete($renewal->fresh(), 'assisted', $actor, $note);
    }

    public function markPaid(
        Member $member,
        MembershipRenewal $period,
        User $actor,
        string $method,
        ?string $reference = null,
    ): MemberRenewal {
        $note = 'Marked paid by an administrator';
        $quote = $this->rates->quote($member, $period);

        if ($this->rates->isPaid($member, $period)) {
            $existing = MemberRenewal::query()
                ->where('member_id', $member->id)
                ->where('membership_renewal_id', $period->id)
                ->first();

            if ($existing?->state === MemberRenewal::COMPLETED) {
                return $existing;
            }
        }

        $renewal = $this->prepareAssisted($member, $period, $actor, $note);
        $paid = (int) $renewal->payments()
            ->where('kind', MembershipPayment::FEE)
            ->where('status', MembershipPayment::PAID)
            ->sum('amount_minor');
        $shortfall = max(0, $quote['amount_minor'] - $paid);

        if ($shortfall > 0 || ($quote['amount_minor'] === 0 && $paid === 0)) {
            app(ManualPaymentService::class)->record(
                $renewal,
                $method,
                $shortfall,
                MembershipPayment::FEE,
                $actor,
                $reference,
                $note,
                now()->toDateString(),
            );
        }

        return $this->complete($renewal->fresh(), 'assisted', $actor, $note);
    }

    private function prepareAssisted(Member $member, MembershipRenewal $period, User $actor, string $note): MemberRenewal
    {
        $renewal = $this->open($member, $period);
        $this->confirmDetails($renewal, [
            'name' => $member->name,
            'email' => $member->email,
        ], $actor);

        $documents = MembershipDocument::query()
            ->where('is_active', true)
            ->where('required_for_renewal', true)
            ->orderBy('id')
            ->get()
            ->groupBy('document_key')
            ->map(fn ($group) => $group->sortByDesc('id')->first());

        foreach ($documents as $document) {
            $this->acknowledge($renewal->fresh(), $document, $actor, 'assisted', $note);
        }

        return $renewal->fresh();
    }

    public function refreshState(MemberRenewal $renewal): MemberRenewal
    {
        if (in_array($renewal->state, [MemberRenewal::COMPLETED, MemberRenewal::NEEDS_REVIEW, MemberRenewal::CANCELLED], true)) {
            return $renewal;
        }

        $renewal->loadMissing('period', 'acknowledgements', 'payments');

        if ($renewal->details_confirmed_at === null) {
            $renewal->state = MemberRenewal::DRAFT;
        } elseif (! $this->declarationsComplete($renewal)) {
            $renewal->state = MemberRenewal::DETAILS_CONFIRMED;
        } elseif ($renewal->period->payment_required && ! $this->feePaid($renewal)) {
            $renewal->state = MemberRenewal::AWAITING_PAYMENT;
        } else {
            $renewal->state = MemberRenewal::DECLARATIONS_CONFIRMED;
        }

        $renewal->save();

        return $renewal;
    }

    private function declarationsComplete(MemberRenewal $renewal): bool
    {
        $required = MembershipDocument::query()
            ->where('is_active', true)
            ->where('required_for_renewal', true)
            ->get()
            ->groupBy('document_key')
            ->map(fn ($documents) => $documents->sortByDesc('id')->first());

        foreach ($required as $document) {
            $acknowledged = $renewal->acknowledgements->contains(
                fn (MemberAcknowledgement $acknowledgement): bool => $acknowledgement->document_key === $document->document_key
                    && $acknowledgement->document_version === $document->version,
            );

            if (! $acknowledged) {
                return false;
            }
        }

        return true;
    }

    private function feePaid(MemberRenewal $renewal): bool
    {
        return $renewal->payments
            ->where('kind', MembershipPayment::FEE)
            ->where('status', MembershipPayment::PAID)
            ->sum('amount_minor') >= $this->rates->dueMinor($renewal->member, $renewal->period);
    }
}

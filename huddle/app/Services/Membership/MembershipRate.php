<?php

namespace App\Services\Membership;

use App\Models\Member;
use App\Models\MembershipPayment;
use App\Models\MembershipRenewal;
use App\Models\OrganizationSetting;
use Illuminate\Support\Carbon;

class MembershipRate
{
    /**
     * Fee a member owes for a period on a given day.
     *
     * A member who already belonged to an earlier period pays the returning
     * rate, unless this renewal is after the late-renewal date in the period
     * year. Everyone else pays the new member rate.
     *
     * @return array{band: string, reason: string, amount_minor: int, currency: string, cutoff: Carbon, late: bool}
     */
    public function quote(Member $member, MembershipRenewal $period, ?Carbon $on = null): array
    {
        $settings = OrganizationSetting::instance();
        $on = ($on ?? now())->copy()->startOfDay();
        $cutoff = $this->cutoff($period, $settings);
        $returning = $this->hadEarlierMembership($member, $period);
        $late = $on->gt($cutoff);
        $band = $returning && ! $late ? 'existing' : 'new';

        return [
            'band' => $band,
            'reason' => match (true) {
                $returning && $late => 'late_renewal',
                $returning => 'returning',
                default => 'new',
            },
            'amount_minor' => $band === 'existing'
                ? (int) ($settings->membership_existing_fee_minor ?? config('membership.existing_member_fee_minor', 1000))
                : (int) ($settings->membership_new_fee_minor ?? config('membership.new_member_fee_minor', 2000)),
            'currency' => strtoupper((string) ($period->currency ?: config('membership.default_currency', 'GBP'))),
            'cutoff' => $cutoff,
            'late' => $late,
        ];
    }

    public function dueMinor(Member $member, MembershipRenewal $period, ?Carbon $on = null): int
    {
        if (! $period->payment_required) {
            return 0;
        }

        return $this->quote($member, $period, $on)['amount_minor'];
    }

    /**
     * @return 'paid'|'unpaid'|'not_required'
     */
    public function paymentLabel(Member $member, MembershipRenewal $period, ?Carbon $on = null): string
    {
        if ($this->isPaid($member, $period, $on)) {
            return 'paid';
        }

        return $period->payment_required ? 'unpaid' : 'not_required';
    }

    public function isPaid(Member $member, MembershipRenewal $period, ?Carbon $on = null): bool
    {
        $member->loadMissing('renewals.payments', 'assignments');
        $paid = (int) $member->renewals
            ->where('membership_renewal_id', $period->id)
            ->flatMap(fn ($renewal) => $renewal->payments)
            ->where('kind', MembershipPayment::FEE)
            ->where('status', MembershipPayment::PAID)
            ->sum('amount_minor');
        $due = $this->quote($member, $period, $on)['amount_minor'];

        if ($due <= 0) {
            return $paid > 0 || $member->assignments->contains('membership_renewal_id', $period->id);
        }

        return $paid >= $due;
    }

    public function explanation(array $quote): string
    {
        $date = $quote['cutoff']->format('j F');

        return match ($quote['reason']) {
            'returning' => __('Returning member rate. Renewals after :date pay the new member rate.', ['date' => $date]),
            'late_renewal' => __('Renewing after :date uses the new member rate.', ['date' => $date]),
            default => __('New member rate.'),
        };
    }

    public function payablePeriod(): ?MembershipRenewal
    {
        return MembershipRenewal::query()
            ->orderByDesc('start_date')
            ->get()
            ->first(fn (MembershipRenewal $period): bool => $period->isOpenForRenewal());
    }

    public function currentPeriod(): ?MembershipRenewal
    {
        $today = now()->toDateString();

        return MembershipRenewal::query()
            ->whereDate('start_date', '<=', $today)
            ->whereDate('end_date', '>=', $today)
            ->orderByDesc('start_date')
            ->first();
    }

    private function hadEarlierMembership(Member $member, MembershipRenewal $period): bool
    {
        $member->loadMissing('assignments.membershipRenewal');

        return $member->assignments->contains(function ($assignment) use ($period): bool {
            $other = $assignment->membershipRenewal;

            return $other !== null
                && $other->id !== $period->id
                && $other->end_date !== null
                && $period->start_date !== null
                && $other->end_date->lt($period->start_date);
        });
    }

    private function cutoff(MembershipRenewal $period, OrganizationSetting $settings): Carbon
    {
        $year = $period->start_date?->year ?? now()->year;
        $month = (int) ($settings->membership_late_renewal_month ?? config('membership.late_renewal_month', 1));
        $day = (int) ($settings->membership_late_renewal_day ?? config('membership.late_renewal_day', 31));

        if (! checkdate($month, $day, $year)) {
            $month = 1;
            $day = 31;
        }

        return Carbon::create($year, $month, $day)->startOfDay();
    }
}

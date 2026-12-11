<?php

namespace App\Services\Membership;

use App\Models\MemberRenewal;
use App\Models\MembershipPayment;
use App\Models\User;
use App\Services\AuditLogger;
use App\Support\MinorCurrency;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ManualPaymentService
{
    public const METHODS = ['cash', 'bank_transfer', 'card_reader', 'waiver'];

    public function __construct(
        private AuditLogger $audit,
        private RenewalService $renewals,
    ) {}

    public function record(
        MemberRenewal $renewal,
        string $method,
        int $amountMinor,
        string $kind,
        User $actor,
        ?string $reference,
        ?string $reason,
        ?string $paidOn,
    ): MembershipPayment {
        if (! in_array($method, self::METHODS, true)) {
            throw ValidationException::withMessages(['method' => __('Choose a payment method.')]);
        }

        if ($method === 'waiver' && ! $actor->can('members.payments')) {
            throw ValidationException::withMessages(['method' => __('You cannot waive a fee.')]);
        }

        if ($method === 'waiver' && ! filled($reason)) {
            throw ValidationException::withMessages(['reason' => __('A waiver needs a reason.')]);
        }

        if ($amountMinor < 0) {
            throw ValidationException::withMessages(['amount' => __('Amount cannot be negative.')]);
        }

        $payment = MembershipPayment::query()->create([
            'member_id' => $renewal->member_id,
            'member_renewal_id' => $renewal->id,
            'kind' => $kind,
            'method' => $method,
            'amount_minor' => $amountMinor,
            'currency' => $renewal->period->currency,
            'status' => MembershipPayment::PAID,
            'reference' => $reference,
            'reason' => $reason,
            'paid_at' => $paidOn ? $paidOn.' 12:00:00' : now(),
            'recorded_by' => $actor->id,
        ]);

        $this->audit->record($actor, 'payment.recorded', $payment, [
            'method' => $method,
            'kind' => $kind,
            'amount' => MinorCurrency::toMajorString($amountMinor),
            'currency' => $payment->currency,
        ]);

        return $payment;
    }

    public function adjust(MembershipPayment $payment, int $amountMinor, string $reason, User $actor): void
    {
        if (! filled($reason)) {
            throw ValidationException::withMessages(['reason' => __('An adjustment needs a reason.')]);
        }

        DB::transaction(function () use ($payment, $amountMinor, $reason, $actor): void {
            $payment->adjustments()->create([
                'amount_minor' => $amountMinor,
                'reason' => $reason,
                'recorded_by' => $actor->id,
            ]);

            $net = $payment->amount_minor + $payment->adjustments()->sum('amount_minor');

            if ($net <= 0 && $payment->status === MembershipPayment::PAID) {
                $payment->status = MembershipPayment::REFUNDED;
                $payment->save();
            }

            $this->audit->record($actor, 'payment.adjusted', $payment, [
                'amount' => MinorCurrency::toMajorString($amountMinor),
            ]);
        });
    }
}

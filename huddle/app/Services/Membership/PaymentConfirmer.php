<?php

namespace App\Services\Membership;

use App\Models\MemberRenewal;
use App\Models\MembershipCheckout;
use App\Models\MembershipPayment;
use App\Services\AuditLogger;
use App\Support\MinorCurrency;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class PaymentConfirmer
{
    public function __construct(
        private SumUpClient $sumUp,
        private RenewalService $renewals,
        private MembershipRate $rates,
        private AuditLogger $audit,
    ) {}

    public function startHostedCheckout(MemberRenewal $renewal): MembershipCheckout
    {
        $renewal->loadMissing('period', 'member');
        $fee = $this->rates->quote($renewal->member, $renewal->period)['amount_minor'];
        $donation = (int) $renewal->donation_minor;
        $total = $fee + $donation;

        if ($total <= 0) {
            throw new RuntimeException('There is no amount to pay.');
        }

        $checkout = MembershipCheckout::query()->create([
            'member_id' => $renewal->member_id,
            'member_renewal_id' => $renewal->id,
            'checkout_reference' => 'pending-'.Str::uuid(),
            'amount_minor' => $total,
            'currency' => $renewal->period->currency,
            'status' => MembershipCheckout::PENDING,
        ]);

        $reference = Str::limit('r'.$renewal->id.'c'.$checkout->id.Str::lower(Str::random(8)), 64, '');
        $checkout->checkout_reference = $reference;
        $checkout->save();

        if ($fee > 0) {
            $this->paymentLine($checkout, MembershipPayment::FEE, $fee);
        }

        if ($donation > 0) {
            $this->paymentLine($checkout, MembershipPayment::DONATION, $donation);
        }

        try {
            $remote = $this->sumUp->createCheckout([
                'checkout_reference' => $reference,
                'amount' => $this->sumUp->majorAmount($total),
                'currency' => $checkout->currency,
                'merchant_code' => config('sumup.merchant_code'),
                'description' => 'Membership renewal '.$renewal->id,
                'hosted_checkout' => ['enabled' => true],
                'redirect_url' => route('membership.payment.return', $checkout),
                'return_url' => route('webhooks.sumup'),
            ]);
        } catch (RuntimeException $exception) {
            $checkout->status = MembershipCheckout::FAILED;
            $checkout->save();
            $checkout->payments()->update(['status' => MembershipPayment::FAILED]);

            throw $exception;
        }

        $checkout->provider_checkout_id = $remote['id'] ?? null;
        $checkout->hosted_url = $remote['hosted_checkout_url'] ?? null;
        $checkout->provider_status = $remote['status'] ?? null;
        $checkout->save();

        $renewal->state = MemberRenewal::AWAITING_PAYMENT;
        $renewal->save();

        return $checkout;
    }

    public function confirmProviderCheckout(string $providerCheckoutId): void
    {
        $checkout = MembershipCheckout::query()
            ->where('provider_checkout_id', $providerCheckoutId)
            ->first();

        if ($checkout === null) {
            throw new RuntimeException('Checkout is not known yet.');
        }

        $remote = $this->sumUp->retrieveCheckout($providerCheckoutId);
        $this->applyRemote($checkout, $remote);
    }

    public function confirmLocalCheckout(MembershipCheckout $checkout): void
    {
        if (! filled($checkout->provider_checkout_id)) {
            return;
        }

        $remote = $this->sumUp->retrieveCheckout($checkout->provider_checkout_id);
        $this->applyRemote($checkout, $remote);
    }

    /**
     * @param  array<string, mixed>  $remote
     */
    public function applyRemote(MembershipCheckout $checkout, array $remote): void
    {
        DB::transaction(function () use ($checkout, $remote): void {
            $checkout = MembershipCheckout::query()->whereKey($checkout->id)->lockForUpdate()->firstOrFail();
            $remoteStatus = strtoupper((string) ($remote['status'] ?? ''));

            if ($checkout->status === MembershipCheckout::PAID && $remoteStatus !== 'PAID') {
                $checkout->provider_status = $remoteStatus;
                if ($checkout->status !== MembershipCheckout::NEEDS_REVIEW) {
                    $checkout->save();
                }
                $this->audit->record(null, 'payment.stale_notification', $checkout, [
                    'remote_status' => $remoteStatus,
                ]);

                return;
            }

            if (! $this->identityMatches($checkout, $remote)) {
                if ($checkout->status !== MembershipCheckout::PAID) {
                    $checkout->status = MembershipCheckout::NEEDS_REVIEW;
                    $checkout->provider_status = $remoteStatus;
                    $checkout->save();
                    $checkout->payments()->where('status', MembershipPayment::PENDING)->update([
                        'status' => MembershipPayment::NEEDS_REVIEW,
                    ]);
                }

                $this->audit->record(null, 'payment.mismatch', $checkout, [
                    'remote_status' => $remoteStatus,
                ]);

                return;
            }

            if ($remoteStatus !== 'PAID') {
                if ($checkout->status === MembershipCheckout::PAID) {
                    return;
                }

                $mapped = match ($remoteStatus) {
                    'FAILED' => MembershipCheckout::FAILED,
                    'EXPIRED' => MembershipCheckout::EXPIRED,
                    'CANCELLED', 'CANCELED' => MembershipCheckout::CANCELLED,
                    default => MembershipCheckout::PENDING,
                };

                $checkout->status = $mapped;
                $checkout->provider_status = $remoteStatus;
                $checkout->save();
                $checkout->payments()->where('status', MembershipPayment::PENDING)->update([
                    'status' => $mapped === MembershipCheckout::PENDING ? MembershipPayment::PENDING : $mapped,
                ]);

                return;
            }

            if ($checkout->status === MembershipCheckout::PAID) {
                return;
            }

            $transaction = collect($remote['transactions'] ?? [])->first(
                fn (mixed $row): bool => is_array($row) && strtoupper((string) ($row['status'] ?? '')) === 'SUCCESSFUL',
            );

            $checkout->forceFill([
                'status' => MembershipCheckout::PAID,
                'provider_status' => $remoteStatus,
                'paid_at' => now(),
                'provider_transaction_id' => is_array($transaction) ? ($transaction['transaction_code'] ?? $transaction['id'] ?? null) : null,
            ])->save();

            $checkout->payments()->update([
                'status' => MembershipPayment::PAID,
                'paid_at' => now(),
            ]);

            $renewal = MemberRenewal::query()->whereKey($checkout->member_renewal_id)->lockForUpdate()->firstOrFail();
            $otherPaid = MembershipCheckout::query()
                ->where('member_renewal_id', $renewal->id)
                ->where('status', MembershipCheckout::PAID)
                ->whereKeyNot($checkout->id)
                ->exists();

            if ($otherPaid || $renewal->state === MemberRenewal::COMPLETED) {
                $checkout->forceFill([
                    'status' => MembershipCheckout::NEEDS_REVIEW,
                    'paid_at' => $checkout->paid_at ?? now(),
                ])->save();

                if ($renewal->state !== MemberRenewal::COMPLETED) {
                    $renewal->state = MemberRenewal::NEEDS_REVIEW;
                    $renewal->save();
                }

                $this->audit->record(null, 'payment.duplicate', $checkout);

                return;
            }

            try {
                $completed = $this->renewals->complete($renewal, 'online', null);
            } catch (ValidationException) {
                $renewal->state = MemberRenewal::NEEDS_REVIEW;
                $renewal->save();
                $checkout->status = MembershipCheckout::NEEDS_REVIEW;
                $checkout->save();
                $this->audit->record(null, 'payment.requirements', $checkout);

                return;
            }

            if ($completed->state === MemberRenewal::NEEDS_REVIEW) {
                $checkout->status = MembershipCheckout::NEEDS_REVIEW;
                $checkout->save();
                $this->audit->record(null, 'payment.eligibility_changed', $checkout);
            }
        });
    }

    /**
     * @param  array<string, mixed>  $remote
     */
    private function identityMatches(MembershipCheckout $checkout, array $remote): bool
    {
        $merchant = (string) ($remote['merchant_code'] ?? '');
        $reference = (string) ($remote['checkout_reference'] ?? '');
        $currency = strtoupper((string) ($remote['currency'] ?? ''));
        $amount = $remote['amount'] ?? null;

        if ($merchant !== (string) config('sumup.merchant_code')) {
            return false;
        }

        if ($reference !== $checkout->checkout_reference) {
            return false;
        }

        if ($currency !== strtoupper($checkout->currency)) {
            return false;
        }

        if (! is_numeric($amount)) {
            return false;
        }

        return MinorCurrency::fromMajor((string) $amount) === (int) $checkout->amount_minor;
    }

    private function paymentLine(MembershipCheckout $checkout, string $kind, int $amount): void
    {
        MembershipPayment::query()->create([
            'member_id' => $checkout->member_id,
            'member_renewal_id' => $checkout->member_renewal_id,
            'membership_checkout_id' => $checkout->id,
            'kind' => $kind,
            'method' => 'sumup',
            'amount_minor' => $amount,
            'currency' => $checkout->currency,
            'status' => MembershipPayment::PENDING,
        ]);
    }
}

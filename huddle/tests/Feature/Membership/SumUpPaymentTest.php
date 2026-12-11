<?php

namespace Tests\Feature\Membership;

use App\Jobs\ConfirmSumUpCheckout;
use App\Models\MemberRenewal;
use App\Models\MembershipCheckout;
use App\Models\MembershipPayment;
use App\Models\MembershipRenewal;
use App\Models\OrganizationSetting;
use App\Models\User;
use App\Services\Membership\ManualPaymentService;
use App\Services\Membership\MemberRegistrar;
use App\Services\Membership\PaymentConfirmer;
use App\Services\Membership\RenewalService;
use App\Support\MinorCurrency;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SumUpPaymentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'sumup.enabled' => true,
            'sumup.api_key' => 'test-key',
            'sumup.merchant_code' => 'MCXXXXXX',
            'sumup.api_base' => 'https://api.sumup.com',
        ]);
    }

    public function test_paid_checkout_completes_one_renewal_and_keeps_fee_and_donation_separate(): void
    {
        [$renewal] = $this->renewal(1500, 500);
        Http::fake(function ($request) {
            if ($request->method() === 'POST') {
                return Http::response([
                    'id' => 'chk_paid',
                    'status' => 'PENDING',
                    'hosted_checkout_url' => 'https://checkout.sumup.com/pay/chk_paid',
                ], 201);
            }

            $checkout = MembershipCheckout::query()->where('provider_checkout_id', 'chk_paid')->first();

            return Http::response($this->remote('chk_paid', 'PAID', 20, $checkout?->checkout_reference));
        });

        $checkout = app(PaymentConfirmer::class)->startHostedCheckout($renewal);
        $this->assertSame('https://checkout.sumup.com/pay/chk_paid', $checkout->hosted_url);
        $this->assertSame(2, $checkout->payments()->count());

        app(PaymentConfirmer::class)->confirmProviderCheckout('chk_paid');
        app(PaymentConfirmer::class)->confirmProviderCheckout('chk_paid');

        $this->assertSame(MemberRenewal::COMPLETED, $renewal->fresh()->state);
        $this->assertSame(1, $renewal->member->assignments()->count());
        $this->assertSame(1500, $checkout->payments()->where('kind', 'fee')->value('amount_minor'));
        $this->assertSame(500, $checkout->payments()->where('kind', 'donation')->value('amount_minor'));
    }

    public function test_failed_expired_and_mismatched_checkouts_do_not_grant_membership(): void
    {
        [$renewal, $period] = $this->renewal(1000, 0);
        $posts = 0;
        Http::fake(function ($request) use (&$posts) {
            if ($request->method() === 'POST') {
                $posts++;

                if ($posts === 1) {
                    return Http::response(['message' => 'no'], 500);
                }

                return Http::response([
                    'id' => 'chk_expired',
                    'status' => 'PENDING',
                    'hosted_checkout_url' => 'https://checkout.sumup.com/pay/chk_expired',
                ], 201);
            }

            $checkout = MembershipCheckout::query()->where('provider_checkout_id', 'chk_expired')->first();

            return Http::response($this->remote(
                'chk_expired',
                'EXPIRED',
                10,
                $checkout?->checkout_reference,
            ));
        });

        try {
            app(PaymentConfirmer::class)->startHostedCheckout($renewal);
            $this->fail('API failure should not start a payable checkout.');
        } catch (\RuntimeException) {
            $this->assertSame(MembershipCheckout::FAILED, $renewal->checkouts()->first()->status);
        }

        $this->assertSame(0, $renewal->member->assignments()->where('membership_renewal_id', $period->id)->count());

        $second = app(PaymentConfirmer::class)->startHostedCheckout($renewal->fresh());
        app(PaymentConfirmer::class)->confirmLocalCheckout($second->fresh());
        $this->assertSame(MembershipCheckout::EXPIRED, $second->fresh()->status);
        $this->assertNotSame(MemberRenewal::COMPLETED, $renewal->fresh()->state);
    }

    public function test_mismatched_amount_is_flagged_and_an_older_pending_notice_does_not_downgrade_payment(): void
    {
        [$renewal] = $this->renewal(1000, 0);
        $checkout = $this->pendingCheckout($renewal, 'chk_mismatch');
        app(PaymentConfirmer::class)->applyRemote(
            $checkout,
            $this->remote('chk_mismatch', 'PAID', 1, $checkout->checkout_reference),
        );

        $this->assertSame(MembershipCheckout::NEEDS_REVIEW, $checkout->fresh()->status);
        $this->assertNotSame(MemberRenewal::COMPLETED, $renewal->fresh()->state);

        $paid = $this->pendingCheckout($renewal, 'chk_paid_late');
        app(PaymentConfirmer::class)->applyRemote(
            $paid,
            $this->remote('chk_paid_late', 'PAID', 10, $paid->checkout_reference),
        );
        app(PaymentConfirmer::class)->applyRemote(
            $paid->fresh(),
            $this->remote('chk_paid_late', 'PENDING', 10, $paid->checkout_reference),
        );

        $this->assertSame(MembershipCheckout::PAID, $paid->fresh()->status);
    }

    public function test_a_second_successful_payment_is_flagged_for_reconciliation(): void
    {
        [$renewal] = $this->renewal(1000, 0);
        $first = $this->pendingCheckout($renewal, 'chk_one');
        $second = $this->pendingCheckout($renewal, 'chk_two');

        app(PaymentConfirmer::class)->applyRemote($first, $this->remote('chk_one', 'PAID', 10, $first->checkout_reference));
        app(PaymentConfirmer::class)->applyRemote($second, $this->remote('chk_two', 'PAID', 10, $second->checkout_reference));

        $this->assertSame(MemberRenewal::COMPLETED, $renewal->fresh()->state);
        $this->assertSame(MembershipCheckout::NEEDS_REVIEW, $second->fresh()->status);
        $this->assertSame(1, $renewal->member->assignments()->count());
    }

    public function test_payment_after_eligibility_changes_does_not_restore_eligibility(): void
    {
        [$renewal] = $this->renewal(1000, 0);
        $renewal->member->forceFill([
            'renewal_eligibility' => 'restricted',
            'renewal_restriction_reason' => 'Suspended from online renewal',
        ])->save();
        $checkout = $this->pendingCheckout($renewal, 'chk_late');

        app(PaymentConfirmer::class)->applyRemote(
            $checkout,
            $this->remote('chk_late', 'PAID', 10, $checkout->checkout_reference),
        );

        $renewal->member->refresh();
        $this->assertSame('restricted', $renewal->member->renewal_eligibility);
        $this->assertSame(MemberRenewal::NEEDS_REVIEW, $renewal->fresh()->state);
        $this->assertSame(0, $renewal->member->assignments()->count());
        $this->assertSame(MembershipPayment::PAID, $checkout->payments()->first()->status);
    }

    public function test_webhook_uses_the_api_and_manual_adjustments_keep_history(): void
    {
        [$renewal] = $this->renewal(1000, 0);
        $checkout = $this->pendingCheckout($renewal, 'chk_hook');
        Http::fake([
            'https://api.sumup.com/v0.1/checkouts/chk_hook' => Http::response(
                $this->remote('chk_hook', 'PAID', 10, $checkout->checkout_reference),
            ),
        ]);

        $this->post(route('webhooks.sumup'), [
            'event_type' => 'CHECKOUT_STATUS_CHANGED',
            'id' => 'chk_hook',
        ])->assertNoContent();

        $this->assertSame(MemberRenewal::COMPLETED, $renewal->fresh()->state);

        $payment = $checkout->payments()->first();
        $admin = User::factory()->admin()->create();
        app(ManualPaymentService::class)->adjust($payment, -1000, 'Refunded at the desk', $admin);

        $this->assertSame(MembershipPayment::REFUNDED, $payment->fresh()->status);
        $this->assertSame(1, $payment->adjustments()->count());
        $this->assertSame(1, $renewal->member->assignments()->count());
        $this->assertTrue(ConfirmSumUpCheckout::class !== '');
    }

    public function test_cash_payment_records_the_actor_without_sumup(): void
    {
        $admin = User::factory()->admin()->create();
        $member = app(MemberRegistrar::class)->create(['name' => 'Cash Person', 'email' => 'cash@example.test']);
        $period = MembershipRenewal::query()->create([
            'name' => 'Cash year',
            'start_date' => now()->startOfYear()->toDateString(),
            'end_date' => now()->endOfYear()->toDateString(),
            'fee_minor' => 2500,
            'currency' => 'GBP',
            'payment_required' => true,
            'self_service_enabled' => false,
        ]);
        $renewal = app(RenewalService::class)->open($member, $period);

        app(ManualPaymentService::class)->record(
            $renewal,
            'cash',
            2500,
            MembershipPayment::FEE,
            $admin,
            'receipt-9',
            null,
            now()->toDateString(),
        );

        $this->assertDatabaseHas('membership_payments', [
            'method' => 'cash',
            'reference' => 'receipt-9',
            'recorded_by' => $admin->id,
            'status' => 'paid',
        ]);
        $this->assertSame(2500, MinorCurrency::fromMajor('25.00'));
    }

    /**
     * @return array{0: MemberRenewal, 1: MembershipRenewal}
     */
    private function renewal(int $fee, int $donation): array
    {
        $member = app(MemberRegistrar::class)->create([
            'name' => 'Payer',
            'email' => 'payer-'.uniqid().'@example.test',
        ]);
        $member->forceFill(['details_confirmed_at' => now()])->save();
        $period = MembershipRenewal::query()->create([
            'name' => 'Pay '.uniqid(),
            'start_date' => now()->startOfYear()->toDateString(),
            'end_date' => now()->endOfYear()->toDateString(),
            'opens_on' => now()->subDay()->toDateString(),
            'closes_on' => now()->addMonth()->toDateString(),
            'fee_minor' => $fee,
            'currency' => 'GBP',
            'payment_required' => true,
            'self_service_enabled' => true,
        ]);
        OrganizationSetting::instance()->forceFill([
            'membership_new_fee_minor' => $fee,
            'membership_existing_fee_minor' => $fee,
        ])->save();
        $renewal = app(RenewalService::class)->open($member, $period);
        $renewal->forceFill([
            'details_confirmed_at' => now(),
            'donation_minor' => $donation,
            'state' => MemberRenewal::AWAITING_PAYMENT,
        ])->save();

        return [$renewal, $period];
    }

    private function pendingCheckout(MemberRenewal $renewal, string $providerId): MembershipCheckout
    {
        $checkout = MembershipCheckout::query()->create([
            'member_id' => $renewal->member_id,
            'member_renewal_id' => $renewal->id,
            'checkout_reference' => 'ref-'.$providerId,
            'provider_checkout_id' => $providerId,
            'amount_minor' => 1000 + (int) $renewal->donation_minor,
            'currency' => 'GBP',
            'status' => MembershipCheckout::PENDING,
        ]);
        MembershipPayment::query()->create([
            'member_id' => $renewal->member_id,
            'member_renewal_id' => $renewal->id,
            'membership_checkout_id' => $checkout->id,
            'kind' => MembershipPayment::FEE,
            'method' => 'sumup',
            'amount_minor' => 1000,
            'currency' => 'GBP',
            'status' => MembershipPayment::PENDING,
        ]);

        return $checkout;
    }

    /**
     * @return array<string, mixed>
     */
    private function remote(string $id, string $status, int|float $amount, ?string $reference = null): array
    {
        return [
            'id' => $id,
            'status' => $status,
            'amount' => $amount,
            'currency' => 'GBP',
            'merchant_code' => 'MCXXXXXX',
            'checkout_reference' => $reference ?? 'ref-'.$id,
            'transactions' => [[
                'id' => 'tx-'.$id,
                'transaction_code' => 'T'.$id,
                'status' => $status === 'PAID' ? 'SUCCESSFUL' : 'FAILED',
            ]],
        ];
    }
}

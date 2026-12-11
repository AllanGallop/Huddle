<?php

namespace App\Http\Controllers;

use App\Models\MembershipCheckout;
use App\Services\Membership\PaymentConfirmer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class MembershipPaymentReturnController extends Controller
{
    public function __invoke(Request $request, MembershipCheckout $checkout, PaymentConfirmer $confirmer): RedirectResponse
    {
        $user = $request->user();
        $ownsCheckout = $user?->member !== null && (int) $user->member->id === (int) $checkout->member_id;
        abort_unless($ownsCheckout || $user?->can('members.payments'), 403);

        try {
            $confirmer->confirmLocalCheckout($checkout);
        } catch (\Throwable $exception) {
            report($exception);
        }

        $checkout->refresh();

        $message = match ($checkout->status) {
            'paid' => __('Payment received. Your membership dates are shown below if the renewal is complete.'),
            'needs_review' => __('The payment was received and needs an administrator to review it.'),
            'failed', 'expired', 'cancelled' => __('The payment was not completed. You can try again.'),
            default => __('The payment is still being confirmed.'),
        };

        return redirect()
            ->route('membership.renew')
            ->with('status', $message);
    }
}

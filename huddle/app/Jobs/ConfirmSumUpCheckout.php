<?php

namespace App\Jobs;

use App\Services\Membership\PaymentConfirmer;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class ConfirmSumUpCheckout implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    public function __construct(public string $providerCheckoutId) {}

    public function handle(PaymentConfirmer $confirmer): void
    {
        $confirmer->confirmProviderCheckout($this->providerCheckoutId);
    }
}

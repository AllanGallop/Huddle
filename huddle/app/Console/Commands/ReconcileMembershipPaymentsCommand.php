<?php

namespace App\Console\Commands;

use App\Models\MembershipCheckout;
use App\Services\Membership\PaymentConfirmer;
use Illuminate\Console\Command;

class ReconcileMembershipPaymentsCommand extends Command
{
    protected $signature = 'membership:reconcile-payments';

    protected $description = 'Refresh unresolved SumUp checkouts from the SumUp API';

    public function handle(PaymentConfirmer $confirmer): int
    {
        $minutes = (int) config('sumup.reconcile_after_minutes', 5);
        $checked = 0;

        MembershipCheckout::query()
            ->where('status', MembershipCheckout::PENDING)
            ->where('created_at', '<=', now()->subMinutes($minutes))
            ->whereNotNull('provider_checkout_id')
            ->orderBy('id')
            ->each(function (MembershipCheckout $checkout) use ($confirmer, &$checked): void {
                $checked++;

                try {
                    $confirmer->confirmLocalCheckout($checkout);
                } catch (\Throwable $exception) {
                    $this->warn('Checkout '.$checkout->id.' could not be refreshed.');
                    report($exception);
                }
            });

        $this->info('Checked '.$checked.' checkouts.');

        return self::SUCCESS;
    }
}

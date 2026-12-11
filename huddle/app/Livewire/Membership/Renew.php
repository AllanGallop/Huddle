<?php

namespace App\Livewire\Membership;

use App\Models\MemberCommunicationPreference;
use App\Models\MembershipDocument;
use App\Services\Membership\MembershipRate;
use App\Services\Membership\PaymentConfirmer;
use App\Services\Membership\RenewalService;
use App\Services\Membership\SumUpClient;
use App\Support\MinorCurrency;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Renew membership')]
class Renew extends Component
{
    public string $telephone = '';

    public string $address_line_1 = '';

    public string $locality = '';

    public string $postal_code = '';

    public bool $communications = false;

    public string $donation = '0';

    /** @var array<int, bool> */
    public array $accepted = [];

    public function mount(): void
    {
        $member = Auth::user()?->member;
        abort_unless($member !== null, 403);
        $this->telephone = (string) $member->telephone;
        $this->address_line_1 = (string) $member->address_line_1;
        $this->locality = (string) $member->locality;
        $this->postal_code = (string) $member->postal_code;
        $this->communications = (bool) $member->communicationPreferences()
            ->where('purpose', 'communications')
            ->where('granted', true)
            ->exists();
    }

    public function saveDetails(RenewalService $renewals): void
    {
        $renewal = $this->renewal($renewals);
        $validated = $this->validate([
            'telephone' => ['nullable', 'string', 'max:50'],
            'address_line_1' => ['nullable', 'string', 'max:255'],
            'locality' => ['nullable', 'string', 'max:255'],
            'postal_code' => ['nullable', 'string', 'max:32'],
        ]);

        $renewals->confirmDetails($renewal, [
            'name' => $renewal->member->name,
            ...$validated,
        ], Auth::user());
        $renewals->setCommunicationPreference($renewal->member, $this->communications, Auth::user());
        session()->flash('status', __('Details confirmed.'));
    }

    public function saveDeclarations(RenewalService $renewals): void
    {
        $renewal = $this->renewal($renewals);

        foreach ($this->requiredDocuments() as $document) {
            if (empty($this->accepted[$document->id])) {
                $this->addError('accepted', __('Confirm each required declaration.'));

                return;
            }

            $renewals->acknowledge($renewal, $document, Auth::user(), 'self_service');
        }

        session()->flash('status', __('Declarations recorded.'));
    }

    public function saveDonation(RenewalService $renewals): void
    {
        $renewal = $this->renewal($renewals);
        $this->validate(['donation' => ['nullable', 'numeric', 'min:0']]);
        $renewals->setDonation($renewal, MinorCurrency::fromMajor($this->donation === '' ? '0' : $this->donation));
        session()->flash('status', __('Amount confirmed.'));
    }

    public function pay(RenewalService $renewals, PaymentConfirmer $payments, MembershipRate $rates): mixed
    {
        $renewal = $this->renewal($renewals);
        $renewals->setDonation($renewal, MinorCurrency::fromMajor($this->donation === '' ? '0' : $this->donation));
        $due = $rates->quote($renewal->member, $renewal->period)['amount_minor'];

        if ($due <= 0 && (int) $renewal->donation_minor === 0) {
            $renewals->complete($renewal->fresh(), 'online', Auth::user());

            return null;
        }

        if (! app(SumUpClient::class)->enabled()) {
            $this->addError('payment', __('Online card payment is not available yet.'));

            return null;
        }

        $checkout = $payments->startHostedCheckout($renewal->fresh());

        return redirect()->away($checkout->hosted_url);
    }

    public function render(RenewalService $renewals, MembershipRate $rates)
    {
        $period = app(MembershipRate::class)->payablePeriod();
        $renewal = $period ? $renewals->open(Auth::user()->member, $period) : null;
        $member = Auth::user()->member;

        return view('livewire.membership.renew', [
            'period' => $period,
            'renewal' => $renewal,
            'quote' => $period && $member ? $rates->quote($member, $period) : null,
            'rateExplanation' => $period && $member ? $rates->explanation($rates->quote($member, $period)) : null,
            'documents' => $this->requiredDocuments(),
            'member' => $member,
            'preference' => MemberCommunicationPreference::query()
                ->where('member_id', $member->id)
                ->where('purpose', 'communications')
                ->first(),
        ]);
    }

    private function renewal(RenewalService $renewals)
    {
        $period = app(MembershipRate::class)->payablePeriod();
        abort_if($period === null, 404);

        return $renewals->open(Auth::user()->member, $period);
    }

    /**
     * @return Collection<int, MembershipDocument>
     */
    private function requiredDocuments()
    {
        return MembershipDocument::query()
            ->where('is_active', true)
            ->where('required_for_renewal', true)
            ->orderBy('document_key')
            ->orderByDesc('id')
            ->get()
            ->groupBy('document_key')
            ->map(fn ($documents) => $documents->first())
            ->values();
    }
}

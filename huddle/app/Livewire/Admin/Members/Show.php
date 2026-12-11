<?php

namespace App\Livewire\Admin\Members;

use App\Models\Member;
use App\Models\MembershipCheckout;
use App\Models\MembershipDocument;
use App\Models\MembershipPayment;
use App\Models\MembershipRenewal;
use App\Models\User;
use App\Services\Membership\ManualPaymentService;
use App\Services\Membership\MemberClaimService;
use App\Services\Membership\MemberRegistrar;
use App\Services\Membership\MembershipRate;
use App\Services\Membership\PaymentConfirmer;
use App\Services\Membership\RenewalService;
use App\Support\MinorCurrency;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Member')]
class Show extends Component
{
    public Member $member;

    public string $name = '';

    public string $email = '';

    public string $telephone = '';

    public string $date_of_birth = '';

    public string $address_line_1 = '';

    public string $address_line_2 = '';

    public string $locality = '';

    public string $region = '';

    public string $postal_code = '';

    public string $country = '';

    public string $emergency_contact_name = '';

    public string $emergency_contact_relationship = '';

    public string $emergency_contact_telephone = '';

    public string $joined_on = '';

    public string $lifecycle = '';

    public string $eligibility = '';

    public string $restriction_reason = '';

    public ?int $link_user_id = null;

    public string $verification = '';

    public ?int $assisted_period_id = null;

    public string $assisted_note = '';

    public string $payment_method = 'cash';

    public string $payment_amount = '';

    public string $payment_reference = '';

    public string $payment_reason = '';

    public string $payment_date = '';

    public string $claim_url = '';

    public string $claim_code = '';

    public function mount(Member $member): void
    {
        abort_unless(auth()->user()?->can('members.manage'), 403);
        $this->member = $member->load([
            'user',
            'assignments.membershipRenewal',
            'renewals.period',
            'renewals.acknowledgements',
            'renewals.payments.adjustments',
            'payments',
        ]);
        $this->fillForm();
        $this->assisted_period_id = app(MembershipRate::class)->currentPeriod()?->id;
        $this->payment_date = now()->toDateString();
    }

    public function saveContact(MemberRegistrar $registrar): void
    {
        $validated = $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'telephone' => ['nullable', 'string', 'max:50'],
            'date_of_birth' => ['nullable', 'date'],
            'address_line_1' => ['nullable', 'string', 'max:255'],
            'address_line_2' => ['nullable', 'string', 'max:255'],
            'locality' => ['nullable', 'string', 'max:255'],
            'region' => ['nullable', 'string', 'max:255'],
            'postal_code' => ['nullable', 'string', 'max:32'],
            'country' => ['nullable', 'string', 'max:255'],
            'emergency_contact_name' => ['nullable', 'string', 'max:255'],
            'emergency_contact_relationship' => ['nullable', 'string', 'max:255'],
            'emergency_contact_telephone' => ['nullable', 'string', 'max:50'],
            'joined_on' => ['nullable', 'date'],
        ]);

        $registrar->updateContact($this->member, $validated, auth()->user(), true);
        $this->refreshMember();
        session()->flash('status', __('Member details saved.'));
    }

    public function saveLifecycle(MemberRegistrar $registrar): void
    {
        abort_unless(auth()->user()?->can('members.manage'), 403);
        $this->validate(['lifecycle' => ['required', Rule::in(Member::LIFECYCLES)]]);
        $registrar->updateLifecycle($this->member, $this->lifecycle, auth()->user());
        $this->refreshMember();
        session()->flash('status', __('Lifecycle updated.'));
    }

    public function saveEligibility(MemberRegistrar $registrar): void
    {
        abort_unless(auth()->user()?->can('members.eligibility'), 403);
        $this->validate([
            'eligibility' => ['required', Rule::in([Member::ELIGIBLE, Member::RESTRICTED])],
            'restriction_reason' => ['nullable', 'string', 'max:255'],
        ]);
        $registrar->updateEligibility($this->member, $this->eligibility, $this->restriction_reason, auth()->user());
        $this->refreshMember();
        session()->flash('status', __('Renewal eligibility updated.'));
    }

    public function linkAccount(MemberRegistrar $registrar): void
    {
        abort_unless(auth()->user()?->can('members.link'), 403);
        $this->validate([
            'link_user_id' => ['required', 'exists:users,id'],
            'verification' => ['required', 'string', 'max:500'],
        ]);

        $registrar->linkUser($this->member, User::query()->findOrFail($this->link_user_id), auth()->user(), $this->verification);
        $this->verification = '';
        $this->refreshMember();
        session()->flash('status', __('Account linked. The account email was not changed.'));
    }

    public function unlinkAccount(MemberRegistrar $registrar): void
    {
        abort_unless(auth()->user()?->can('members.link'), 403);
        $this->validate(['verification' => ['required', 'string', 'max:500']]);
        $registrar->unlinkUser($this->member, auth()->user(), $this->verification);
        $this->verification = '';
        $this->refreshMember();
        session()->flash('status', __('Account unlinked. The membership record was kept.'));
    }

    public function createClaimLink(MemberClaimService $claims): void
    {
        abort_unless(auth()->user()?->can('members.link'), 403);
        $issued = $claims->issueForAdministrator($this->member, auth()->user());
        $this->claim_url = $issued['url'];
        $this->claim_code = $issued['code'];
        session()->flash('status', __('Claim link created. It has not been emailed. Give it to the member yourself. A new link replaces the previous one.'));
    }

    public function markPaid(RenewalService $renewals): void
    {
        abort_unless(auth()->user()?->can('members.payments'), 403);
        $this->validate([
            'assisted_period_id' => ['required', 'exists:membership_renewals,id'],
            'payment_method' => ['required', Rule::in(['cash', 'bank_transfer', 'card_reader'])],
            'payment_reference' => ['nullable', 'string', 'max:255'],
        ]);

        $period = MembershipRenewal::query()->findOrFail($this->assisted_period_id);
        $renewals->markPaid(
            $this->member,
            $period,
            auth()->user(),
            $this->payment_method,
            $this->payment_reference ?: null,
        );
        $this->refreshMember();
        session()->flash('status', __('Marked as paid.'));
    }

    public function recordAssisted(RenewalService $renewals): void
    {
        abort_unless(auth()->user()?->can('members.payments'), 403);
        $this->validate([
            'assisted_period_id' => ['required', 'exists:membership_renewals,id'],
            'assisted_note' => ['required', 'string', 'max:500'],
            'payment_method' => ['required', Rule::in(ManualPaymentService::METHODS)],
            'payment_reference' => ['nullable', 'string', 'max:255'],
        ]);

        $period = MembershipRenewal::query()->findOrFail($this->assisted_period_id);
        $renewals->recordAssisted(
            $this->member,
            $period,
            auth()->user(),
            $this->assisted_note,
            $this->payment_method,
            $this->payment_reference ?: null,
        );
        $this->assisted_note = '';
        $this->refreshMember();
        session()->flash('status', __('Assisted renewal recorded.'));
    }

    public function recordPayment(ManualPaymentService $payments, RenewalService $renewals): void
    {
        abort_unless(auth()->user()?->can('members.payments'), 403);
        $this->validate([
            'assisted_period_id' => ['required', 'exists:membership_renewals,id'],
            'payment_method' => ['required', Rule::in(ManualPaymentService::METHODS)],
            'payment_amount' => ['required', 'numeric', 'min:0'],
            'payment_reference' => ['nullable', 'string', 'max:255'],
            'payment_reason' => ['nullable', 'string', 'max:255'],
            'payment_date' => ['required', 'date'],
        ]);

        $period = MembershipRenewal::query()->findOrFail($this->assisted_period_id);
        $renewal = $renewals->open($this->member, $period);
        $payments->record(
            $renewal,
            $this->payment_method,
            MinorCurrency::fromMajor($this->payment_amount),
            MembershipPayment::FEE,
            auth()->user(),
            $this->payment_reference ?: null,
            $this->payment_reason ?: null,
            $this->payment_date,
        );
        $this->refreshMember();
        session()->flash('status', __('Payment recorded.'));
    }

    public function refreshCheckout(int $checkoutId, PaymentConfirmer $confirmer): void
    {
        abort_unless(auth()->user()?->can('members.payments'), 403);
        $checkout = MembershipCheckout::query()->where('member_id', $this->member->id)->findOrFail($checkoutId);
        $confirmer->confirmLocalCheckout($checkout);
        $this->refreshMember();
        session()->flash('status', __('Payment status refreshed from SumUp.'));
    }

    public function render()
    {
        $periods = MembershipRenewal::query()->orderByDesc('start_date')->get();
        $selected = $periods->firstWhere('id', $this->assisted_period_id);
        $rates = app(MembershipRate::class);

        return view('livewire.admin.members.show', [
            'periods' => $periods,
            'quote' => $selected ? $rates->quote($this->member, $selected) : null,
            'rateExplanation' => $selected ? $rates->explanation($rates->quote($this->member, $selected)) : null,
            'paid' => $selected ? $rates->isPaid($this->member, $selected) : false,
            'documents' => MembershipDocument::query()->where('is_active', true)->where('required_for_renewal', true)->get(),
            'unlinkedUsers' => User::query()->whereDoesntHave('member')->orderBy('name')->limit(200)->get(),
            'checkouts' => MembershipCheckout::query()->where('member_id', $this->member->id)->latest()->get(),
        ]);
    }

    private function fillForm(): void
    {
        $member = $this->member;
        $this->name = $member->name;
        $this->email = (string) $member->email;
        $this->telephone = (string) $member->telephone;
        $this->date_of_birth = $member->date_of_birth?->format('Y-m-d') ?? '';
        $this->address_line_1 = (string) $member->address_line_1;
        $this->address_line_2 = (string) $member->address_line_2;
        $this->locality = (string) $member->locality;
        $this->region = (string) $member->region;
        $this->postal_code = (string) $member->postal_code;
        $this->country = (string) $member->country;
        $this->emergency_contact_name = (string) $member->emergency_contact_name;
        $this->emergency_contact_relationship = (string) $member->emergency_contact_relationship;
        $this->emergency_contact_telephone = (string) $member->emergency_contact_telephone;
        $this->joined_on = $member->joined_on?->format('Y-m-d') ?? '';
        $this->lifecycle = $member->lifecycle;
        $this->eligibility = $member->renewal_eligibility;
        $this->restriction_reason = (string) $member->renewal_restriction_reason;
    }

    private function refreshMember(): void
    {
        $this->member = $this->member->fresh([
            'user',
            'assignments.membershipRenewal',
            'renewals.period',
            'renewals.acknowledgements',
            'renewals.payments.adjustments',
            'payments',
        ]);
        $this->fillForm();
    }
}

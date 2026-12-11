<?php

namespace App\Livewire\Membership;

use App\Models\Member;
use App\Services\Membership\MemberClaimService;
use App\Services\Membership\MemberRegistrar;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rules\Password;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.auth')]
#[Title('Claim your membership')]
class Claim extends Component
{
    public string $name = '';

    public string $date_of_birth = '';

    public string $email = '';

    public string $code = '';

    public string $password = '';

    public string $password_confirmation = '';

    public string $message = '';

    public bool $verified = false;

    public bool $linked = false;

    public function mount(MemberClaimService $claims, ?string $token = null): void
    {
        if ($token === null) {
            return;
        }

        $key = 'membership-claim-verify:'.request()->ip();
        if (RateLimiter::tooManyAttempts($key, 10)) {
            $this->message = __('Too many attempts. Try again later.');

            return;
        }

        RateLimiter::hit($key, 60);
        $member = $claims->peekToken($token);

        if ($member === null) {
            $this->message = __('This verification link can no longer be used. Request a new one, or sign in if you already have an account.');

            return;
        }

        session(['membership_claim_token' => $token]);
        $this->verified = true;
    }

    public function lookup(MemberClaimService $claims): void
    {
        $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'date_of_birth' => ['required', 'date'],
            'email' => ['required', 'email', 'max:255'],
        ]);

        $outcome = $claims->lookup($this->name, $this->date_of_birth, $this->email, (string) request()->ip());
        $this->message = $outcome === 'throttled'
            ? __('Too many attempts. Try again later.')
            : __($claims::GENERIC_MESSAGE);
        $this->reset('name', 'date_of_birth', 'email');
    }

    public function verifyCode(MemberClaimService $claims): void
    {
        $this->validate(['code' => ['required', 'string', 'max:32']]);
        $key = 'membership-claim-code:'.request()->ip();

        if (RateLimiter::tooManyAttempts($key, (int) config('membership.claim_code_attempts', 5))) {
            $this->message = __('Too many attempts. Try again later.');

            return;
        }

        RateLimiter::hit($key, 600);
        $member = $claims->consumeCode($this->code);

        if ($member === null) {
            $claims->recordFailedCode($this->code);
            $this->message = __('That code could not be verified. Request a new message or ask an administrator for help.');

            return;
        }

        session(['membership_claim_member' => $member->id, 'membership_claim_code_used' => true]);
        $this->verified = true;
        $this->message = '';
    }

    public function createAccount(MemberClaimService $claims): void
    {
        $this->validate([
            'password' => ['required', 'confirmed', Password::defaults()],
        ]);

        $member = $this->verifiedMember();

        if (session('membership_claim_code_used')) {
            $user = $claims->createAccountForVerifiedMember($member, $this->password);
        } else {
            $token = (string) session('membership_claim_token');
            if ($token === '') {
                $this->addError('password', __('Open the verification link to create an account.'));

                return;
            }

            $user = $claims->createAccount($member, $this->password, $token);
        }

        session()->forget(['membership_claim_token', 'membership_claim_code_used', 'membership_claim_member']);
        Auth::login($user);
        $this->linked = true;
        $this->redirectRoute('membership.renew', navigate: true);
    }

    public function linkAccount(MemberClaimService $claims): void
    {
        abort_unless(Auth::check(), 403);
        $member = $this->verifiedMember();

        if (session('membership_claim_code_used')) {
            $claims->linkVerifiedMember($member, Auth::user());
        } else {
            $token = (string) session('membership_claim_token');
            $claims->linkAuthenticatedAccount($member, Auth::user(), $token);
        }

        session()->forget(['membership_claim_token', 'membership_claim_code_used', 'membership_claim_member']);
        $this->linked = true;
        $this->redirectRoute('membership.renew', navigate: true);
    }

    public function saveDetails(MemberRegistrar $registrar): void
    {
        $member = $this->verifiedMember();
        $validated = $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'telephone' => ['nullable', 'string', 'max:50'],
            'address_line_1' => ['nullable', 'string', 'max:255'],
            'locality' => ['nullable', 'string', 'max:255'],
            'postal_code' => ['nullable', 'string', 'max:32'],
        ]);

        $registrar->updateContact($member, $validated, Auth::user());
        $registrar->confirmDetails($member, Auth::user());
        session()->flash('status', __('Details confirmed.'));
    }

    public function render()
    {
        $member = null;

        if ($this->verified && session('membership_claim_token')) {
            $member = app(MemberClaimService::class)->peekToken((string) session('membership_claim_token'));
        } elseif ($this->verified && session('membership_claim_member')) {
            $member = Member::query()->find(session('membership_claim_member'));
        }

        return view('livewire.membership.claim', [
            'verifiedMember' => $member,
        ]);
    }

    private function verifiedMember(): Member
    {
        if (session('membership_claim_token')) {
            $member = app(MemberClaimService::class)->peekToken((string) session('membership_claim_token'));
            abort_if($member === null, 403);
        } else {
            $member = Member::query()->find(session('membership_claim_member'));
            abort_if($member === null, 403);
        }

        return $member;
    }
}

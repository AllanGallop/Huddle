<div class="mx-auto flex w-full max-w-lg flex-col gap-6">
    <div>
        <flux:heading size="xl">{{ $member->name }}</flux:heading>
        <flux:text>{{ $member->membership_number }} · {{ str($member->coverageLabel())->headline() }}</flux:text>
    </div>

    @if (session('status'))
        <div class="rounded-lg border border-huddle-comp/40 bg-huddle-comp/10 px-4 py-3 text-sm">{{ session('status') }}</div>
    @endif

    <form wire:submit="saveContact" class="space-y-4 rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
        <flux:heading size="lg">{{ __('Contact details') }}</flux:heading>
        <flux:input wire:model="name" :label="__('Name')" required />
        <flux:input wire:model="email" type="email" :label="__('Email')" />
        <flux:text class="text-sm">{{ __('Changing this email does not change a linked account email.') }}</flux:text>
        <flux:input wire:model="telephone" :label="__('Telephone')" />
        <flux:input wire:model="date_of_birth" type="date" :label="__('Date of birth')" />
        <flux:input wire:model="address_line_1" :label="__('Address line 1')" />
        <flux:input wire:model="address_line_2" :label="__('Address line 2')" />
        <flux:input wire:model="locality" :label="__('Town or city')" />
        <flux:input wire:model="region" :label="__('Region')" />
        <flux:input wire:model="postal_code" :label="__('Postcode')" />
        <flux:input wire:model="country" :label="__('Country')" />
        <flux:input wire:model="emergency_contact_name" :label="__('Emergency contact')" />
        <flux:input wire:model="emergency_contact_relationship" :label="__('Relationship')" />
        <flux:input wire:model="emergency_contact_telephone" :label="__('Emergency telephone')" />
        <flux:input wire:model="joined_on" type="date" :label="__('Joined')" />
        <flux:button type="submit" variant="primary">{{ __('Save details') }}</flux:button>
    </form>

    <form wire:submit="saveLifecycle" class="space-y-4 rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
        <flux:heading size="lg">{{ __('Lifecycle') }}</flux:heading>
        <flux:select wire:model="lifecycle" :label="__('Lifecycle')">
            @foreach (\App\Models\Member::LIFECYCLES as $value)
                <option value="{{ $value }}">{{ str($value)->headline() }}</option>
            @endforeach
        </flux:select>
        <flux:button type="submit">{{ __('Save lifecycle') }}</flux:button>
    </form>

    @can('members.eligibility')
        <form wire:submit="saveEligibility" class="space-y-4 rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
            <flux:heading size="lg">{{ __('Renewal eligibility') }}</flux:heading>
            <flux:select wire:model="eligibility" :label="__('Eligibility')">
                <option value="eligible">{{ __('Eligible') }}</option>
                <option value="restricted">{{ __('Restricted') }}</option>
            </flux:select>
            <flux:input wire:model="restriction_reason" :label="__('Restriction reason')" />
            <flux:button type="submit">{{ __('Save eligibility') }}</flux:button>
        </form>
    @endcan

    @can('members.link')
        <div class="space-y-4 rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
            <flux:heading size="lg">{{ __('Claim link') }}</flux:heading>
            <flux:text>{{ __('Create a single-use link or code and give it to the member yourself. Nothing is emailed.') }}</flux:text>
            @if ($member->user)
                <flux:text>{{ __('This member already has an account, so a claim link is not needed.') }}</flux:text>
            @else
                <flux:button type="button" wire:click="createClaimLink">{{ __('Create claim link') }}</flux:button>
                @if ($claim_url !== '')
                    <label class="block text-sm">
                        <span class="font-medium">{{ __('Link') }}</span>
                        <input type="text" readonly value="{{ $claim_url }}" class="mt-1 w-full rounded-lg border border-zinc-200 bg-zinc-50 px-3 py-2 text-sm dark:border-zinc-700 dark:bg-zinc-800" />
                    </label>
                    <label class="block text-sm">
                        <span class="font-medium">{{ __('Code') }}</span>
                        <input type="text" readonly value="{{ $claim_code }}" class="mt-1 w-full rounded-lg border border-zinc-200 bg-zinc-50 px-3 py-2 font-mono text-sm dark:border-zinc-700 dark:bg-zinc-800" />
                    </label>
                @endif
            @endif
        </div>

        <form wire:submit="linkAccount" class="space-y-4 rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
            <flux:heading size="lg">{{ __('Account') }}</flux:heading>
            @if ($member->user)
                <flux:text>{{ __('Linked to :email.', ['email' => $member->user->email]) }}</flux:text>
                <flux:input wire:model="verification" :label="__('Verification performed')" />
                <flux:button type="button" wire:click="unlinkAccount">{{ __('Unlink account') }}</flux:button>
            @else
                <flux:select wire:model="link_user_id" :label="__('Existing account')">
                    <option value="">{{ __('Choose') }}</option>
                    @foreach ($unlinkedUsers as $user)
                        <option value="{{ $user->id }}">{{ $user->name }} ({{ $user->email }})</option>
                    @endforeach
                </flux:select>
                <flux:input wire:model="verification" :label="__('How identity was verified')" required />
                <flux:button type="submit">{{ __('Link account') }}</flux:button>
            @endif
        </form>
    @endcan

    <div class="space-y-3 rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
        <flux:heading size="lg">{{ __('History') }}</flux:heading>
        @forelse ($member->renewals as $renewal)
            <div class="text-sm">
                <div class="font-medium">{{ $renewal->period?->name }} · {{ str($renewal->state)->headline() }}</div>
                <div>{{ __('Details confirmed') }}: {{ $renewal->details_confirmed_at?->toDateTimeString() ?? __('Outstanding') }}</div>
                <div>{{ __('Declarations') }}: {{ $renewal->acknowledgements->count() }} / {{ $documents->count() }}</div>
                <div>{{ __('Payments') }}: {{ $renewal->payments->where('status', 'paid')->count() }}</div>
            </div>
        @empty
            <flux:text>{{ __('No renewal workflow yet.') }}</flux:text>
        @endforelse
        @foreach ($member->assignments as $assignment)
            <flux:text class="text-sm">{{ $assignment->membershipRenewal->name }} · {{ $assignment->membershipRenewal->start_date->toDateString() }} – {{ $assignment->membershipRenewal->end_date->toDateString() }}</flux:text>
        @endforeach
    </div>

    @can('members.payments')
        <form wire:submit="markPaid" class="space-y-4 rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
            <flux:heading size="lg">{{ __('Mark as paid') }}</flux:heading>
            <flux:text>{{ __('Use this when the member pays by cash, bank transfer, or a card reader.') }}</flux:text>
            @if ($quote)
                <flux:text>{{ $quote['currency'] }} {{ number_format($quote['amount_minor'] / 100, 2) }} · {{ $rateExplanation }}</flux:text>
            @endif
            @if ($paid)
                <flux:text>{{ __('This period is already paid.') }}</flux:text>
            @endif
            <flux:select wire:model.live="assisted_period_id" :label="__('Period')">
                <option value="">{{ __('Choose') }}</option>
                @foreach ($periods as $period)
                    <option value="{{ $period->id }}">{{ $period->name }}</option>
                @endforeach
            </flux:select>
            <flux:select wire:model="payment_method" :label="__('Payment method')">
                <option value="cash">{{ __('Cash') }}</option>
                <option value="bank_transfer">{{ __('Bank transfer') }}</option>
                <option value="card_reader">{{ __('Card reader') }}</option>
            </flux:select>
            <flux:input wire:model="payment_reference" :label="__('Reference')" />
            <flux:button type="submit" variant="primary">{{ __('Mark as paid') }}</flux:button>
        </form>

        <form wire:submit="recordAssisted" class="space-y-4 rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
            <flux:heading size="lg">{{ __('Assisted renewal') }}</flux:heading>
            <flux:text>{{ __('No account is created. Record how the member confirmed the declarations.') }}</flux:text>
            <flux:select wire:model="assisted_period_id" :label="__('Period')">
                <option value="">{{ __('Choose') }}</option>
                @foreach ($periods as $period)
                    <option value="{{ $period->id }}">{{ $period->name }}</option>
                @endforeach
            </flux:select>
            <flux:input wire:model="assisted_note" :label="__('How the member confirmed this')" required />
            <flux:select wire:model="payment_method" :label="__('Payment method')">
                <option value="cash">{{ __('Cash') }}</option>
                <option value="bank_transfer">{{ __('Bank transfer') }}</option>
                <option value="card_reader">{{ __('Card reader') }}</option>
                <option value="waiver">{{ __('Fee waiver') }}</option>
            </flux:select>
            <flux:input wire:model="payment_reference" :label="__('Reference')" />
            <flux:button type="submit" variant="primary">{{ __('Record assisted renewal') }}</flux:button>
        </form>

        <form wire:submit="recordPayment" class="space-y-4 rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
            <flux:heading size="lg">{{ __('Manual payment') }}</flux:heading>
            <flux:select wire:model="assisted_period_id" :label="__('Period')">
                <option value="">{{ __('Choose') }}</option>
                @foreach ($periods as $period)
                    <option value="{{ $period->id }}">{{ $period->name }}</option>
                @endforeach
            </flux:select>
            <flux:select wire:model="payment_method" :label="__('Method')">
                <option value="cash">{{ __('Cash') }}</option>
                <option value="bank_transfer">{{ __('Bank transfer') }}</option>
                <option value="card_reader">{{ __('Card reader') }}</option>
                <option value="waiver">{{ __('Fee waiver') }}</option>
            </flux:select>
            <flux:input wire:model="payment_amount" :label="__('Amount')" />
            <flux:input wire:model="payment_reference" :label="__('Reference')" />
            <flux:input wire:model="payment_reason" :label="__('Reason')" />
            <flux:input wire:model="payment_date" type="date" :label="__('Payment date')" />
            <flux:button type="submit">{{ __('Record payment') }}</flux:button>
        </form>

        @foreach ($checkouts as $checkout)
            <div class="flex items-center justify-between gap-3 text-sm">
                <span>{{ $checkout->checkout_reference }} · {{ $checkout->status }}</span>
                <flux:button size="sm" wire:click="refreshCheckout({{ $checkout->id }})">{{ __('Refresh') }}</flux:button>
            </div>
        @endforeach
    @endcan
</div>

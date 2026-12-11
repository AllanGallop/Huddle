<div class="mx-auto flex w-full max-w-lg flex-col gap-6 px-4 py-8">
    <div>
        <flux:heading size="xl">{{ __('Claim your membership') }}</flux:heading>
        <flux:text class="mt-1">{{ __('Enter the name, date of birth, and email held for the membership. A verification link is sent to that email.') }}</flux:text>
    </div>

    @if ($message !== '')
        <div class="rounded-lg border border-zinc-200 px-4 py-3 text-sm dark:border-zinc-700">{{ $message }}</div>
    @endif

    @if (! $verified)
        <form wire:submit="lookup" class="space-y-4">
            <flux:input wire:model="name" :label="__('Name')" autocomplete="name" required />
            <flux:input wire:model="date_of_birth" type="date" :label="__('Date of birth')" required />
            <flux:input wire:model="email" type="email" :label="__('Email')" autocomplete="email" required />
            <flux:button type="submit" variant="primary">{{ __('Email me a verification link') }}</flux:button>
        </form>
        <form wire:submit="verifyCode" class="space-y-4">
            <flux:input wire:model="code" :label="__('Verification code')" />
            <flux:button type="submit">{{ __('Use code') }}</flux:button>
        </form>
    @elseif ($verifiedMember)
        <div class="space-y-2 text-sm">
            <div class="font-medium">{{ $verifiedMember->name }}</div>
            <div>{{ $verifiedMember->email }}</div>
        </div>

        @guest
            <form wire:submit="createAccount" class="space-y-4">
                <flux:text>{{ __('Choose a password for :email. Creating the account accepts the privacy policy.', ['email' => $verifiedMember->email]) }}</flux:text>
                <flux:link :href="route('privacy.show')">{{ __('Read the privacy policy') }}</flux:link>
                <flux:input wire:model="password" type="password" :label="__('Password')" required />
                <flux:input wire:model="password_confirmation" type="password" :label="__('Confirm password')" required />
                <flux:button type="submit" variant="primary">{{ __('Create account') }}</flux:button>
            </form>
        @else
            <flux:button wire:click="linkAccount" variant="primary">{{ __('Link this account') }}</flux:button>
        @endguest

        @auth
            <form wire:submit="saveDetails" class="space-y-4">
                <flux:input wire:model="name" :label="__('Name')" />
                <flux:input wire:model="telephone" :label="__('Telephone')" />
                <flux:input wire:model="address_line_1" :label="__('Address')" />
                <flux:input wire:model="locality" :label="__('Town or city')" />
                <flux:input wire:model="postal_code" :label="__('Postcode')" />
                <flux:button type="submit">{{ __('Confirm details') }}</flux:button>
            </form>
        @endauth
    @endif
</div>

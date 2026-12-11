<div class="mx-auto flex w-full max-w-lg flex-col gap-6">
    <div>
        <flux:heading size="xl">{{ __('Renew membership') }}</flux:heading>
        @if ($period)
            <flux:text>{{ $period->name }} · {{ $period->start_date->toFormattedDateString() }} – {{ $period->end_date->toFormattedDateString() }}</flux:text>
            @if ($quote)
                <flux:text>{{ $quote['currency'] }} {{ number_format($quote['amount_minor'] / 100, 2) }} · {{ $rateExplanation }}</flux:text>
            @endif
        @else
            <flux:text>{{ __('There is no membership year to pay yet.') }}</flux:text>
        @endif
    </div>

    @if (session('status'))
        <div class="rounded-lg border border-huddle-comp/40 bg-huddle-comp/10 px-4 py-3 text-sm">{{ session('status') }}</div>
    @endif

    @if ($renewal?->state === 'completed')
        <flux:heading size="lg">{{ __('Renewal complete') }}</flux:heading>
        <flux:text>{{ __('Membership runs :start to :end.', ['start' => $period->start_date->toFormattedDateString(), 'end' => $period->end_date->toFormattedDateString()]) }}</flux:text>
    @elseif ($renewal?->state === 'needs_review')
        <flux:text>{{ __('This payment needs an administrator to review it before membership is updated.') }}</flux:text>
    @elseif ($renewal?->state === 'awaiting_payment')
        <flux:text>{{ __('Payment is pending confirmation. You can leave this page and come back.') }}</flux:text>
        <flux:button wire:click="pay">{{ __('Check again') }}</flux:button>
    @elseif ($period)
        <form wire:submit="saveDetails" class="space-y-4">
            <flux:heading size="lg">{{ __('Your details') }}</flux:heading>
            <flux:input wire:model="telephone" :label="__('Telephone')" />
            <flux:input wire:model="address_line_1" :label="__('Address')" />
            <flux:input wire:model="locality" :label="__('Town or city')" />
            <flux:input wire:model="postal_code" :label="__('Postcode')" />
            <flux:checkbox wire:model="communications" :label="__('Send me optional news. This is not required to renew.')" />
            <flux:button type="submit">{{ __('Confirm details') }}</flux:button>
        </form>

        <form wire:submit="saveDeclarations" class="space-y-4">
            <flux:heading size="lg">{{ __('Declarations') }}</flux:heading>
            @foreach ($documents as $document)
                <div wire:key="doc-{{ $document->id }}" class="space-y-2 rounded-lg border border-zinc-200 p-3 dark:border-zinc-700">
                    <div class="font-medium">{{ $document->title }} · {{ $document->version }}</div>
                    @if ($document->body)
                        <p class="text-sm whitespace-pre-wrap">{{ $document->body }}</p>
                    @endif
                    <flux:checkbox wire:model="accepted.{{ $document->id }}" :label="__('I acknowledge :title', ['title' => $document->title])" />
                </div>
            @endforeach
            @error('accepted') <flux:text class="text-red-600">{{ $message }}</flux:text> @enderror
            <flux:button type="submit">{{ __('Save declarations') }}</flux:button>
        </form>

        <form wire:submit="saveDonation" class="space-y-4">
            <flux:heading size="lg">{{ __('Fee and optional donation') }}</flux:heading>
            <flux:input wire:model="donation" :label="__('Optional donation')" />
            <flux:button type="submit">{{ __('Confirm amount') }}</flux:button>
        </form>

        @error('payment') <flux:text class="text-red-600">{{ $message }}</flux:text> @enderror
        <flux:button variant="primary" wire:click="pay">
            {{ ($quote['amount_minor'] ?? 0) > 0 ? __('Pay now') : __('Finish renewal') }}
        </flux:button>
    @endif
</div>

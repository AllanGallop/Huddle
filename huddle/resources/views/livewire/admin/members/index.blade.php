<div class="flex h-full w-full flex-1 flex-col gap-6">
    <div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
        <div>
            <flux:heading size="xl">{{ __('Membership register') }}</flux:heading>
            <flux:text class="mt-1">{{ __('People can be members without a Huddle account, and accounts can exist without a membership.') }}</flux:text>
        </div>
        <div class="flex flex-wrap gap-2">
            @can('members.import')
                <flux:button :href="route('membership.members.import')" wire:navigate>{{ __('Import') }}</flux:button>
            @endcan
            <flux:button :href="route('membership.members.documents')" wire:navigate>{{ __('Documents') }}</flux:button>
            <flux:button variant="primary" wire:click="openCreate">{{ __('Add member') }}</flux:button>
        </div>
    </div>

    @if (session('status'))
        <div class="rounded-lg border border-huddle-comp/40 bg-huddle-comp/10 px-4 py-3 text-sm">{{ session('status') }}</div>
    @endif

    <div class="grid gap-4 rounded-xl border border-zinc-200 bg-white p-4 dark:border-zinc-700 dark:bg-zinc-900 md:grid-cols-4">
        <flux:input wire:model.live.debounce.300ms="search" :label="__('Search')" />
        <flux:select wire:model.live="coverage" :label="__('Coverage')">
            <option value="">{{ __('Any') }}</option>
            <option value="current">{{ __('Current') }}</option>
            <option value="future">{{ __('Future only') }}</option>
            <option value="none">{{ __('No period') }}</option>
            <option value="restricted">{{ __('Restricted lifecycle') }}</option>
        </flux:select>
        <flux:select wire:model.live="lifecycle" :label="__('Lifecycle')">
            <option value="">{{ __('Any') }}</option>
            @foreach ($lifecycles as $value)
                <option value="{{ $value }}">{{ str($value)->headline() }}</option>
            @endforeach
        </flux:select>
        <flux:select wire:model.live="eligibility" :label="__('Renewal')">
            <option value="">{{ __('Any') }}</option>
            <option value="eligible">{{ __('Eligible') }}</option>
            <option value="restricted">{{ __('Restricted') }}</option>
        </flux:select>
        <flux:select wire:model="paid_method" :label="__('Mark paid as')">
            <option value="cash">{{ __('Cash') }}</option>
            <option value="bank_transfer">{{ __('Bank transfer') }}</option>
            <option value="card_reader">{{ __('Card reader') }}</option>
        </flux:select>
        <flux:select wire:model.live="account" :label="__('Account')">
            <option value="">{{ __('Any') }}</option>
            <option value="linked">{{ __('Linked') }}</option>
            <option value="unlinked">{{ __('No account') }}</option>
        </flux:select>
    </div>

    <div class="overflow-x-auto rounded-xl border border-zinc-200 dark:border-zinc-700">
        <table class="w-full text-left text-sm">
            <thead class="border-b border-zinc-200 text-xs uppercase tracking-wide text-zinc-500 dark:border-zinc-700">
                <tr>
                    <th class="px-4 py-3"></th>
                    <th class="px-4 py-3">{{ __('Number') }}</th>
                    <th class="px-4 py-3">{{ __('Name') }}</th>
                    <th class="px-4 py-3">{{ __('Lifecycle') }}</th>
                    <th class="px-4 py-3">{{ __('Coverage') }}</th>
                    <th class="px-4 py-3">{{ __('Payment') }}</th>
                    <th class="px-4 py-3">{{ __('Account') }}</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-zinc-200 dark:divide-zinc-700">
                @forelse ($this->members as $member)
                    <tr wire:key="register-{{ $member->id }}">
                        <td class="px-4 py-3">
                            <input type="checkbox" value="{{ $member->id }}" wire:model="selected" />
                        </td>
                        <td class="px-4 py-3">{{ $member->membership_number }}</td>
                        <td class="px-4 py-3">
                            <a href="{{ route('membership.members.show', $member) }}" class="font-medium text-huddle-primary" wire:navigate>{{ $member->name }}</a>
                        </td>
                        <td class="px-4 py-3">{{ str($member->lifecycle)->headline() }}</td>
                        <td class="px-4 py-3">{{ str($member->coverageLabel())->headline() }}</td>
                        <td class="px-4 py-3">
                            @if ($paymentPeriod)
                                @php $paid = $rates->isPaid($member, $paymentPeriod); @endphp
                                <div>
                                    {{ $paymentPeriod->name }}
                                    ·
                                    {{ $paid ? __('Paid') : ($paymentPeriod->payment_required ? __('Unpaid') : __('Not required')) }}
                                </div>
                                @if (! $paid && $paymentPeriod->payment_required)
                                    @can('members.payments')
                                        <flux:button size="sm" wire:click="markPaid({{ $member->id }})">{{ __('Mark paid') }}</flux:button>
                                    @endcan
                                @endif
                            @else
                                {{ __('No current year') }}
                            @endif
                        </td>
                        <td class="px-4 py-3">{{ $member->user_id ? __('Linked') : __('No account') }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" class="px-4 py-6 text-zinc-500">{{ __('No members match these filters.') }}</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div>{{ $this->members->links() }}</div>

    @can('members.export')
        <flux:button wire:click="exportSelected">{{ __('Export selected') }}</flux:button>
    @endcan

    <flux:modal wire:model="showModal" class="md:max-w-lg">
        <form wire:submit="save" class="space-y-4">
            <flux:heading size="lg">{{ __('Add member') }}</flux:heading>
            <flux:text>{{ __('This does not create a login.') }}</flux:text>
            <flux:input wire:model="name" :label="__('Name')" required />
            <flux:input wire:model="email" type="email" :label="__('Email')" />
            <flux:input wire:model="telephone" :label="__('Telephone')" />
            <flux:input wire:model="date_of_birth" type="date" :label="__('Date of birth')" />
            <flux:input wire:model="address_line_1" :label="__('Address line 1')" />
            <flux:input wire:model="locality" :label="__('Town or city')" />
            <flux:input wire:model="postal_code" :label="__('Postcode')" />
            <div class="flex justify-end gap-2">
                <flux:button type="button" variant="ghost" wire:click="$set('showModal', false)">{{ __('Cancel') }}</flux:button>
                <flux:button type="submit" variant="primary">{{ __('Create member') }}</flux:button>
            </div>
        </form>
    </flux:modal>
</div>

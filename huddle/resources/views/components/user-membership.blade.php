@props(['user'])

<div {{ $attributes->merge(['class' => 'space-y-6']) }}>
    <div>
        <flux:heading size="lg" class="inline-flex items-center gap-2">
            <x-material-icon name="card_membership" class="text-[1.375rem] text-huddle-primary" />
            {{ __('Membership') }}
        </flux:heading>

        @php
            $status = $user->membershipStatus();
            $latest = $user->latestMembershipRenewalAssignment();
            $memberRecord = auth()->id() === $user->id ? $user->member : null;
            $rates = $memberRecord ? app(\App\Services\Membership\MembershipRate::class) : null;
            $payable = $rates?->payablePeriod();
            $assignedPeriodIds = collect($user->membershipRenewalAssignments)->pluck('membership_renewal_id')
                ->merge($memberRecord?->assignments->pluck('membership_renewal_id') ?? [])
                ->filter()
                ->unique();
            $paymentText = function ($period) use ($rates, $memberRecord): ?string {
                if ($rates === null || $period === null) {
                    return null;
                }

                return match ($rates->paymentLabel($memberRecord, $period)) {
                    'paid' => __('Paid'),
                    'unpaid' => __('Unpaid'),
                    default => __('Not required'),
                };
            };
        @endphp

        @if ($latest === null)
            <flux:text class="mt-3">{{ __('No membership periods assigned.') }}</flux:text>
        @else
            <div class="mt-3 flex flex-wrap items-center gap-2">
                <span class="font-medium text-zinc-900 dark:text-white">{{ $latest->membershipRenewal->name }}</span>
                <span @class([
                    'inline-flex shrink-0 rounded-full px-2.5 py-0.5 text-xs font-medium',
                    'bg-huddle-comp/20 text-huddle-comp' => $status === 'active',
                    'bg-amber-500/15 text-amber-800 dark:text-amber-200' => $status === 'restricted',
                    'bg-zinc-500/15 text-zinc-600 dark:text-zinc-300' => $status === 'expired',
                ])>
                    {{ match ($status) {
                        'active' => __('Active'),
                        'restricted' => __('Restricted'),
                        default => __('Expired'),
                    } }}
                </span>
                <flux:text class="text-sm text-zinc-500">
                    {{ $latest->membershipRenewal->start_date->format('j M Y') }}
                    –
                    {{ $latest->membershipRenewal->end_date->format('j M Y') }}
                </flux:text>
                @if ($label = $paymentText($latest->membershipRenewal))
                    <span @class([
                        'inline-flex shrink-0 rounded-full px-2.5 py-0.5 text-xs font-medium',
                        'bg-huddle-comp/20 text-huddle-comp' => $label === __('Paid'),
                        'bg-amber-500/15 text-amber-800 dark:text-amber-200' => $label === __('Unpaid'),
                        'bg-zinc-500/15 text-zinc-600 dark:text-zinc-300' => $label === __('Not required'),
                    ])>{{ $label }}</span>
                @endif
            </div>

            @if ($user->membershipRenewalAssignments->count() > 1)
                <ul class="mt-4 divide-y divide-zinc-200 dark:divide-zinc-700">
                    @foreach ($user->membershipRenewalAssignments->sortByDesc(fn ($assignment) => $assignment->membershipRenewal->end_date) as $assignment)
                        <li wire:key="membership-renewal-{{ $assignment->id }}" class="flex items-center justify-between gap-3 py-3 first:pt-0 last:pb-0">
                            <span class="text-zinc-700 dark:text-zinc-300">
                                {{ $assignment->membershipRenewal->name }}
                                @if ($label = $paymentText($assignment->membershipRenewal))
                                    · {{ $label }}
                                @endif
                            </span>
                            @php $periodStatus = $assignment->membershipRenewal->periodStatus(); @endphp
                            <span @class([
                                'inline-flex shrink-0 rounded-full px-2.5 py-0.5 text-xs font-medium',
                                'bg-huddle-comp/20 text-huddle-comp' => $periodStatus === 'current',
                                'bg-amber-500/15 text-amber-800 dark:text-amber-200' => $periodStatus === 'upcoming',
                                'bg-zinc-500/15 text-zinc-600 dark:text-zinc-300' => $periodStatus === 'past',
                            ])>
                                {{ match ($periodStatus) {
                                    'current' => __('Current period'),
                                    'upcoming' => __('Upcoming'),
                                    default => __('Past'),
                                } }}
                            </span>
                        </li>
                    @endforeach
                </ul>
            @endif
        @endif

        @if ($payable && ! $assignedPeriodIds->contains($payable->id) && ($label = $paymentText($payable)))
            <div class="mt-4 flex flex-wrap items-center gap-2">
                <span class="font-medium text-zinc-900 dark:text-white">{{ $payable->name }}</span>
                <span class="inline-flex shrink-0 rounded-full bg-amber-500/15 px-2.5 py-0.5 text-xs font-medium text-amber-800 dark:text-amber-200">{{ $label }}</span>
                @if ($label === __('Unpaid') && $memberRecord->canRenew())
                    <flux:link :href="route('membership.renew')" wire:navigate>{{ __('Update details and pay') }}</flux:link>
                @endif
            </div>
        @endif
    </div>

    <flux:separator />

    <div>
        <flux:heading size="lg" class="inline-flex items-center gap-2">
            <x-material-icon name="sell" class="text-[1.375rem] text-huddle-primary" />
            {{ __('User tags') }}
        </flux:heading>

        @if ($user->flags->isEmpty())
            <flux:text class="mt-3">{{ __('No tags assigned.') }}</flux:text>
        @else
            <div class="mt-3 flex flex-wrap gap-2">
                @foreach ($user->flags as $flag)
                    <x-user-flag-badge :name="$flag->name" wire:key="membership-flag-{{ $flag->id }}" />
                @endforeach
            </div>
        @endif
    </div>

    <flux:separator />

    <div>
        <flux:heading size="lg" class="inline-flex items-center gap-2">
            <x-material-icon name="verified" class="text-[1.375rem] text-huddle-primary" />
            {{ __('Accreditations') }}
        </flux:heading>

        @if ($user->accreditationAssignments->isEmpty())
            <flux:text class="mt-3">{{ __('No accreditations assigned.') }}</flux:text>
        @else
            <ul class="mt-3 divide-y divide-zinc-200 dark:divide-zinc-700">
                @foreach ($user->accreditationAssignments as $assignment)
                    <li wire:key="membership-accreditation-{{ $assignment->id }}" class="flex items-center justify-between gap-3 py-3 first:pt-0 last:pb-0">
                        @if ($assignment->accreditation->is_active)
                            <flux:link :href="route('accreditations.show', $assignment->accreditation)" wire:navigate class="font-medium text-zinc-900 dark:text-white">
                                {{ $assignment->accreditation->name }}
                            </flux:link>
                        @else
                            <span class="font-medium text-zinc-900 dark:text-white">{{ $assignment->accreditation->name }}</span>
                        @endif
                        <span @class([
                            'inline-flex shrink-0 rounded-full px-2.5 py-0.5 text-xs font-medium',
                            'bg-huddle-comp/20 text-huddle-comp' => $assignment->is_active && $assignment->accreditation->is_active,
                            'bg-zinc-500/15 text-zinc-600 dark:text-zinc-300' => ! $assignment->is_active || ! $assignment->accreditation->is_active,
                        ])>
                            @if ($assignment->is_active && $assignment->accreditation->is_active)
                                {{ __('Active') }}
                            @else
                                {{ __('Inactive') }}
                            @endif
                        </span>
                    </li>
                @endforeach
            </ul>
        @endif
    </div>
</div>

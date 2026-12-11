<div class="flex h-full w-full flex-1 flex-col gap-6">
    <div>
        <x-accreditations-mode-nav mode="detail" />
        <flux:link :href="route('accreditations.index')" wire:navigate class="mt-4 inline-flex items-center gap-1 text-sm">
            <x-material-icon name="arrow_back" class="text-[1rem]" />
            {{ __('Back to accreditations') }}
        </flux:link>
        <flux:heading size="xl" class="mt-2 inline-flex items-center gap-2.5">
            <span class="flex size-10 items-center justify-center rounded-xl bg-huddle-primary/15 text-huddle-primary">
                <x-material-icon name="verified" class="text-[1.5rem]" />
            </span>
            {{ $accreditation->name }}
        </flux:heading>
        @if ($this->heldByViewer)
            <p class="mt-3 inline-flex items-center gap-1.5 rounded-full bg-huddle-comp/20 px-3 py-1 text-sm font-medium text-lime-950 dark:text-lime-100">
                <x-material-icon name="verified" class="text-[1rem]" />
                {{ __('You hold this accreditation.') }}
            </p>
        @endif
    </div>

    <div class="rounded-xl border border-zinc-200 border-s-4 border-s-huddle-primary bg-white p-5 dark:border-zinc-700 dark:border-s-huddle-primary dark:bg-zinc-900">
        <flux:heading size="lg">{{ __('Details') }}</flux:heading>
        @if (filled($accreditation->description))
            <p class="mt-3 whitespace-pre-wrap text-sm leading-relaxed text-zinc-700 dark:text-zinc-200">{{ $accreditation->description }}</p>
        @else
            <flux:text class="mt-3">{{ __('No description provided.') }}</flux:text>
        @endif
        <div class="mt-4 flex flex-wrap gap-2">
            <span class="inline-flex items-center gap-1 rounded-full bg-huddle-primary/10 px-2.5 py-1 text-xs font-medium text-huddle-primary">
                <x-material-icon name="groups" class="text-[0.875rem]" />
                {{ trans_choice(':count holder|:count holders', $this->holderCount, ['count' => $this->holderCount]) }}
            </span>
            <span class="inline-flex items-center gap-1 rounded-full bg-huddle-accent/10 px-2.5 py-1 text-xs font-medium text-fuchsia-800 dark:text-huddle-accent">
                <x-material-icon name="supervisor_account" class="text-[0.875rem]" />
                {{ trans_choice(':count mentor|:count mentors', $this->mentorCount, ['count' => $this->mentorCount]) }}
            </span>
        </div>
    </div>

    <div class="rounded-xl border border-zinc-200 border-s-4 border-s-huddle-accent bg-white p-5 dark:border-zinc-700 dark:border-s-huddle-accent dark:bg-zinc-900">
        <div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
            <div>
                <flux:heading size="lg" class="inline-flex items-center gap-2">
                    <x-material-icon name="supervisor_account" class="text-[1.375rem] text-huddle-accent" />
                    {{ __('Mentors') }}
                </flux:heading>
                <flux:text class="mt-1">{{ __('Find someone to ask about this accreditation.') }}</flux:text>
            </div>
            <div class="w-full sm:max-w-xs">
                <flux:input
                    wire:model.live.debounce.300ms="mentorSearch"
                    :label="__('Find a mentor')"
                    :placeholder="__('Search mentors...')"
                >
                    <x-slot:iconLeading>
                        <x-material-icon name="search" class="text-[1.25rem] text-zinc-400" />
                    </x-slot:iconLeading>
                </flux:input>
            </div>
        </div>

        <flux:text class="mt-4 text-sm text-zinc-500">
            {{ trans_choice(':count mentor|:count mentors', $this->mentors->count(), ['count' => $this->mentors->count()]) }}
        </flux:text>

        @if ($this->mentors->isEmpty())
            <flux:text class="mt-4">
                {{ filled(trim($mentorSearch)) ? __('No mentors match that search.') : __('No mentors listed for this accreditation.') }}
            </flux:text>
        @else
            <ul class="mt-4 grid gap-2 sm:grid-cols-2">
                @foreach ($this->mentors as $mentor)
                    <li wire:key="accreditation-mentor-{{ $mentor->id }}" class="flex items-center gap-2 rounded-lg bg-zinc-50 px-2 py-1.5 text-sm dark:bg-zinc-800/60">
                        <x-user-avatar :user="$mentor" size="sm" />
                        <x-user-link :user="$mentor" />
                    </li>
                @endforeach
            </ul>
        @endif
    </div>

    <div class="overflow-hidden rounded-xl border border-zinc-200 bg-white dark:border-zinc-700 dark:bg-zinc-900">
        <div class="flex flex-col gap-4 border-b border-zinc-200 p-5 dark:border-zinc-700 sm:flex-row sm:items-end sm:justify-between">
            <div>
                <flux:heading size="lg" class="inline-flex items-center gap-2">
                    <x-material-icon name="groups" class="text-[1.375rem] text-huddle-primary" />
                    {{ __('Accredited members') }}
                </flux:heading>
                <flux:text class="mt-1">{{ __('Members who currently hold this accreditation.') }}</flux:text>
            </div>
            <div class="w-full sm:max-w-xs">
                <flux:input
                    wire:model.live.debounce.300ms="memberSearch"
                    :label="__('Search members')"
                    :placeholder="__('Search by name...')"
                >
                    <x-slot:iconLeading>
                        <x-material-icon name="search" class="text-[1.25rem] text-zinc-400" />
                    </x-slot:iconLeading>
                </flux:input>
            </div>
        </div>

        @if ($this->holders->isEmpty())
            <div class="px-5 py-10 text-center">
                <flux:text>
                    {{ filled(trim($memberSearch)) ? __('No members match that search.') : __('No active holders yet.') }}
                </flux:text>
            </div>
        @else
            @php
                $viewerId = auth()->id();
            @endphp
            <flux:table>
                <flux:table.columns>
                    <flux:table.column sortable :sorted="$sortBy === 'name'" :direction="$sortBy === 'name' ? $sortDirection : null" wire:click="sort('name')" class="min-w-[12rem] border-s-4 border-s-transparent">
                        {{ __('Member') }}
                    </flux:table.column>
                    <flux:table.column sortable :sorted="$sortBy === 'accredited_at'" :direction="$sortBy === 'accredited_at' ? $sortDirection : null" wire:click="sort('accredited_at')">
                        {{ __('Accredited') }}
                    </flux:table.column>
                </flux:table.columns>
                <flux:table.rows>
                    @foreach ($this->holders as $assignment)
                        @php
                            $isViewer = $assignment->user_id === $viewerId;
                        @endphp
                        <flux:table.row
                            wire:key="holder-{{ $assignment->id }}"
                            @class([
                                'bg-huddle-comp/20 dark:bg-huddle-comp/15' => $isViewer,
                            ])
                        >
                            <flux:table.cell @class([
                                'border-s-4 ps-3',
                                'border-s-huddle-comp' => $isViewer,
                                'border-s-transparent' => ! $isViewer,
                            ])>
                                <div class="flex items-center gap-2">
                                    <x-user-avatar :user="$assignment->user" size="sm" />
                                    <x-user-link :user="$assignment->user" />
                                    @if ($isViewer)
                                        <span class="inline-flex items-center rounded-full bg-huddle-comp/30 px-2 py-0.5 text-xs font-medium text-lime-950 dark:text-lime-100">
                                            {{ __('You') }}
                                        </span>
                                    @endif
                                </div>
                            </flux:table.cell>
                            <flux:table.cell class="whitespace-nowrap">
                                {{ $assignment->created_at?->format('j M Y') }}
                            </flux:table.cell>
                        </flux:table.row>
                    @endforeach
                </flux:table.rows>
            </flux:table>

            @if ($this->holders->hasPages())
                <div class="border-t border-zinc-200 px-4 py-3 dark:border-zinc-700">
                    {{ $this->holders->links() }}
                </div>
            @endif
        @endif
    </div>
</div>

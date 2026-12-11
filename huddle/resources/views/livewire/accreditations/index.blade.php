<div class="flex h-full w-full flex-1 flex-col gap-6">
    <div>
        <flux:heading size="xl" class="inline-flex items-center gap-2.5">
            <span class="flex size-10 items-center justify-center rounded-xl bg-huddle-primary/15 text-huddle-primary">
                <x-material-icon name="{{ $tab === 'mentors' ? 'supervisor_account' : 'verified' }}" class="text-[1.5rem]" />
            </span>
            {{ $tab === 'mentors' ? __('Mentors') : __('Accreditations') }}
        </flux:heading>
        <flux:text class="mt-1">
            {{ $tab === 'mentors'
                ? __('People you can ask for guidance on each accreditation.')
                : __('See who holds each accreditation and who to ask for guidance.') }}
        </flux:text>
    </div>

    <x-accreditations-mode-nav :mode="$tab === 'mentors' ? 'mentors' : 'browse'" />

    <div class="rounded-xl border border-zinc-200 border-s-4 border-s-huddle-primary bg-zinc-50/80 p-4 dark:border-zinc-700 dark:border-s-huddle-primary dark:bg-zinc-800/40 sm:p-5">
        <div class="w-full sm:max-w-md">
            <flux:input
                wire:model.live.debounce.300ms="search"
                :label="__('Search')"
                :placeholder="$tab === 'mentors' ? __('Mentor or accreditation...') : __('Accreditation, holder, or mentor...')"
            >
                <x-slot:iconLeading>
                    <x-material-icon name="search" class="text-[1.25rem] text-zinc-400" />
                </x-slot:iconLeading>
            </flux:input>
        </div>
        <div class="mt-3 space-y-1 text-sm text-zinc-500">
            @if ($tab === 'mentors')
                <p>{{ trans_choice(':count mentor|:count mentors', $this->mentors->count(), ['count' => $this->mentors->count()]) }}</p>
            @else
                <p>{{ trans_choice(':count accreditation|:count accreditations', $this->accreditations->total(), ['count' => $this->accreditations->total()]) }}</p>
                <p class="flex items-center gap-2">
                    <span class="inline-block h-3 w-1 rounded-full bg-huddle-comp" aria-hidden="true"></span>
                    {{ __('Highlighted rows are accreditations you currently hold.') }}
                </p>
            @endif
        </div>
    </div>

    @if ($tab === 'mentors')
        @if ($this->mentors->isEmpty())
            <div class="flex flex-col items-center justify-center gap-3 rounded-xl border border-zinc-200 bg-white px-6 py-16 text-center shadow-sm dark:border-zinc-700 dark:bg-zinc-900 dark:shadow-none">
                <div class="flex size-14 items-center justify-center rounded-full bg-huddle-primary/10 text-huddle-primary">
                    <x-material-icon name="supervisor_account" class="text-[2rem]" />
                </div>
                <flux:heading size="lg">
                    {{ filled(trim($search)) ? __('No matching mentors') : __('No mentors yet') }}
                </flux:heading>
                <flux:text>
                    {{ filled(trim($search)) ? __('Try a different search term.') : __('Mentors assigned to active accreditations will appear here.') }}
                </flux:text>
            </div>
        @else
            <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                @foreach ($this->mentors as $mentor)
                    <article
                        wire:key="public-mentor-{{ $mentor->id }}"
                        class="flex flex-col gap-4 rounded-xl border border-zinc-200 border-s-4 border-s-huddle-accent bg-white p-5 shadow-sm dark:border-zinc-700 dark:border-s-huddle-accent dark:bg-zinc-900 dark:shadow-none"
                    >
                        <div class="flex items-center gap-3">
                            <x-user-avatar :user="$mentor" size="md" />
                            <div class="min-w-0">
                                <h2 class="truncate font-semibold text-zinc-900 dark:text-white">
                                    <x-user-link :user="$mentor" class="text-zinc-900 dark:text-white" />
                                </h2>
                                <flux:text class="text-xs text-zinc-500">
                                    {{ trans_choice(':count accreditation|:count accreditations', $mentor->mentoredAccreditations->count(), ['count' => $mentor->mentoredAccreditations->count()]) }}
                                </flux:text>
                            </div>
                        </div>

                        <div>
                            <flux:text class="mb-2 text-xs font-medium uppercase tracking-wide text-zinc-500">
                                {{ __('Mentors for') }}
                            </flux:text>
                            <div class="flex flex-wrap gap-1.5">
                                @foreach ($mentor->mentoredAccreditations as $accreditation)
                                    <a
                                        href="{{ route('accreditations.show', $accreditation) }}"
                                        wire:navigate
                                        wire:key="mentor-{{ $mentor->id }}-acc-{{ $accreditation->id }}"
                                    >
                                        <x-user-flag-badge :name="$accreditation->name" />
                                    </a>
                                @endforeach
                            </div>
                        </div>
                    </article>
                @endforeach
            </div>
        @endif
    @elseif ($this->accreditations->isEmpty())
        <div class="flex flex-col items-center justify-center gap-3 rounded-xl border border-zinc-200 bg-white px-6 py-16 text-center shadow-sm dark:border-zinc-700 dark:bg-zinc-900 dark:shadow-none">
            <div class="flex size-14 items-center justify-center rounded-full bg-huddle-primary/10 text-huddle-primary">
                <x-material-icon name="verified" class="text-[2rem]" />
            </div>
            <flux:heading size="lg">
                {{ filled(trim($search)) ? __('No matching accreditations') : __('No accreditations yet') }}
            </flux:heading>
            <flux:text>
                {{ filled(trim($search)) ? __('Try a different search term.') : __('Active accreditations will appear here for everyone to browse.') }}
            </flux:text>
        </div>
    @else
        <div class="overflow-hidden rounded-xl border border-zinc-200 bg-white dark:border-zinc-700 dark:bg-zinc-900">
            <flux:table>
                <flux:table.columns>
                    <flux:table.column sortable :sorted="$sortBy === 'name'" :direction="$sortBy === 'name' ? $sortDirection : null" wire:click="sort('name')" class="min-w-[12rem] border-s-4 border-s-transparent">
                        {{ __('Accreditation') }}
                    </flux:table.column>
                    <flux:table.column sortable :sorted="$sortBy === 'holders'" :direction="$sortBy === 'holders' ? $sortDirection : null" wire:click="sort('holders')">
                        {{ __('Holders') }}
                    </flux:table.column>
                    <flux:table.column sortable :sorted="$sortBy === 'mentors'" :direction="$sortBy === 'mentors' ? $sortDirection : null" wire:click="sort('mentors')" class="hidden sm:table-cell">
                        {{ __('Mentors') }}
                    </flux:table.column>
                    <flux:table.column sortable :sorted="$sortBy === 'held'" :direction="$sortBy === 'held' ? $sortDirection : null" wire:click="sort('held')">
                        {{ __('Yours') }}
                    </flux:table.column>
                </flux:table.columns>

                <flux:table.rows>
                    @foreach ($this->accreditations as $accreditation)
                        @php
                            $held = (bool) $accreditation->held_by_me;
                        @endphp
                        <flux:table.row
                            wire:key="accreditation-{{ $accreditation->id }}"
                            wire:click="viewAccreditation({{ $accreditation->id }})"
                            @class([
                                'cursor-pointer transition',
                                'bg-huddle-comp/20 hover:bg-huddle-comp/30 dark:bg-huddle-comp/15 dark:hover:bg-huddle-comp/25' => $held,
                                'hover:bg-zinc-50 dark:hover:bg-zinc-800/60' => ! $held,
                            ])
                        >
                            <flux:table.cell variant="strong" @class([
                                'max-w-md border-s-4 ps-3',
                                'border-s-huddle-comp' => $held,
                                'border-s-transparent' => ! $held,
                            ])>
                                <div class="min-w-0">
                                    <a
                                        href="{{ route('accreditations.show', $accreditation) }}"
                                        wire:navigate
                                        wire:click.stop
                                        class="font-medium text-zinc-900 hover:underline dark:text-white"
                                    >
                                        {{ $accreditation->name }}
                                    </a>
                                    @if (filled($accreditation->description))
                                        <p class="mt-0.5 line-clamp-1 text-sm text-zinc-500">{{ $accreditation->description }}</p>
                                    @endif
                                </div>
                            </flux:table.cell>
                            <flux:table.cell>
                                <span class="inline-flex items-center gap-1 text-sm">
                                    <x-material-icon name="groups" class="text-[1rem] text-huddle-primary" />
                                    {{ $accreditation->active_holders_count }}
                                </span>
                            </flux:table.cell>
                            <flux:table.cell class="hidden sm:table-cell">
                                <span class="inline-flex items-center gap-1 text-sm">
                                    <x-material-icon name="supervisor_account" class="text-[1rem] text-huddle-accent" />
                                    {{ $accreditation->mentors_count }}
                                </span>
                            </flux:table.cell>
                            <flux:table.cell>
                                @if ($held)
                                    <span class="inline-flex items-center gap-1 rounded-full bg-huddle-comp/30 px-2 py-0.5 text-xs font-medium text-lime-950 dark:text-lime-100">
                                        <x-material-icon name="verified" class="text-[0.875rem]" />
                                        {{ __('Yes') }}
                                    </span>
                                @else
                                    <span class="text-zinc-400">—</span>
                                @endif
                            </flux:table.cell>
                        </flux:table.row>
                    @endforeach
                </flux:table.rows>
            </flux:table>

            @if ($this->accreditations->hasPages())
                <div class="border-t border-zinc-200 px-4 py-3 dark:border-zinc-700">
                    {{ $this->accreditations->links() }}
                </div>
            @endif
        </div>
    @endif
</div>

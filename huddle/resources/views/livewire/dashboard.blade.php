<div class="flex h-full w-full flex-1 flex-col gap-6">
    <div class="flex flex-col gap-1 sm:flex-row sm:items-end sm:justify-between">
        <div>
            <flux:heading size="xl">{{ __('Welcome back, :name', ['name' => $this->firstName]) }}</flux:heading>
            <flux:text class="mt-1">{{ __('Your projects, updates, and upcoming events.') }}</flux:text>
        </div>
        <div class="flex flex-wrap gap-2">
            <flux:button variant="ghost" :href="route('events.index')" wire:navigate>
                <span class="inline-flex items-center gap-2">
                    <x-material-icon name="event" class="text-[1.25rem]" />
                    {{ __('Events') }}
                </span>
            </flux:button>
            <flux:button variant="primary" :href="route('projects.index')" wire:navigate>
                <span class="inline-flex items-center gap-2">
                    <x-material-icon name="folder" class="text-[1.25rem]" />
                    {{ __('Projects') }}
                </span>
            </flux:button>
        </div>
    </div>

    @if ($this->membershipDue)
        <div class="flex flex-col gap-3 rounded-xl border border-amber-300 bg-amber-50 p-4 sm:flex-row sm:items-center sm:justify-between dark:border-zinc-700 dark:bg-zinc-900">
            <div>
                <p class="text-lg font-semibold text-zinc-900 dark:text-white">{{ __('Membership payment is due') }}</p>
                <p class="mt-1 text-sm text-zinc-900 dark:text-white">{{ __('Your :period membership is :currency :amount. Update your details and pay to stay covered.', ['period' => $this->membershipDue['period'], 'currency' => $this->membershipDue['currency'], 'amount' => $this->membershipDue['amount']]) }}</p>
                <p class="mt-1 text-sm text-zinc-900 dark:text-white">{{ $this->membershipDue['explanation'] }}</p>
            </div>
            <flux:button variant="primary" :href="route('membership.renew')" wire:navigate>{{ __('Update details and pay') }}</flux:button>
        </div>
    @endif

    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <div class="rounded-xl border border-teal-200/80 border-s-4 border-s-huddle-primary bg-gradient-to-br from-teal-50 to-white p-5 shadow-sm dark:border-teal-800/50 dark:border-s-huddle-primary dark:from-teal-950/40 dark:to-zinc-900">
            <div class="flex items-center gap-2 text-huddle-primary">
                <x-material-icon name="folder" class="text-[1.25rem]" />
                <flux:text class="!text-huddle-primary">{{ __('Active projects') }}</flux:text>
            </div>
            <p class="mt-3 text-3xl font-semibold text-zinc-900 dark:text-white">{{ $this->projectStats['active'] }}</p>
            <flux:text class="mt-1 text-xs">{{ __('You lead, created, or volunteer on') }}</flux:text>
        </div>
        <div class="rounded-xl border border-amber-200/80 border-s-4 border-s-huddle-alt bg-gradient-to-br from-amber-50 to-white p-5 shadow-sm dark:border-amber-800/40 dark:border-s-huddle-alt dark:from-amber-950/30 dark:to-zinc-900">
            <div class="flex items-center gap-2 text-amber-800 dark:text-huddle-alt">
                <x-material-icon name="person" class="text-[1.25rem]" />
                <flux:text class="!text-amber-800 dark:!text-huddle-alt">{{ __('Leading') }}</flux:text>
            </div>
            <p class="mt-3 text-3xl font-semibold text-amber-900 dark:text-huddle-alt">{{ $this->projectStats['leading'] }}</p>
        </div>
        <div class="rounded-xl border border-fuchsia-200/80 border-s-4 border-s-huddle-accent bg-gradient-to-br from-fuchsia-50 to-white p-5 shadow-sm dark:border-fuchsia-800/40 dark:border-s-huddle-accent dark:from-fuchsia-950/30 dark:to-zinc-900">
            <div class="flex items-center gap-2 text-fuchsia-800 dark:text-huddle-accent">
                <x-material-icon name="volunteer_activism" class="text-[1.25rem]" />
                <flux:text class="!text-fuchsia-800 dark:!text-huddle-accent">{{ __('Volunteering') }}</flux:text>
            </div>
            <p class="mt-3 text-3xl font-semibold text-fuchsia-900 dark:text-huddle-accent">{{ $this->projectStats['volunteering'] }}</p>
        </div>
        <div class="rounded-xl border border-lime-200/80 border-s-4 border-s-huddle-comp bg-gradient-to-br from-lime-50 to-white p-5 shadow-sm dark:border-lime-800/40 dark:border-s-huddle-comp dark:from-lime-950/25 dark:to-zinc-900">
            <div class="flex items-center gap-2 text-lime-800 dark:text-huddle-comp">
                <x-material-icon name="bolt" class="text-[1.25rem]" />
                <flux:text class="!text-lime-800 dark:!text-huddle-comp">{{ __('Recent activity') }}</flux:text>
            </div>
            <p class="mt-3 text-3xl font-semibold text-lime-900 dark:text-huddle-comp">{{ $this->projectStats['updated'] }}</p>
            <flux:text class="mt-1 text-xs">{{ __('Comments, volunteers, and photos') }}</flux:text>
        </div>
    </div>

    <div class="grid gap-6 lg:grid-cols-2">
        <div class="overflow-hidden rounded-xl border border-zinc-200 border-s-4 border-s-huddle-primary bg-white dark:border-zinc-700 dark:border-s-huddle-primary dark:bg-zinc-900">
            <div class="flex items-center justify-between border-b border-teal-100 bg-teal-50/50 px-5 py-4 dark:border-teal-900/40 dark:bg-teal-950/30">
                <flux:heading size="lg" class="inline-flex items-center gap-2">
                    <x-material-icon name="update" class="text-[1.375rem] text-huddle-primary" />
                    {{ __('Your project updates') }}
                </flux:heading>
                <flux:link :href="route('projects.index')" wire:navigate>{{ __('View all') }}</flux:link>
            </div>
            @if ($this->projectUpdates->isEmpty())
                <div class="flex flex-col items-center gap-2 px-5 py-8 text-center">
                    <flux:text>{{ __('No recent activity on your projects.') }}</flux:text>
                    @if ($this->volunteerNeededProjects->isNotEmpty())
                        <flux:text class="text-sm">{{ __('These projects need volunteers:') }}</flux:text>
                        <div class="mt-2 w-full space-y-2 text-start">
                            @foreach ($this->volunteerNeededProjects as $project)
                                <a
                                    href="{{ route('projects.show', $project) }}"
                                    wire:navigate
                                    class="flex items-center justify-between gap-3 rounded-lg border border-zinc-200 px-3 py-2 transition hover:bg-zinc-50 dark:border-zinc-700 dark:hover:bg-zinc-800/50"
                                    wire:key="need-vol-{{ $project->id }}"
                                >
                                    <span class="truncate text-sm font-medium text-zinc-900 dark:text-white">{{ $project->name }}</span>
                                    <x-project-status-badge :status="$project->project_status" />
                                </a>
                            @endforeach
                        </div>
                    @else
                        <flux:button variant="primary" size="sm" :href="route('projects.index')" wire:navigate>{{ __('Browse projects') }}</flux:button>
                    @endif
                </div>
            @else
                <div class="divide-y divide-zinc-200 dark:divide-zinc-700">
                    @foreach ($this->projectUpdates as $activity)
                        <a
                            href="{{ route('projects.show', $activity['project']) }}"
                            wire:navigate
                            class="flex items-start justify-between gap-3 px-5 py-4 transition hover:bg-zinc-50 dark:hover:bg-zinc-800/50"
                            wire:key="update-{{ $activity['type'] }}-{{ $activity['project']->id }}-{{ $activity['at']->timestamp }}"
                        >
                            <div class="min-w-0">
                                <p class="truncate font-medium text-zinc-900 dark:text-white">{{ $activity['project']->name }}</p>
                                <p class="mt-0.5 text-sm text-zinc-600 dark:text-zinc-300">{{ $activity['summary'] }}</p>
                                <p class="mt-0.5 flex flex-wrap items-center gap-x-2 gap-y-1 text-xs text-zinc-500">
                                    <span>{{ $this->involvementLabel($activity['project']) }}</span>
                                    <span aria-hidden="true">·</span>
                                    <span>{{ $activity['at']->diffForHumans() }}</span>
                                </p>
                                @if ($activity['project']->categories->isNotEmpty())
                                    <div class="mt-1.5 flex flex-wrap gap-1.5">
                                        @foreach ($activity['project']->categories as $category)
                                            <x-user-flag-badge :name="$category->name" wire:key="update-{{ $activity['project']->id }}-cat-{{ $category->id }}" />
                                        @endforeach
                                    </div>
                                @endif
                            </div>
                            <x-project-status-badge :status="$activity['project']->project_status" />
                        </a>
                    @endforeach
                </div>
            @endif
        </div>

        <div class="overflow-hidden rounded-xl border border-zinc-200 border-s-4 border-s-huddle-alt bg-white dark:border-zinc-700 dark:border-s-huddle-alt dark:bg-zinc-900">
            <div class="flex items-center justify-between border-b border-amber-100 bg-amber-50/50 px-5 py-4 dark:border-amber-900/40 dark:bg-amber-950/25">
                <div>
                    <flux:heading size="lg" class="inline-flex items-center gap-2">
                        <x-material-icon name="event" class="text-[1.375rem] text-huddle-alt" />
                        {{ __('Upcoming events') }}
                    </flux:heading>
                    @if ($this->eventStats['volunteering'] > 0)
                        <flux:text class="mt-0.5 text-xs">
                            {{ trans_choice(':count you are volunteering on|:count you are volunteering on', $this->eventStats['volunteering'], ['count' => $this->eventStats['volunteering']]) }}
                        </flux:text>
                    @endif
                </div>
                <flux:link :href="route('events.index')" wire:navigate>{{ __('View all') }}</flux:link>
            </div>
            @if ($this->upcomingEvents->isEmpty())
                <div class="flex flex-col items-center gap-2 px-5 py-8 text-center">
                    <flux:text>{{ __('No upcoming events.') }}</flux:text>
                    <flux:button variant="primary" size="sm" :href="route('events.index')" wire:navigate>{{ __('Browse events') }}</flux:button>
                </div>
            @else
                <div class="divide-y divide-zinc-200 dark:divide-zinc-700">
                    @foreach ($this->upcomingEvents as $event)
                        <a href="{{ route('events.show', $event) }}" wire:navigate class="block px-5 py-4 transition hover:bg-zinc-50 dark:hover:bg-zinc-800/50" wire:key="upcoming-event-{{ $event->id }}">
                            <div class="flex flex-wrap items-center gap-2">
                                <p class="font-medium text-zinc-900 dark:text-white">{{ $event->name }}</p>
                                @if ($this->isVolunteeringOnEvent($event))
                                    <span class="inline-flex items-center rounded-full bg-huddle-accent/15 px-2 py-0.5 text-xs font-medium text-huddle-accent">
                                        {{ __('Volunteering') }}
                                    </span>
                                @endif
                            </div>
                            <p class="mt-0.5 flex flex-wrap items-center gap-x-3 gap-y-1 text-sm text-zinc-500">
                                <span class="inline-flex items-center gap-1">
                                    <x-material-icon name="schedule" class="inline !text-[0.875rem]" />
                                    {{ $event->start_time->format('j M Y, H:i') }}
                                </span>
                                <span class="inline-flex items-center gap-1">
                                    <x-material-icon name="location_on" class="inline !text-[0.875rem]" />
                                    {{ $event->location }}
                                </span>
                            </p>
                        </a>
                    @endforeach
                </div>
            @endif
        </div>
    </div>

    <div class="overflow-hidden rounded-xl border border-zinc-200 border-s-4 border-s-huddle-comp bg-white dark:border-zinc-700 dark:border-s-huddle-comp dark:bg-zinc-900">
        <div class="flex items-center justify-between border-b border-lime-100 bg-lime-50/50 px-5 py-4 dark:border-lime-900/40 dark:bg-lime-950/20">
            <flux:heading size="lg" class="inline-flex items-center gap-2">
                <x-material-icon name="category" class="text-[1.375rem] text-huddle-comp" />
                {{ __('Your projects by category') }}
            </flux:heading>
            <flux:link :href="route('projects.index')" wire:navigate>{{ __('Browse all') }}</flux:link>
        </div>

        @if ($this->projectsByCategory->isEmpty())
            <div class="flex flex-col items-center gap-2 px-5 py-10 text-center">
                <flux:text>{{ __('You are not on any active projects yet.') }}</flux:text>
                <flux:button variant="primary" size="sm" :href="route('projects.index')" wire:navigate>{{ __('Find a project') }}</flux:button>
            </div>
        @else
            <div class="divide-y divide-zinc-200 dark:divide-zinc-700">
                @foreach ($this->projectsByCategory as $categoryName => $projects)
                    <div class="px-5 py-4" wire:key="dash-cat-{{ md5($categoryName) }}">
                        <div class="mb-3 flex items-center gap-2">
                            <x-user-flag-badge :name="$categoryName" />
                            <flux:text class="text-xs text-zinc-500">
                                {{ trans_choice(':count project|:count projects', $projects->count(), ['count' => $projects->count()]) }}
                            </flux:text>
                        </div>
                        <div class="grid gap-2 sm:grid-cols-2">
                            @foreach ($projects as $project)
                                <a
                                    href="{{ route('projects.show', $project) }}"
                                    wire:navigate
                                    class="flex items-center justify-between gap-3 rounded-lg border border-zinc-200 px-3 py-3 transition hover:border-huddle-primary/40 hover:bg-zinc-50 dark:border-zinc-700 dark:hover:bg-zinc-800/50"
                                    wire:key="dash-cat-project-{{ $categoryName }}-{{ $project->id }}"
                                >
                                    <div class="min-w-0">
                                        <p class="truncate text-sm font-medium text-zinc-900 dark:text-white">{{ $project->name }}</p>
                                        <p class="mt-0.5 text-xs text-zinc-500">{{ $this->involvementLabel($project) }}</p>
                                    </div>
                                    <x-project-status-badge :status="$project->project_status" />
                                </a>
                            @endforeach
                        </div>
                    </div>
                @endforeach
            </div>
        @endif
    </div>
</div>

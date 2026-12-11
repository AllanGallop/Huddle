<div class="flex w-full flex-col gap-6">
    <div>
        <flux:heading size="xl">{{ __('Privacy administration') }}</flux:heading>
        <flux:text>{{ __('Deadlines and retention rules are configuration. They do not decide exemptions or delete records on their own.') }}</flux:text>
        <flux:text class="mt-2">{{ __('A restored backup can bring personal data back. After any restore, run gdpr:apply-erasure-markers before the application is used again.') }}</flux:text>
    </div>

    @if (session('status'))
        <div class="rounded-lg border border-huddle-comp/40 bg-huddle-comp/10 px-4 py-3 text-sm">{{ session('status') }}</div>
    @endif

    <div class="flex flex-wrap gap-2">
        @foreach (['quality' => 'Data quality', 'requests' => 'Requests', 'exports' => 'Exports', 'retention' => 'Retention', 'erasure' => 'Erasure', 'audit' => 'Audit'] as $key => $label)
            <flux:button size="sm" wire:click="$set('section', '{{ $key }}')">{{ __($label) }}</flux:button>
        @endforeach
    </div>

    @if ($section === 'quality')
        <div class="grid gap-4 md:grid-cols-4">
            <a class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-700" href="{{ route('membership.members.index', ['coverage' => '']) }}">{{ __('Missing required information') }}: {{ $missingCount }}</a>
            <a class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-700" href="{{ route('membership.members.index') }}">{{ __('Possible duplicates') }}: {{ $duplicateCount }}</a>
            <a class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-700" href="{{ route('membership.members.index') }}">{{ __('Details awaiting confirmation') }}: {{ $unconfirmedCount }}</a>
            <a class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-700" href="{{ route('membership.members.index') }}">{{ __('Imported records awaiting review') }}: {{ $importedCount }}</a>
        </div>
    @endif

    @if ($section === 'requests')
        <form wire:submit="saveRequest" class="grid gap-4 md:grid-cols-2">
            <flux:select wire:model="request_type" :label="__('Type')">
                @foreach (\App\Models\PrivacyRequest::TYPES as $type)
                    <option value="{{ $type }}">{{ str($type)->headline() }}</option>
                @endforeach
            </flux:select>
            <flux:select wire:model="request_member_id" :label="__('Member')">
                <option value="">{{ __('None') }}</option>
                @foreach ($members as $member)
                    <option value="{{ $member->id }}">{{ $member->membership_number }} {{ $member->name }}</option>
                @endforeach
            </flux:select>
            <flux:select wire:model="request_user_id" :label="__('Account')">
                <option value="">{{ __('None') }}</option>
                @foreach ($users as $user)
                    <option value="{{ $user->id }}">{{ $user->name }}</option>
                @endforeach
            </flux:select>
            <flux:input wire:model="received_on" type="date" :label="__('Received')" />
            <flux:select wire:model="verification_status" :label="__('Identity verification')">
                <option value="unverified">{{ __('Unverified') }}</option>
                <option value="verified">{{ __('Verified') }}</option>
                <option value="failed">{{ __('Failed') }}</option>
            </flux:select>
            <flux:select wire:model="owner_user_id" :label="__('Owner')">
                <option value="">{{ __('Unassigned') }}</option>
                @foreach ($users as $user)
                    <option value="{{ $user->id }}">{{ $user->name }}</option>
                @endforeach
            </flux:select>
            <flux:input wire:model="due_adjustment_reason" :label="__('Due-date note')" />
            <flux:select wire:model="request_status" :label="__('Status')">
                <option value="open">{{ __('Open') }}</option>
                <option value="in_progress">{{ __('In progress') }}</option>
                <option value="completed">{{ __('Completed') }}</option>
                <option value="rejected">{{ __('Rejected') }}</option>
            </flux:select>
            <flux:button type="submit" variant="primary">{{ __('Record request') }}</flux:button>
        </form>
        <ul class="divide-y divide-zinc-200 text-sm dark:divide-zinc-700">
            @foreach ($requests as $request)
                <li class="py-3">
                    {{ str($request->type)->headline() }} · {{ __('Due') }} {{ $request->due_on->toFormattedDateString() }} · {{ $request->status }}
                    @if ($request->member_id)
                        <flux:button size="sm" wire:click="preparePackage({{ $request->member_id }})">{{ __('Prepare package') }}</flux:button>
                    @endif
                </li>
            @endforeach
        </ul>
    @endif

    @if ($section === 'exports')
        <flux:text>{{ __('An automated package is a review file. It does not claim to be a complete privacy response, and it is not emailed.') }}</flux:text>
        <ul class="divide-y divide-zinc-200 text-sm dark:divide-zinc-700">
            @foreach ($exports as $export)
                <li class="flex items-center justify-between gap-3 py-3">
                    <span>#{{ $export->id }} · {{ $export->reviewed_at ? __('Reviewed') : __('Awaiting review') }}</span>
                    <span class="flex gap-2">
                        @unless ($export->reviewed_at)
                            <flux:button size="sm" wire:click="reviewPackage({{ $export->id }})">{{ __('Mark reviewed') }}</flux:button>
                        @else
                            <a class="text-huddle-primary" href="{{ route('gdpr.exports.download', $export) }}">{{ __('Download') }}</a>
                        @endunless
                    </span>
                </li>
            @endforeach
        </ul>
    @endif

    @if ($section === 'retention')
        <form wire:submit="saveRule" class="grid gap-4 md:grid-cols-3">
            <flux:input wire:model="rule_category" :label="__('Category')" />
            <flux:select wire:model="rule_clock" :label="__('Clock starts')">
                <option value="created_at">{{ __('Record created') }}</option>
                <option value="imported_at">{{ __('Imported') }}</option>
                <option value="details_confirmed_at">{{ __('Details confirmed') }}</option>
            </flux:select>
            <flux:input wire:model="rule_days" type="number" :label="__('Days')" />
            <flux:button type="submit">{{ __('Save inactive rule') }}</flux:button>
        </form>
        <ul class="divide-y divide-zinc-200 text-sm dark:divide-zinc-700">
            @foreach ($rules as $rule)
                <li class="flex items-center justify-between py-3">
                    <span>{{ $rule->category }} · {{ $rule->clock_event }} · {{ $rule->days }} {{ $rule->approved_at ? __('Approved') : __('Not approved') }}</span>
                    @can('gdpr.retention')
                        @unless ($rule->approved_at)
                            <flux:button size="sm" wire:click="approveRule({{ $rule->id }})">{{ __('Approve') }}</flux:button>
                        @endunless
                    @endcan
                </li>
            @endforeach
        </ul>
        <div class="space-y-3">
            @foreach ($due as $row)
                <div class="rounded-lg border border-zinc-200 p-3 text-sm dark:border-zinc-700">
                    <div>{{ __('Member') }} {{ $row['subject_id'] }} · {{ __('Due') }} {{ $row['due_on'] }}</div>
                    <div>{{ $row['reason'] }}</div>
                    <div>{{ $row['held'] ? __('On hold') : __('No hold') }}</div>
                    @can('gdpr.retention')
                        <flux:input wire:model="hold_reason" :label="__('Hold reason')" />
                        <flux:button size="sm" wire:click="holdMember({{ $row['subject_id'] }})">{{ __('Place hold') }}</flux:button>
                        <flux:button size="sm" wire:click="decide({{ $row['subject_id'] }}, 'retain')">{{ __('Record retain') }}</flux:button>
                    @endcan
                </div>
            @endforeach
        </div>
    @endif

    @if ($section === 'erasure')
        <form wire:submit="previewErasure" class="space-y-4">
            <flux:select wire:model="erasure_member_id" :label="__('Member')">
                <option value="">{{ __('Choose') }}</option>
                @foreach ($members as $member)
                    <option value="{{ $member->id }}">{{ $member->membership_number }} {{ $member->name }}</option>
                @endforeach
            </flux:select>
            <flux:checkbox wire:model="erase_account" :label="__('Also erase the linked Huddle account')" />
            <flux:button type="submit">{{ __('Preview') }}</flux:button>
        </form>
        @if ($erasurePreview)
            <div class="space-y-2 text-sm">
                <div>{{ __('Anonymise') }}: {{ implode(', ', $erasurePreview['anonymise']) }}</div>
                <div>{{ __('Retain payments') }}: {{ $erasurePreview['retain']['payments'] }}</div>
                <div>{{ $erasurePreview['account'] }}</div>
            </div>
            @can('gdpr.retention')
                <form wire:submit="confirmErasure" class="space-y-4">
                    <flux:input wire:model="erasure_justification" :label="__('Justification')" required />
                    <flux:checkbox wire:model="erasure_confirmed" :label="__('I confirm this erasure')" />
                    <flux:button type="submit" variant="danger">{{ __('Erase') }}</flux:button>
                </form>
            @endcan
        @endif
    @endif

    @if ($section === 'audit')
        <ul class="divide-y divide-zinc-200 text-sm dark:divide-zinc-700">
            @foreach ($audit as $event)
                <li class="py-2">{{ $event->created_at }} · {{ $event->action }} · {{ $event->subject_type }} {{ $event->subject_id }}</li>
            @endforeach
        </ul>
    @endif
</div>

<div class="mx-auto flex w-full max-w-lg flex-col gap-6">
    <div>
        <flux:heading size="xl">{{ __('Membership documents') }}</flux:heading>
        <flux:text>{{ __('Renewal only asks for the latest active version of each required document.') }}</flux:text>
    </div>
    @if (session('status'))
        <div class="rounded-lg border border-huddle-comp/40 bg-huddle-comp/10 px-4 py-3 text-sm">{{ session('status') }}</div>
    @endif
    <form wire:submit="save" class="space-y-4">
        <flux:input wire:model="document_key" :label="__('Identifier')" placeholder="membership_rules" required />
        <flux:input wire:model="version" :label="__('Version')" required />
        <flux:input wire:model="title" :label="__('Title')" required />
        <label class="text-sm font-medium">{{ __('Text') }}</label>
        <textarea wire:model="body" class="w-full rounded-lg border border-zinc-300 p-2 dark:border-zinc-600" rows="4"></textarea>
        <flux:input wire:model="url" :label="__('URL')" />
        <flux:checkbox wire:model="required_for_renewal" :label="__('Required for renewal')" />
        <flux:button type="submit" variant="primary">{{ __('Save version') }}</flux:button>
    </form>
    <ul class="divide-y divide-zinc-200 dark:divide-zinc-700">
        @foreach ($documents as $document)
            <li class="py-3 text-sm">{{ $document->title }} · {{ $document->document_key }} {{ $document->version }}</li>
        @endforeach
    </ul>
</div>

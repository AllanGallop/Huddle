<div class="mx-auto flex w-full max-w-3xl flex-col gap-6">
    <div>
        <flux:heading size="xl">{{ __('Import members') }}</flux:heading>
        <flux:text class="mt-1">{{ __('Upload a CSV exported from Excel. This does not create accounts, send email, or record payments.') }}</flux:text>
        <a class="text-sm text-huddle-primary" href="{{ route('membership.members.template') }}">{{ __('Download the template') }}</a>
    </div>

    @if (session('status'))
        <div class="rounded-lg border border-huddle-comp/40 bg-huddle-comp/10 px-4 py-3 text-sm">{{ session('status') }}</div>
    @endif

    <div class="space-y-4 rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
        <flux:input type="file" wire:model="upload" :label="__('CSV file')" />
        <flux:select wire:model="dateFormat" :label="__('Date format')">
            <option value="d/m/Y">DD/MM/YYYY</option>
            <option value="Y-m-d">YYYY-MM-DD</option>
            <option value="m/d/Y">MM/DD/YYYY</option>
        </flux:select>
        <flux:checkbox wire:model="overwriteBlanks" :label="__('Overwrite stored values with blank cells')" />
        @foreach ($fields as $field)
            @if ($headers !== [])
                <flux:select wire:model="columnMap.{{ $field }}" :label="$field">
                    <option value="">{{ __('Ignore') }}</option>
                    @foreach ($headers as $header)
                        <option value="{{ $header }}">{{ $header }}</option>
                    @endforeach
                </flux:select>
            @endif
        @endforeach
        <div class="flex gap-2">
            <flux:button type="button" wire:click="preview" :disabled="! $importId">{{ __('Preview') }}</flux:button>
            <flux:button type="button" variant="primary" wire:click="confirm" :disabled="$preview === []">{{ __('Confirm import') }}</flux:button>
        </div>
    </div>

    @foreach ($fileErrors as $error)
        <flux:text class="text-red-600">{{ $error }}</flux:text>
    @endforeach

    @if ($preview !== [])
        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead>
                    <tr>
                        <th class="px-3 py-2">{{ __('Line') }}</th>
                        <th class="px-3 py-2">{{ __('Number') }}</th>
                        <th class="px-3 py-2">{{ __('Name') }}</th>
                        <th class="px-3 py-2">{{ __('Issues') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($preview as $row)
                        <tr wire:key="import-row-{{ $row['line'] }}">
                            <td class="px-3 py-2">{{ $row['line'] }}</td>
                            <td class="px-3 py-2">{{ $row['values']['membership_number'] ?? '' }}</td>
                            <td class="px-3 py-2">{{ $row['values']['name'] ?? '' }}</td>
                            <td class="px-3 py-2">
                                {{ implode(' ', $row['errors']) }}
                                {{ implode(' ', $row['warnings']) }}
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    @if ($result)
        <flux:text>
            {{ __('Created :created, updated :updated, skipped :skipped.', [
                'created' => $result['created'],
                'updated' => $result['updated'],
                'skipped' => $result['skipped'],
            ]) }}
        </flux:text>
    @endif
</div>

<div class="rounded-xl border border-zinc-200 bg-white p-5 dark:border-zinc-700 dark:bg-zinc-900">
    <flux:heading size="lg" class="inline-flex items-center gap-2">
        <x-material-icon name="payments" class="text-[1.375rem] text-huddle-primary" />
        {{ __('Finance') }}
    </flux:heading>
    <flux:text class="mt-1">{{ __('Quotes, invoices, and payment tracking.') }}</flux:text>

    <form wire:submit="saveFinancials" class="mt-5 space-y-5">
        <div class="grid gap-4 sm:grid-cols-2">
            <flux:input wire:model="due_date" type="date" :label="__('Due date')" />
            <flux:select wire:model="financial_status" :label="__('Financial status')">
                <flux:select.option value="">{{ __('Not set') }}</flux:select.option>
                @foreach (\App\Models\Project::FINANCIAL_STATUSES as $status)
                    <flux:select.option :value="$status">{{ str($status)->headline() }}</flux:select.option>
                @endforeach
            </flux:select>
        </div>

        <section class="space-y-3 rounded-xl border border-zinc-200 bg-zinc-50/80 p-3 sm:p-4 dark:border-zinc-700 dark:bg-zinc-800/40">
            <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                <div class="min-w-0">
                    <flux:heading size="sm">{{ __('Line items') }}</flux:heading>
                    <flux:text class="mt-1 text-sm">{{ __('Printed on the quote, invoice, and proforma. Saving sets the quote and invoice amounts to this total.') }}</flux:text>
                </div>
                <flux:button type="button" size="sm" variant="primary" wire:click="addLineItem" class="shrink-0 self-start">
                    <span class="inline-flex items-center gap-1.5">
                        <x-material-icon name="add" class="text-[1.125rem]" />
                        {{ __('Add line item') }}
                    </span>
                </flux:button>
            </div>

            @if ($lineItems === [])
                <div class="rounded-lg border border-dashed border-zinc-300 px-4 py-8 text-center dark:border-zinc-600">
                    <flux:text class="text-sm">{{ __('No line items yet. Add labour, materials, or any other charge.') }}</flux:text>
                </div>
            @else
                <div class="space-y-2">
                    @foreach ($lineItems as $index => $item)
                        @php
                            $expanded = $this->lineItemIsExpanded($index);
                            $summary = filled($item['description'] ?? null)
                                ? $item['description']
                                : __('Item :number', ['number' => $index + 1]);
                        @endphp
                        <div class="rounded-lg border border-zinc-200 bg-white dark:border-zinc-600 dark:bg-zinc-900" wire:key="line-item-{{ $index }}">
                            <div class="flex items-center gap-2 px-2 py-2 sm:px-3">
                                <button
                                    type="button"
                                    wire:click="toggleLineItem({{ $index }})"
                                    class="flex min-w-0 flex-1 items-center gap-2 rounded-md px-1 py-1 text-left hover:bg-zinc-50 dark:hover:bg-zinc-800"
                                    aria-expanded="{{ $expanded ? 'true' : 'false' }}"
                                >
                                    <x-material-icon :name="$expanded ? 'expand_more' : 'chevron_right'" class="shrink-0 text-[1.25rem] text-zinc-500" />
                                    <span class="min-w-0 truncate text-sm font-medium text-zinc-900 dark:text-white">{{ $summary }}</span>
                                    @unless ($expanded)
                                        <span class="hidden shrink-0 text-sm text-zinc-500 sm:inline">
                                            {{ ($item['quantity'] ?? '') !== '' ? $item['quantity'] : '0' }}
                                            ×
                                            {{ $project->formatMoney((float) ($item['unit_price'] !== '' ? $item['unit_price'] : 0)) }}
                                        </span>
                                    @endunless
                                </button>
                                <span class="shrink-0 text-sm font-semibold tabular-nums text-zinc-900 dark:text-white">{{ $project->formatMoney($this->lineItemAmount($index)) }}</span>
                                <flux:button type="button" size="sm" variant="ghost" wire:click="removeLineItem({{ $index }})">
                                    <span class="inline-flex items-center gap-1 text-red-700 dark:text-red-300">
                                        <x-material-icon name="delete" class="text-[1.125rem]" />
                                        <span class="sr-only sm:not-sr-only">{{ __('Remove') }}</span>
                                    </span>
                                </flux:button>
                            </div>

                            @if ($expanded)
                                <div class="flex flex-col gap-3 border-t border-zinc-200 px-3 py-3 sm:px-4 lg:flex-row lg:items-end dark:border-zinc-700">
                                    <div class="min-w-0 lg:flex-1">
                                        <flux:input
                                            wire:model.live="lineItems.{{ $index }}.description"
                                            :label="__('Description')"
                                            :placeholder="__('What is this charge for?')"
                                        />
                                    </div>
                                    <div class="grid grid-cols-2 gap-3 lg:flex lg:shrink-0">
                                        <div class="lg:w-24">
                                            <flux:input
                                                wire:model.live="lineItems.{{ $index }}.quantity"
                                                type="number"
                                                step="0.01"
                                                min="0"
                                                :label="__('Quantity')"
                                            />
                                        </div>
                                        <div class="lg:w-36">
                                            <flux:input
                                                wire:model.live="lineItems.{{ $index }}.unit_price"
                                                type="number"
                                                step="0.01"
                                                min="0"
                                                :label="__('Unit price (£)')"
                                            />
                                        </div>
                                    </div>
                                    <div class="hidden lg:block lg:w-28 lg:shrink-0">
                                        <p class="text-sm font-medium text-zinc-800 dark:text-white">{{ __('Amount') }}</p>
                                        <p class="mt-2 flex h-10 items-center justify-end rounded-lg bg-zinc-100 px-3 text-sm font-semibold tabular-nums text-zinc-900 dark:bg-zinc-800 dark:text-white">
                                            {{ $project->formatMoney($this->lineItemAmount($index)) }}
                                        </p>
                                    </div>
                                </div>
                            @endif
                        </div>
                    @endforeach
                </div>

                <div class="flex flex-col gap-1 border-t border-zinc-200 pt-3 sm:flex-row sm:items-baseline sm:justify-between dark:border-zinc-600">
                    <p class="text-sm text-zinc-500">{{ __('Line items total') }}</p>
                    <p class="text-lg font-semibold tabular-nums text-zinc-900 dark:text-white">{{ $project->formatMoney($this->lineItemsSubtotal()) }}</p>
                </div>
            @endif
        </section>

        <div class="grid gap-4 sm:grid-cols-2">
            @unless ($this->hasEnteredLineItems())
                <flux:input wire:model="quote_amount" type="number" step="0.01" min="0" :label="__('Quote amount (£)')" />
                <flux:input wire:model="invoice_amount" type="number" step="0.01" min="0" :label="__('Invoice amount (£)')" />
            @endunless
            <flux:input wire:model.live="deposit_amount" type="number" step="0.01" min="0" :label="__('Deposit received (£)')" />
            <flux:input wire:model.live="payment_amount" type="number" step="0.01" min="0" :label="__('Payment received (£)')" />
        </div>

        @php
            $previewBalance = $this->hasEnteredLineItems()
                ? max(0, round($this->lineItemsSubtotal() - (float) ($deposit_amount !== '' ? $deposit_amount : 0) - (float) ($payment_amount !== '' ? $payment_amount : 0), 2))
                : $project->balanceDue();
        @endphp

        <div class="rounded-lg border border-huddle-primary/20 bg-huddle-primary/5 px-4 py-3 text-sm">
            <span class="text-zinc-500">{{ __('Balance due') }}:</span>
            <span class="ms-2 font-semibold text-zinc-900 dark:text-white">{{ $project->formatMoney($previewBalance) }}</span>
        </div>

        <flux:textarea wire:model="quote_notes" :label="__('Quote notes')" rows="3" :placeholder="__('Terms for the quote...')" />
        <flux:textarea wire:model="invoice_notes" :label="__('Invoice notes')" rows="3" :placeholder="__('Payment terms or invoice details...')" />

        <flux:button type="submit" variant="primary">
            <span class="inline-flex items-center gap-2">
                <x-material-icon name="save" class="text-[1.25rem]" />
                {{ __('Save financials') }}
            </span>
        </flux:button>
    </form>

    @if ($project->financial_status || $project->quoted_at)
        <dl class="mt-5 grid gap-2 border-t border-zinc-200 pt-4 text-xs text-zinc-500 dark:border-zinc-700 sm:grid-cols-2">
            @if ($project->quoted_at)
                <div>{{ __('Quoted') }}: {{ $project->quoted_at->format('j M Y') }}</div>
            @endif
            @if ($project->invoiced_at)
                <div>{{ __('Invoiced') }}: {{ $project->invoiced_at->format('j M Y') }}</div>
            @endif
            @if ($project->deposit_paid_at)
                <div>{{ __('Deposit paid') }}: {{ $project->deposit_paid_at->format('j M Y') }}</div>
            @endif
            @if ($project->paid_at)
                <div>{{ __('Paid in full') }}: {{ $project->paid_at->format('j M Y') }}</div>
            @endif
        </dl>
    @endif

    <div class="mt-6 space-y-4 border-t border-zinc-200 pt-6 dark:border-zinc-700">
        <flux:heading size="sm">{{ __('Documents') }}</flux:heading>
        <flux:text class="text-sm">{{ __('Open branded quote, invoice, or proforma invoice pages to print, download a PDF, or email as an attachment.') }}</flux:text>

        @if ($project->customer)
            <div class="rounded-lg border border-zinc-200 bg-zinc-50/80 px-4 py-3 text-sm dark:border-zinc-600 dark:bg-zinc-800/40">
                <p class="font-medium text-zinc-900 dark:text-white">{{ __('Bill to') }}: {{ $project->customer->name }}</p>
                <p class="mt-0.5 text-xs text-zinc-500">{{ $project->customer->typeLabel() }}</p>
                @if ($project->customer->email || $project->customer->telephone || $project->customer->address)
                    <div class="mt-1 space-y-0.5 text-zinc-600 dark:text-zinc-300">
                        @if ($project->customer->email)
                            <p>{{ $project->customer->email }}</p>
                        @endif
                        @if ($project->customer->telephone)
                            <p>{{ $project->customer->telephone }}</p>
                        @endif
                        @if ($project->customer->address)
                            <p class="whitespace-pre-line">{{ $project->customer->address }}</p>
                        @endif
                    </div>
                @endif
            </div>
        @else
            <flux:text class="text-sm text-zinc-500">{{ __('No customer on this project — quotes and invoices will omit a Bill to section.') }}</flux:text>
        @endif

        <flux:input wire:model="documentEmail" type="email" :label="__('Send PDF to')" class="max-w-md" />

        <div class="grid gap-4 lg:grid-cols-2">
            {{-- Quote --}}
            <div class="rounded-lg border border-zinc-200 p-4 dark:border-zinc-600">
                <p class="mb-3 text-sm font-medium text-zinc-900 dark:text-white">{{ __('Quote') }}</p>
                <div class="flex flex-wrap gap-2">
                    <flux:button
                        variant="ghost"
                        size="sm"
                        :href="route('projects.quote', $project)"
                        target="_blank"
                        :disabled="! $project->quote_amount"
                    >
                        <span class="inline-flex items-center gap-1.5">
                            <x-material-icon name="open_in_new" class="text-[1.125rem]" />
                            {{ __('View & print') }}
                        </span>
                    </flux:button>
                    <flux:button
                        variant="ghost"
                        size="sm"
                        :href="route('projects.quote.pdf', $project)"
                        :disabled="! $project->quote_amount"
                    >
                        <span class="inline-flex items-center gap-1.5">
                            <x-material-icon name="download" class="text-[1.125rem]" />
                            {{ __('PDF') }}
                        </span>
                    </flux:button>
                    <flux:button
                        variant="primary"
                        size="sm"
                        wire:click="emailQuote"
                        wire:loading.attr="disabled"
                        wire:target="emailQuote"
                        :disabled="! $project->quote_amount"
                    >
                        <span class="inline-flex items-center gap-1.5">
                            <x-material-icon name="mail" class="text-[1.125rem]" />
                            {{ __('Email PDF') }}
                        </span>
                    </flux:button>
                </div>
            </div>

            {{-- Invoice --}}
            <div class="rounded-lg border border-zinc-200 p-4 dark:border-zinc-600">
                <p class="mb-3 text-sm font-medium text-zinc-900 dark:text-white">{{ __('Invoice') }}</p>
                <div class="flex flex-wrap gap-2">
                    <flux:button
                        variant="ghost"
                        size="sm"
                        :href="route('projects.invoice', $project)"
                        target="_blank"
                        :disabled="! $project->invoice_amount"
                    >
                        <span class="inline-flex items-center gap-1.5">
                            <x-material-icon name="open_in_new" class="text-[1.125rem]" />
                            {{ __('View & print') }}
                        </span>
                    </flux:button>
                    <flux:button
                        variant="ghost"
                        size="sm"
                        :href="route('projects.invoice.pdf', $project)"
                        :disabled="! $project->invoice_amount"
                    >
                        <span class="inline-flex items-center gap-1.5">
                            <x-material-icon name="download" class="text-[1.125rem]" />
                            {{ __('PDF') }}
                        </span>
                    </flux:button>
                    <flux:button
                        variant="primary"
                        size="sm"
                        wire:click="emailInvoice"
                        wire:loading.attr="disabled"
                        wire:target="emailInvoice"
                        :disabled="! $project->invoice_amount"
                    >
                        <span class="inline-flex items-center gap-1.5">
                            <x-material-icon name="mail" class="text-[1.125rem]" />
                            {{ __('Email PDF') }}
                        </span>
                    </flux:button>
                </div>

                <div class="mt-4 border-t border-zinc-200 pt-4 dark:border-zinc-600">
                    <p class="mb-3 text-sm font-medium text-zinc-900 dark:text-white">{{ __('Proforma invoice') }}</p>
                    <div class="flex flex-wrap gap-2">
                        <flux:button
                            variant="ghost"
                            size="sm"
                            :href="route('projects.proforma', $project)"
                            target="_blank"
                            :disabled="! $project->invoice_amount"
                        >
                            <span class="inline-flex items-center gap-1.5">
                                <x-material-icon name="open_in_new" class="text-[1.125rem]" />
                                {{ __('View & print') }}
                            </span>
                        </flux:button>
                        <flux:button
                            variant="ghost"
                            size="sm"
                            :href="route('projects.proforma.pdf', $project)"
                            :disabled="! $project->invoice_amount"
                        >
                            <span class="inline-flex items-center gap-1.5">
                                <x-material-icon name="download" class="text-[1.125rem]" />
                                {{ __('PDF') }}
                            </span>
                        </flux:button>
                        <flux:button
                            variant="primary"
                            size="sm"
                            wire:click="emailProforma"
                            wire:loading.attr="disabled"
                            wire:target="emailProforma"
                            :disabled="! $project->invoice_amount"
                        >
                            <span class="inline-flex items-center gap-1.5">
                                <x-material-icon name="mail" class="text-[1.125rem]" />
                                {{ __('Email PDF') }}
                            </span>
                        </flux:button>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

@php
    $forPdf = $forPdf ?? false;
    $bank = $bank ?? null;
    $proforma = $proforma ?? false;
    $documentTitle = $proforma ? __('Proforma invoice') : __('Invoice');
@endphp

<x-layouts.document
    :title="$documentTitle . ' — ' . $project->name"
    :project="$project"
    :for-pdf="$forPdf"
    :pdf-url="$proforma ? route('projects.proforma.pdf', $project) : route('projects.invoice.pdf', $project)"
    :email-action="$proforma ? route('projects.proforma.email', $project) : route('projects.invoice.email', $project)"
    :back-url="route('projects.show', $project)"
    :back-label="__('Back to project')"
    :recipient-email="$project->customer?->email ?: $project->leader->email"
>
    <h1>{{ $documentTitle }}</h1>
    <p class="meta">
        @if ($proforma)
            {{ __('Date') }}: {{ now()->format('j F Y') }}
        @elseif ($project->invoiced_at)
            {{ __('Invoiced') }}: {{ $project->invoiced_at->format('j F Y') }}
        @else
            {{ __('Date') }}: {{ now()->format('j F Y') }}
        @endif
    </p>

    @if ($bank?->hasContactDetails())
        <div class="issuer">
            @if ($bank->organisation_name)
                <p class="parties-name">{{ $bank->organisation_name }}</p>
            @endif
            @if ($bank->address)
                <p class="parties-detail">{!! nl2br(e($bank->address)) !!}</p>
            @endif
            @if ($bank->invoiceEmail() || $bank->contact_phone)
                <p class="parties-detail">
                    @if ($bank->invoiceEmail())
                        {{ __('Email') }}: {{ $bank->invoiceEmail() }}
                    @endif
                    @if ($bank->invoiceEmail() && $bank->contact_phone)
                        ·
                    @endif
                    @if ($bank->contact_phone)
                        {{ __('Phone') }}: {{ $bank->contact_phone }}
                    @endif
                </p>
            @endif
        </div>
    @endif

    @if ($proforma)
        <p class="proforma-note">{{ __('This proforma invoice is a request for payment and is not a tax invoice.') }}</p>
    @endif

    @include('projects.partials.document-parties', ['project' => $project])

    <table>
        <thead>
            <tr>
                <th>{{ __('Item') }}</th>
                <th class="qty">{{ __('Qty') }}</th>
                <th class="amount">{{ __('Amount') }}</th>
            </tr>
        </thead>
        <tbody>
            @include('projects.partials.document-line-items', [
                'project' => $project,
                'fallbackAmount' => $project->invoice_amount,
            ])
            @if ($project->lineItems->count() > 1 || $project->deposit_amount || $project->payment_amount)
                <tr>
                    <td colspan="2">{{ __('Subtotal') }}</td>
                    <td class="amount">{{ $project->formatMoney($project->invoicedTotal()) }}</td>
                </tr>
            @endif
            @if ($project->deposit_amount)
                <tr>
                    <td colspan="2">{{ __('Deposit received') }}</td>
                    <td class="amount">− {{ $project->formatMoney($project->deposit_amount) }}</td>
                </tr>
            @endif
            @if ($project->payment_amount)
                <tr>
                    <td colspan="2">{{ __('Payment received') }}</td>
                    <td class="amount">− {{ $project->formatMoney($project->payment_amount) }}</td>
                </tr>
            @endif
            <tr class="total-row">
                <td colspan="2">{{ __('Balance due') }}</td>
                <td class="amount">{{ $project->formatMoney($project->balanceDue()) }}</td>
            </tr>
        </tbody>
    </table>

    @if ($project->invoice_notes)
        <div class="notes">
            <strong>{{ __('Notes') }}</strong><br>
            {{ $project->invoice_notes }}
        </div>
    @endif

    @if ($bank?->hasBankDetails() || $bank?->payment_instructions)
        <div class="bank">
            <span class="bank-label">{{ __('Payment details') }}</span>
            @if ($bank->hasBankDetails())
                <p>
                    @php
                        $bankParts = array_filter([
                            $bank->account_name ? __('Account name').': '.$bank->account_name : null,
                            $bank->bank_name ? __('Bank').': '.$bank->bank_name : null,
                            $bank->sort_code ? __('Sort code').': '.$bank->sort_code : null,
                            $bank->account_number ? __('Account').': '.$bank->account_number : null,
                            $bank->iban ? __('IBAN').': '.$bank->iban : null,
                        ]);
                    @endphp
                    {{ implode(' · ', $bankParts) }}
                </p>
            @endif
            @if ($bank->payment_instructions)
                <p class="bank-instructions">{{ $bank->payment_instructions }}</p>
            @endif
        </div>
    @endif
</x-layouts.document>

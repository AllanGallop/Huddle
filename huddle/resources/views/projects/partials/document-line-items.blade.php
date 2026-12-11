@php
    $items = $project->lineItems;
    $fallbackAmount = $fallbackAmount ?? null;
@endphp

@forelse ($items as $item)
    <tr>
        <td>{{ $item->description }}</td>
        <td class="qty">{{ $item->formattedQuantity() }}</td>
        <td class="amount">{{ $project->formatMoney($item->lineTotal()) }}</td>
    </tr>
@empty
    <tr>
        <td>{{ $project->name }}</td>
        <td class="qty">1</td>
        <td class="amount">{{ $project->formatMoney($fallbackAmount) }}</td>
    </tr>
@endforelse

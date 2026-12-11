{{--
    Formats a quantity without unnecessary decimals: 12.500 -> 12.5, 10.000 -> 10, 1250 -> 1,250
    Usage: <x-qty :value="$stock->quantity_on_hand" /> or <x-qty :value="$qty" unit="kg" />
    Add :whole="true" to round to the nearest whole number (for counted units like servings or bilao): 3.563 -> 4
--}}
@props(['value', 'unit' => null, 'whole' => false])

@php
    $formatted = $whole
        ? number_format(round((float) $value))
        : rtrim(rtrim(number_format((float) $value, 3), '0'), '.');
@endphp

<span {{ $attributes }}>{{ $formatted }}@if ($unit) <span class="text-muted fw-normal">{{ $unit }}</span>@endif</span>

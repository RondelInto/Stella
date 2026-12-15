{{--
    A table header that sorts by one column. Clicking it toggles asc/desc and goes back to page 1.
    The server decides what is allowed (whitelist), so this only builds the link.
    Props: column (sort key), label, sort/dir (current), first (direction on the first click), align ('end' for numbers).
--}}
@props(['column', 'label', 'sort' => null, 'dir' => 'asc', 'first' => 'asc', 'align' => null, 'fragment' => null])
@php
    $active = $sort === $column;
    $next = $active ? ($dir === 'asc' ? 'desc' : 'asc') : $first;
    $url = request()->fullUrlWithQuery(['sort' => $column, 'dir' => $next, 'page' => null]).($fragment ? '#'.$fragment : '');
    $icon = ! $active ? 'bi-arrow-down-up opacity-50' : ($dir === 'asc' ? 'bi-sort-up' : 'bi-sort-down');
    $ariaSort = ! $active ? 'none' : ($dir === 'asc' ? 'ascending' : 'descending');
@endphp
<th {{ $attributes->merge(['class' => $align ? "text-{$align}" : '']) }} aria-sort="{{ $ariaSort }}">
    <a href="{{ $url }}" class="sort-link text-reset text-decoration-none text-nowrap" title="{{ __('Sort by :label', ['label' => $label]) }}">
        {{ $label }}<i class="bi {{ $icon }} ms-1 small" aria-hidden="true"></i>
    </a>
</th>

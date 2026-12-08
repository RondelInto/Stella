<span {{ $attributes->merge(['class' => 'd-inline-flex align-items-center gap-2 fw-semibold']) }}>
    @if (file_exists(public_path('images/logo.png')))
        <img src="{{ asset('images/logo.png') }}" alt="" width="32" height="32" class="rounded-circle">
    @else
        <i class="bi bi-shop" aria-hidden="true"></i>
    @endif
    <span>{{ config('app.name') }}</span>
</span>

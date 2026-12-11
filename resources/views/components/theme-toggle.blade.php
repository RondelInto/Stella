{{--
    Light / dark / auto theme switcher. Behaviour lives in resources/js/app.js (data-theme-value buttons).
    Usage: <x-theme-toggle />  or  <x-theme-toggle class="btn-sm" />
--}}
<div class="dropdown theme-toggle">
    <button {{ $attributes->class(['btn btn-link text-body px-2 d-flex align-items-center']) }} type="button"
            data-bs-toggle="dropdown" aria-expanded="false" aria-label="{{ __('Change theme') }}" title="{{ __('Change theme') }}">
        <i class="bi bi-sun-fill theme-icon-light" aria-hidden="true"></i>
        <i class="bi bi-moon-stars-fill theme-icon-dark" aria-hidden="true"></i>
    </button>
    <ul class="dropdown-menu dropdown-menu-end shadow-sm">
        <li>
            <button type="button" class="dropdown-item d-flex align-items-center gap-2" data-theme-value="light">
                <i class="bi bi-sun" aria-hidden="true"></i>{{ __('Light') }}
            </button>
        </li>
        <li>
            <button type="button" class="dropdown-item d-flex align-items-center gap-2" data-theme-value="dark">
                <i class="bi bi-moon-stars" aria-hidden="true"></i>{{ __('Dark') }}
            </button>
        </li>
        <li>
            <button type="button" class="dropdown-item d-flex align-items-center gap-2" data-theme-value="auto">
                <i class="bi bi-circle-half" aria-hidden="true"></i>{{ __('Same as device') }}
            </button>
        </li>
    </ul>
</div>

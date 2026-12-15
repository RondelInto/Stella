{{--
    Global application header, used by layouts/app on every signed-in page (one component, no per-page headers).
    Left to right: breadcrumb, search, alerts, theme switcher, user menu.

    Usage: <x-app-header :title="$header ?? null" />
    $crumbs and $alerts come from the view composer in AppServiceProvider
    (App\Support\Breadcrumbs and App\Services\HeaderAlerts).
--}}
@props(['title' => null])

<header class="navbar app-topbar sticky-top px-3 flex-nowrap gap-2 gap-md-3">
    {{-- Left: menu button (small screens) + breadcrumb --}}
    <div class="d-flex align-items-center gap-2 min-w-0 flex-shrink-1">
        <button class="btn header-icon-btn d-lg-none" type="button"
                data-bs-toggle="offcanvas" data-bs-target="#appSidebar"
                aria-controls="appSidebar" aria-label="{{ __('Open menu') }}">
            <i class="bi bi-list fs-5"></i>
        </button>

        <nav aria-label="{{ __('Breadcrumb') }}" class="app-breadcrumb min-w-0">
            <ol class="breadcrumb flex-nowrap mb-0">
                <li class="breadcrumb-item d-none d-md-flex">
                    <a href="{{ route('dashboard') }}">{{ config('app.name') }}</a>
                </li>
                @foreach ($crumbs as $crumb)
                    <li class="breadcrumb-item d-none d-xl-flex">
                        @if ($crumb['url'])
                            <a href="{{ $crumb['url'] }}">{{ $crumb['label'] }}</a>
                        @else
                            <span>{{ $crumb['label'] }}</span>
                        @endif
                    </li>
                @endforeach
                @if ($title)
                    <li class="breadcrumb-item active min-w-0" aria-current="page">
                        <h1 class="app-page-title text-truncate mb-0">{{ $title }}</h1>
                    </li>
                @endif
            </ol>
        </nav>
    </div>

    {{-- Centre: search (wide screens). Smaller screens use the search button on the right. --}}
    <form method="GET" action="{{ route('search') }}" role="search" class="header-search d-none d-md-flex">
        <i class="bi bi-search header-search-icon" aria-hidden="true"></i>
        <input type="search" name="q" id="header-search" class="form-control" maxlength="100"
               value="{{ request()->routeIs('search') ? request('q') : '' }}"
               placeholder="{{ __('Search items, products, transfers, SOPs...') }}"
               aria-label="{{ __('Search') }}" aria-keyshortcuts="Control+K" autocomplete="off">
        <kbd class="header-search-kbd d-none d-lg-inline">Ctrl K</kbd>
    </form>

    {{-- Right: system controls --}}
    <div class="d-flex align-items-center gap-1 gap-sm-2 flex-shrink-0 ms-auto">
        <a href="{{ route('search') }}" class="btn header-icon-btn d-md-none" aria-label="{{ __('Search') }}" title="{{ __('Search') }}" data-search-link>
            <i class="bi bi-search"></i>
        </a>

        {{-- Alerts: open to-dos from existing records; each disappears once the work is done. --}}
        <div class="dropdown">
            <button type="button" class="btn header-alerts d-flex align-items-center gap-2" data-bs-toggle="dropdown"
                    aria-expanded="false" aria-label="{{ trans_choice(':count alert|:count alerts', $alerts->count()) }}">
                <i class="bi bi-bell{{ $alerts->isNotEmpty() ? '-fill' : '' }}" aria-hidden="true"></i>
                <span class="d-none d-sm-inline">{{ trans_choice(':count Alert|:count Alerts', $alerts->count()) }}</span>
                <span class="d-sm-none">{{ $alerts->count() }}</span>
            </button>
            <div class="dropdown-menu dropdown-menu-end shadow-sm header-alerts-menu p-0">
                <div class="px-3 py-2 border-bottom fw-semibold">{{ __('Alerts') }}</div>
                @forelse ($alerts as $alert)
                    <a href="{{ $alert['url'] }}" class="dropdown-item d-flex align-items-start gap-2 py-2 text-wrap">
                        <i class="bi bi-{{ $alert['icon'] }} header-alert-icon mt-1" aria-hidden="true"></i>
                        <span>{{ $alert['text'] }}</span>
                    </a>
                @empty
                    <div class="px-3 py-3 text-muted small">
                        <i class="bi bi-check2-circle me-1 text-brand" aria-hidden="true"></i>{{ __('Nothing needs attention right now.') }}
                    </div>
                @endforelse
                <div class="px-3 py-2 border-top small text-muted">{{ __('Alerts clear on their own once the work is done.') }}</div>
            </div>
        </div>

        {{-- Procedures: opens the SOP side panel; the page stays usable while it is open. --}}
        @can('view-sops')
            <button type="button" class="btn header-icon-btn" data-bs-toggle="offcanvas" data-bs-target="#sopPanel"
                    aria-controls="sopPanel" aria-label="{{ __('Procedures') }}" title="{{ __('Procedures (SOPs)') }}">
                <i class="bi bi-journal-text"></i>
            </button>
        @endcan

        <x-theme-toggle class="header-icon-btn" />

        <div class="dropdown">
            <button class="btn header-user dropdown-toggle d-flex align-items-center gap-2"
                    type="button" data-bs-toggle="dropdown" aria-expanded="false">
                <i class="bi bi-person-circle fs-5" aria-hidden="true"></i>
                <span class="d-none d-sm-inline text-truncate" style="max-width: 12rem">{{ Auth::user()->name }}</span>
            </button>
            <ul class="dropdown-menu dropdown-menu-end shadow-sm">
                <li class="px-3 py-2 small text-muted">
                    {{ Auth::user()->activeRoles->pluck('name')->join(', ') ?: __('No role assigned') }}
                    · {{ Auth::user()->location?->name ?? __('All locations') }}
                </li>
                <li><hr class="dropdown-divider"></li>
                <li>
                    <a class="dropdown-item" href="{{ route('profile.edit') }}">
                        <i class="bi bi-person me-2"></i>{{ __('Profile') }}
                    </a>
                </li>
                <li><hr class="dropdown-divider"></li>
                <li>
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button type="submit" class="dropdown-item text-danger">
                            <i class="bi bi-box-arrow-right me-2"></i>{{ __('Log Out') }}
                        </button>
                    </form>
                </li>
            </ul>
        </div>
    </div>
</header>

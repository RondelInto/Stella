<x-app-layout>
    <x-slot name="title">{{ __('Problems & Solutions') }}</x-slot>
    <x-slot name="header">{{ __('Problems & Solutions') }}</x-slot>

    <p class="text-muted">
        {{ __('Each problem identified in Chapter 1 (Statement of the Problem), the System Objective that answers it, and the features that address it. Numbers are live counts from this system.') }}
    </p>

    @foreach ($problems as $i => $problem)
        <div class="card border-0 shadow-sm mb-4">
            <div class="card-header bg-white">
                <div class="small text-uppercase text-muted">{{ __('Problem :n', ['n' => $i + 1]) }}</div>
                <h2 class="h5 mb-1">{{ $problem['title'] }}</h2>
                <p class="small text-muted mb-0">{{ $problem['summary'] }}</p>
            </div>
            <div class="card-body">
                <div class="alert alert-light border small mb-3">
                    <i class="bi bi-bullseye me-1"></i>
                    <strong>{{ __('Objective :n:', ['n' => $i + 1]) }}</strong> {{ $problem['objective'] }}
                </div>
                <div class="row g-3">
                    @foreach ($problem['features'] as $feature)
                        <div class="col-12 col-md-6 col-xl-4">
                            <a href="{{ route($feature['route']) }}" class="card h-100 text-decoration-none text-body border">
                                <div class="card-body">
                                    <h3 class="h6 mb-1"><i class="bi bi-{{ $feature['icon'] }} me-1 text-primary"></i>{{ $feature['name'] }}</h3>
                                    <p class="small mb-2">{{ $feature['does'] }}</p>
                                    @if ($feature['evidence'])
                                        <span class="badge text-bg-light border fw-normal">{{ $feature['evidence'] }}</span>
                                    @endif
                                </div>
                            </a>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
    @endforeach

    <div class="card border-0 shadow-sm mb-4">
        <div class="card-header bg-white">
            <div class="small text-uppercase text-muted">{{ __('Across all three problems') }}</div>
            <h2 class="h5 mb-0">{{ __('Centralized Reporting') }}</h2>
        </div>
        <div class="card-body">
            <div class="alert alert-light border small mb-3">
                <i class="bi bi-bullseye me-1"></i>
                <strong>{{ __('Objective 4:') }}</strong> {{ $reporting['objective'] }}
            </div>
            <div class="row g-3">
                @foreach ($reporting['features'] as $feature)
                    <div class="col-12 col-md-6">
                        <a href="{{ route($feature['route']) }}" class="card h-100 text-decoration-none text-body border">
                            <div class="card-body">
                                <h3 class="h6 mb-1"><i class="bi bi-{{ $feature['icon'] }} me-1 text-primary"></i>{{ $feature['name'] }}</h3>
                                <p class="small mb-0">{{ $feature['does'] }}</p>
                            </div>
                        </a>
                    </div>
                @endforeach
            </div>
        </div>
    </div>

    <p class="small text-muted">
        <i class="bi bi-info-circle me-1"></i>
        {{ __('Out of scope (Chapter 1): customer orders and reservations, payments, and changing the existing POS. Sales come only from files exported by the POS.') }}
    </p>
</x-app-layout>

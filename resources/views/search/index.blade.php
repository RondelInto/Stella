<x-app-layout>
    <x-slot name="title">{{ __('Search') }}</x-slot>
    <x-slot name="header">{{ __('Search') }}</x-slot>

    {{-- Same search as the header; shown here so it also works on small screens. --}}
    <form method="GET" action="{{ route('search') }}" class="mb-4" role="search">
        <div class="input-group" style="max-width: 560px">
            <span class="input-group-text"><i class="bi bi-search" aria-hidden="true"></i></span>
            <input type="search" name="q" value="{{ $query }}" class="form-control" maxlength="100"
                   placeholder="{{ __('Search items, products, transfers, SOPs...') }}" aria-label="{{ __('Search') }}" autofocus>
            <button type="submit" class="btn btn-primary">{{ __('Search') }}</button>
        </div>
        <div class="form-text">{{ __('Only records you are allowed to open are searched.') }}</div>
    </form>

    @if (mb_strlen($query) < 2)
        <p class="text-muted">{{ __('Type at least 2 characters.') }}</p>
    @elseif ($total === 0)
        <div class="card border-0 shadow-sm">
            <div class="card-body text-muted">{{ __('No results for ":q".', ['q' => $query]) }}</div>
        </div>
    @else
        <p class="text-muted small">{{ trans_choice(':count result for ":q"|:count results for ":q"', $total, ['q' => $query]) }}</p>
        <div class="row g-3">
            @foreach ($groups as $group)
                @continue(count($group['results']) === 0)
                <div class="col-lg-6">
                    <div class="card border-0 shadow-sm h-100">
                        <div class="card-header d-flex align-items-center gap-2 fw-semibold">
                            <i class="bi bi-{{ $group['icon'] }} text-brand" aria-hidden="true"></i>{{ $group['title'] }}
                        </div>
                        <div class="list-group list-group-flush">
                            @foreach ($group['results'] as $result)
                                <a href="{{ $result['url'] }}" class="list-group-item list-group-item-action">
                                    <div class="fw-semibold">{{ $result['label'] }}</div>
                                    @if ($result['meta'])
                                        <div class="small text-muted">{{ $result['meta'] }}</div>
                                    @endif
                                </a>
                            @endforeach
                        </div>
                        @if (count($group['results']) === \App\Http\Controllers\SearchController::LIMIT)
                            <div class="card-footer small text-muted">{{ __('Showing the first :n. Type more to narrow it down.', ['n' => \App\Http\Controllers\SearchController::LIMIT]) }}</div>
                        @endif
                    </div>
                </div>
            @endforeach
        </div>
    @endif
</x-app-layout>

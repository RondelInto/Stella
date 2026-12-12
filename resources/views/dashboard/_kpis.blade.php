{{--
    Key performance indicators (decisions OQ8 = B, OQ9 = A).
    Variables: $kpi from DashboardController. Every number comes from recorded data.
--}}
@php
    $inv = $kpi['inventory'];
    $sales = $kpi['sales'];
    $periodLabel = $kpi['from']->format('M d').' – '.$kpi['to']->format('M d, Y');
@endphp

<div class="d-flex flex-wrap justify-content-between align-items-end gap-2 mb-2">
    <div>
        <h3 class="h6 text-uppercase text-muted small mb-0 section-title">{{ __('Key Performance Indicators') }}</h3>
        <div class="small text-muted">
            {{ $kpi['selected']?->name ?? (Auth::user()->isManagement() ? __('All locations') : Auth::user()->location?->name) }}
            · {{ $periodLabel }}
        </div>
    </div>
    <form method="GET" action="{{ route('dashboard') }}" class="d-flex flex-wrap gap-2" aria-label="{{ __('KPI filters') }}">
        @if ($kpi['locations']->isNotEmpty())
            <select name="kpi_location" class="form-select form-select-sm w-auto" aria-label="{{ __('Location') }}">
                <option value="">{{ __('All locations') }}</option>
                @foreach ($kpi['locations'] as $location)
                    <option value="{{ $location->id }}" @selected($kpi['selected']?->id === $location->id)>{{ $location->name }}</option>
                @endforeach
            </select>
        @endif
        <select name="period" class="form-select form-select-sm w-auto" aria-label="{{ __('Period') }}">
            @foreach (\App\Http\Controllers\DashboardController::KPI_PERIODS as $days)
                <option value="{{ $days }}" @selected($kpi['days'] === $days)>{{ __('Last :days days', ['days' => $days]) }}</option>
            @endforeach
        </select>
        <button type="submit" class="btn btn-sm btn-outline-primary"><i class="bi bi-funnel"></i> {{ __('Show') }}</button>
    </form>
</div>

{{-- Sales KPIs: Management only --}}
@if ($sales !== null)
    <div class="row g-3 mb-3">
        <div class="col-6 col-lg-3">
            <div class="card kpi-card kpi-card--green border-0 shadow-sm h-100">
                <div class="card-body">
                    <div class="text-muted small"><i class="bi bi-cash-stack kpi-icon" aria-hidden="true"></i>{{ __('Net Sales') }}</div>
                    <div class="fs-4 fw-semibold">₱{{ number_format($sales['net'], 2) }}</div>
                    @if ($sales['net_change_percent'] !== null)
                        <div class="small {{ $sales['net_change_percent'] >= 0 ? 'text-success' : 'text-danger' }}">
                            <i class="bi bi-arrow-{{ $sales['net_change_percent'] >= 0 ? 'up' : 'down' }}-short"></i>{{ abs($sales['net_change_percent']) }}%
                            <span class="text-muted">{{ __('vs previous :days days', ['days' => $kpi['days']]) }}</span>
                        </div>
                    @endif
                </div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="card kpi-card kpi-card--blue border-0 shadow-sm h-100">
                <div class="card-body">
                    <div class="text-muted small"><i class="bi bi-receipt kpi-icon" aria-hidden="true"></i>{{ __('Receipts') }}</div>
                    <div class="fs-4 fw-semibold">{{ number_format($sales['receipts']) }}</div>
                    <div class="small text-muted">{{ __('previous period: :n', ['n' => number_format($sales['previous_receipts'])]) }}</div>
                </div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="card kpi-card kpi-card--purple border-0 shadow-sm h-100">
                <div class="card-body">
                    <div class="text-muted small"><i class="bi bi-tag kpi-icon" aria-hidden="true"></i>{{ __('Average Sale per Receipt') }}</div>
                    <div class="fs-4 fw-semibold">{{ $sales['average'] !== null ? '₱'.number_format($sales['average'], 2) : '—' }}</div>
                </div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="card kpi-card kpi-card--amber border-0 shadow-sm h-100">
                <div class="card-body">
                    <div class="text-muted small"><i class="bi bi-trophy kpi-icon" aria-hidden="true"></i>{{ __('Top Product (by net sales)') }}</div>
                    @if ($sales['top_product'])
                        <div class="fw-semibold text-truncate" title="{{ $sales['top_product']['name'] }}">{{ $sales['top_product']['name'] }}</div>
                        <div class="small text-muted">
                            ₱{{ number_format($sales['top_product']['net'], 2) }} · <x-qty :value="$sales['top_product']['qty']" /> {{ __('sold') }}
                        </div>
                    @else
                        <div class="fs-4 fw-semibold">—</div>
                    @endif
                </div>
            </div>
        </div>
    </div>

    @if ($sales['receipts'] === 0)
        <p class="small text-muted mt-n2">
            <i class="bi bi-info-circle me-1"></i>
            {{ __('No imported POS sales in this period.') }}
            @if ($sales['latest'] === null)
                <a href="{{ route('sales-imports.index') }}">{{ __('Import POS sales') }}</a>
            @endif
        </p>
    @endif

    @if ($kpi['sales_chart'])
        <div class="card border-0 shadow-sm mb-3 d-print-none">
            <div class="card-body">
                <h4 class="h6 mb-2 section-title">{{ __('Daily Net Sales per Branch') }}</h4>
                <div style="height: 260px">
                    <canvas data-chart="{{ json_encode($kpi['sales_chart']) }}" role="img"
                            aria-label="{{ __('Line chart of daily net sales per branch. The same totals are in the table below.') }}"></canvas>
                </div>
            </div>
        </div>
    @endif

    @if ($sales['per_branch']->count() > 1)
        <div class="card border-0 shadow-sm mb-3">
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>{{ __('Branch') }}</th>
                            <th class="text-end">{{ __('Net Sales') }}</th>
                            <th class="text-end">{{ __('Receipts') }}</th>
                            <th class="text-end">{{ __('Average per Receipt') }}</th>
                            <th class="text-end">{{ __('Share') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($sales['per_branch'] as $branch)
                            <tr>
                                <td>{{ $branch['name'] }}</td>
                                <td class="text-end">₱{{ number_format($branch['net'], 2) }}</td>
                                <td class="text-end">{{ number_format($branch['receipts']) }}</td>
                                <td class="text-end">{{ $branch['average'] !== null ? '₱'.number_format($branch['average'], 2) : '—' }}</td>
                                <td class="text-end">{{ $sales['net'] > 0 ? number_format($branch['net'] / $sales['net'] * 100, 1).'%' : '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif
@endif

{{-- Inventory and operations KPIs: Management and Branch Managers (quantities only, no pesos) --}}
<div class="row g-3 mb-4">
    <div class="col-6 col-lg-3">
        <div class="card kpi-card kpi-card--green border-0 shadow-sm h-100">
            <div class="card-body">
                <div class="text-muted small"><i class="bi bi-clipboard-check kpi-icon" aria-hidden="true"></i>{{ __('Count Accuracy') }}</div>
                @if ($inv['count_accuracy']['percent'] !== null)
                    <div class="fs-4 fw-semibold {{ $inv['count_accuracy']['percent'] < 90 ? 'text-danger' : '' }}">{{ $inv['count_accuracy']['percent'] }}%</div>
                    <div class="small text-muted">{{ __(':m of :n counted lines matched', ['m' => $inv['count_accuracy']['matched'], 'n' => $inv['count_accuracy']['lines']]) }}</div>
                @else
                    <div class="fs-4 fw-semibold">—</div>
                    <div class="small text-muted">{{ __('no stock counts to compare yet (opening counts are not included)') }}</div>
                @endif
            </div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <a href="{{ route('reports.discrepancies') }}" class="card kpi-card kpi-card--blue border-0 shadow-sm text-decoration-none h-100">
            <div class="card-body">
                <div class="text-muted small"><i class="bi bi-exclamation-triangle kpi-icon" aria-hidden="true"></i>{{ __('Stock Losses') }}</div>
                <div class="fs-4 fw-semibold {{ $inv['losses']['records'] ? 'text-danger' : 'text-body' }}">{{ $inv['losses']['records'] }}</div>
                <div class="small text-muted">
                    {{ __(':d damaged · :c count shortages · :i item(s)', ['d' => $inv['losses']['damaged'], 'c' => $inv['losses']['count_shortages'], 'i' => $inv['losses']['items']]) }}
                </div>
            </div>
        </a>
    </div>
    <div class="col-6 col-lg-3">
        <div class="card kpi-card kpi-card--purple border-0 shadow-sm h-100">
            <div class="card-body">
                <div class="text-muted small"><i class="bi bi-truck kpi-icon" aria-hidden="true"></i>{{ __('Transfer Shortage Rate') }}</div>
                @if ($inv['transfers']['shortage_percent'] !== null)
                    <div class="fs-4 fw-semibold {{ $inv['transfers']['short_lines'] ? 'text-danger' : '' }}">{{ $inv['transfers']['shortage_percent'] }}%</div>
                    <div class="small text-muted">{{ __(':s of :n item lines arrived short (:t transfers)', ['s' => $inv['transfers']['short_lines'], 'n' => $inv['transfers']['lines'], 't' => $inv['transfers']['received']]) }}</div>
                @else
                    <div class="fs-4 fw-semibold">—</div>
                    <div class="small text-muted">{{ __('no transfers received in this period') }}</div>
                @endif
            </div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="card kpi-card kpi-card--amber border-0 shadow-sm h-100">
            <div class="card-body">
                <div class="text-muted small"><i class="bi bi-clock-history kpi-icon" aria-hidden="true"></i>{{ __('Average Delivery Time') }}</div>
                @if ($inv['transfers']['avg_hours'] !== null)
                    <div class="fs-4 fw-semibold">{{ $inv['transfers']['avg_hours'] }} {{ __('hrs') }}</div>
                    <div class="small text-muted">{{ __('from release to receipt') }}</div>
                @else
                    <div class="fs-4 fw-semibold">—</div>
                    <div class="small text-muted">{{ __('no transfers received in this period') }}</div>
                @endif
            </div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <a href="{{ route('stock-levels.index', array_filter(['location' => $kpi['selected']?->id, 'low' => $kpi['selected'] ? 1 : null])) }}"
           class="card kpi-card kpi-card--green border-0 shadow-sm text-decoration-none h-100">
            <div class="card-body">
                <div class="text-muted small"><i class="bi bi-box-seam kpi-icon" aria-hidden="true"></i>{{ __('Low-Stock Items') }}</div>
                <div class="fs-4 fw-semibold {{ $inv['low_stock'] ? 'text-danger' : 'text-body' }}">{{ $inv['low_stock'] }}</div>
                <div class="small text-muted">{{ __('at or below reorder level, now') }}</div>
            </div>
        </a>
    </div>
    @if ($kpi['show_production'])
        <div class="col-6 col-lg-3">
            <a href="{{ route('production.index', ['from' => $kpi['from']->toDateString(), 'to' => $kpi['to']->toDateString()]) }}"
               class="card kpi-card kpi-card--blue border-0 shadow-sm text-decoration-none h-100">
                <div class="card-body">
                    <div class="text-muted small"><i class="bi bi-fire kpi-icon" aria-hidden="true"></i>{{ __('Production Output') }}</div>
                    <div class="fs-4 fw-semibold text-body">{{ $inv['production'] }}</div>
                    <div class="small text-muted">{{ __('batches recorded at the commissary') }}</div>
                </div>
            </a>
        </div>
    @endif
</div>

{{-- Stock in/out per location: chart plus the same numbers as a table --}}
@if ($kpi['movement_chart'])
    <div class="card border-0 shadow-sm mb-4">
        <div class="card-body">
            <h4 class="h6 mb-1 section-title">{{ __('Stock Movements per Location') }}</h4>
            <p class="small text-muted mb-2">{{ __('Number of movements recorded in the period. Movements are counted, not quantities, because items use different units.') }}</p>
            <div class="row g-3 align-items-center">
                <div class="col-lg-8 d-print-none">
                    <div style="height: 220px">
                        <canvas data-chart="{{ json_encode($kpi['movement_chart']) }}" role="img"
                                aria-label="{{ __('Bar chart of stock movements in and out per location. The same numbers are in the table.') }}"></canvas>
                    </div>
                </div>
                <div class="col-lg-4">
                    <table class="table table-sm small mb-0">
                        <thead>
                            <tr><th>{{ __('Location') }}</th><th class="text-end">{{ __('In') }}</th><th class="text-end">{{ __('Out') }}</th></tr>
                        </thead>
                        <tbody>
                            @foreach ($kpi['movements'] as $row)
                                <tr>
                                    <td>{{ $row['name'] }}</td>
                                    <td class="text-end">{{ number_format($row['in']) }}</td>
                                    <td class="text-end">{{ number_format($row['out']) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
@endif

@push('scripts')
    @vite('resources/js/charts.js')
@endpush

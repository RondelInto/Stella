<?php

namespace App\Http\Controllers;

use App\Models\AnalysisRun;
use App\Models\ImportedPosSale;
use App\Models\Location;
use App\Services\Analysis\AnalysisException;
use App\Services\Analysis\ProductAnalysisService;
use App\Services\Analysis\SalesForecastService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

/**
 * Module 8: Sales Analysis (profitability, frequency, clustering) and Sales Forecast (regression).
 * Viewing: 'view-sales-analysis'. Running: 'run-sales-analysis'. Both Management only (decision AN7).
 */
class SalesAnalysisController extends Controller
{
    public const MAX_PERIOD_DAYS = 366;

    /** Product rows per page on a run page. */
    public const RESULTS_PER_PAGE = 25;

    /** Sortable columns of the product results table (whitelist): column => default direction. */
    public const RESULT_SORTS = [
        'product' => 'asc', 'group' => 'asc', 'qty' => 'desc', 'receipts' => 'desc', 'sales' => 'desc',
        'unit_cost' => 'desc', 'total_cost' => 'desc', 'profit' => 'desc', 'margin' => 'desc',
    ];

    /** Sortable columns of the forecast table, plus one column per forecast day (d0, d1, …). */
    public const FORECAST_SORTS = ['location' => 'asc', 'product' => 'asc', 'method' => 'asc', 'r2' => 'desc', 'total' => 'desc'];

    public function index(): View
    {
        $runs = AnalysisRun::with('runBy')
            ->whereIn('analysis_type', [AnalysisRun::TYPE_CLUSTERING, AnalysisRun::TYPE_REGRESSION])
            ->latest('run_at')->latest('id')
            ->paginate(20);

        $range = ImportedPosSale::selectRaw('MIN(sale_datetime) as first_sale, MAX(sale_datetime) as last_sale')->first();

        return view('analysis.index', [
            'runs' => $runs,
            'locations' => Location::orderByRaw("type = 'commissary' desc")->orderBy('name')->get(),
            'firstSale' => $range?->first_sale ? Carbon::parse($range->first_sale) : null,
            'lastSale' => $range?->last_sale ? Carbon::parse($range->last_sale) : null,
        ]);
    }

    public function storeProductAnalysis(Request $request, ProductAnalysisService $service): RedirectResponse
    {
        [$from, $to] = $this->period($request);
        $request->validate(['location_id' => ['nullable', 'integer', 'exists:locations,id']]);

        return $this->runOrFail(fn () => $service->run($request->user(), $from, $to, $request->integer('location_id') ?: null));
    }

    public function storeForecast(Request $request, SalesForecastService $service): RedirectResponse
    {
        [$from, $to] = $this->period($request);

        return $this->runOrFail(fn () => $service->run($request->user(), $from, $to));
    }

    public function show(Request $request, AnalysisRun $run): View
    {
        abort_unless(in_array($run->analysis_type, [AnalysisRun::TYPE_CLUSTERING, AnalysisRun::TYPE_REGRESSION], true), 404);
        $run->load(['runBy', 'batches.location']);

        if ($run->analysis_type === AnalysisRun::TYPE_CLUSTERING) {
            $results = $run->results()->with('product.inventoryItem')->get()
                ->sortByDesc(fn ($r) => [$r->gross_profit !== null, (float) $r->gross_profit, (float) $r->total_sales])
                ->values();
            $locationId = $run->model_parameters['location_id'] ?? null;

            // The chart, group summary and totals use every product; only the table is sorted and paged.
            $sort = array_key_exists((string) $request->query('sort'), self::RESULT_SORTS) ? (string) $request->query('sort') : null;
            $dir = in_array($request->query('dir'), ['asc', 'desc'], true) ? $request->query('dir') : ($sort ? self::RESULT_SORTS[$sort] : 'desc');
            $sorted = $sort ? $this->sortResults($results, $sort, $dir) : $results;
            $page = LengthAwarePaginator::resolveCurrentPage();
            $rows = (new LengthAwarePaginator($sorted->forPage($page, self::RESULTS_PER_PAGE)->values(), $sorted->count(),
                self::RESULTS_PER_PAGE, $page, ['path' => $request->url(), 'query' => $request->query()]))->fragment('products');

            return view('analysis.products', [
                'run' => $run,
                'results' => $results,
                'rows' => $rows,
                'sort' => $sort,
                'dir' => $dir,
                'location' => $locationId ? Location::find($locationId) : null,
            ]);
        }

        $forecasts = $run->forecasts()->with(['product', 'location'])->orderBy('forecast_date')->get()
            ->groupBy(fn ($f) => "{$f->product_id}-{$f->location_id}")
            ->sortBy(fn ($rows) => [$rows->first()->location->name, $rows->first()->product->pos_product_name]);

        $dates = $run->forecasts()->distinct()->orderBy('forecast_date')->pluck('forecast_date');

        // Allowed sorts: the fixed columns plus d0..dN for each forecast day.
        $allowed = self::FORECAST_SORTS;
        foreach ($dates->keys() as $i) {
            $allowed["d{$i}"] = 'desc';
        }
        $sort = array_key_exists((string) $request->query('sort'), $allowed) ? (string) $request->query('sort') : null;
        $dir = in_array($request->query('dir'), ['asc', 'desc'], true) ? $request->query('dir') : ($sort ? $allowed[$sort] : 'asc');
        $sorted = $sort ? $this->sortForecasts($forecasts, $sort, $dir, $dates, $run->model_parameters['models'] ?? []) : $forecasts;
        $page = LengthAwarePaginator::resolveCurrentPage();
        // Keys ("product-location") are kept so each row can find its model.
        $rows = (new LengthAwarePaginator($sorted->forPage($page, self::RESULTS_PER_PAGE), $sorted->count(),
            self::RESULTS_PER_PAGE, $page, ['path' => $request->url(), 'query' => $request->query()]))->fragment('forecast-table');

        return view('analysis.forecast', [
            'run' => $run,
            'forecasts' => $forecasts,
            'rows' => $rows,
            'sort' => $sort,
            'dir' => $dir,
            'dates' => $dates,
            'history' => $this->history($run),
        ]);
    }

    /**
     * Sorts product results by a whitelisted column. Products without a unit cost (no profit) and ungrouped
     * products stay at the end in both directions; ties fall back to the product name.
     */
    private function sortResults(Collection $results, string $sort, string $dir): Collection
    {
        $groupOrder = array_flip(\App\Services\Analysis\ProductAnalysisService::CLUSTER_LABELS);
        $key = fn ($r) => match ($sort) {
            'product' => (string) $r->product?->pos_product_name,
            'group' => $r->cluster_label === null ? null : ($groupOrder[$r->cluster_label] ?? 99),
            'qty' => (float) $r->total_quantity_sold,
            'receipts' => (int) $r->sales_frequency,
            'sales' => (float) $r->total_sales,
            'unit_cost' => $r->unit_cost_used === null ? null : (float) $r->unit_cost_used,
            'total_cost' => $r->total_cost === null ? null : (float) $r->total_cost,
            'profit' => $r->gross_profit === null ? null : (float) $r->gross_profit,
            'margin' => $r->profit_margin === null ? null : (float) $r->profit_margin,
        };

        return $results->sort(function ($a, $b) use ($key, $dir) {
            [$x, $y] = [$key($a), $key($b)];
            if ($x === null || $y === null) {
                $cmp = ($x === null) <=> ($y === null);   // missing values last
            } else {
                $cmp = is_string($x) ? strnatcasecmp($x, $y) : $x <=> $y;
                if ($dir === 'desc') {
                    $cmp = -$cmp;
                }
            }

            return $cmp ?: strnatcasecmp((string) $a->product?->pos_product_name, (string) $b->product?->pos_product_name);
        })->values();
    }

    /**
     * Sorts forecast rows (one group per product and location). Rows without an R² (daily-average
     * models) stay last when sorting by R²; ties fall back to location, then product.
     */
    private function sortForecasts(Collection $forecasts, string $sort, string $dir, Collection $dates, array $models): Collection
    {
        $key = function (Collection $rows, string $groupKey) use ($sort, $dates, $models) {
            $first = $rows->first();
            if (str_starts_with($sort, 'd') && ctype_digit(substr($sort, 1))) {
                $date = $dates[(int) substr($sort, 1)]->toDateString();

                return (float) ($rows->first(fn ($f) => $f->forecast_date->toDateString() === $date)?->predicted_quantity ?? 0);
            }

            return match ($sort) {
                'location' => (string) $first->location?->name,
                'product' => (string) $first->product?->pos_product_name,
                'method' => (string) ($models[$groupKey]['method'] ?? ''),
                'r2' => isset($models[$groupKey]['r2']) ? (float) $models[$groupKey]['r2'] : null,
                'total' => (float) $rows->sum(fn ($f) => (float) $f->predicted_quantity),
            };
        };
        $name = fn (Collection $rows) => $rows->first()->location?->name.'|'.$rows->first()->product?->pos_product_name;

        $keyed = $forecasts->map(fn ($rows, $groupKey) => ['key' => $key($rows, (string) $groupKey), 'name' => $name($rows)]);

        return $forecasts->sortKeysUsing(function ($a, $b) use ($keyed, $dir) {
            [$x, $y] = [$keyed[$a]['key'], $keyed[$b]['key']];
            if ($x === null || $y === null) {
                $cmp = ($x === null) <=> ($y === null);   // missing values last
            } else {
                $cmp = is_string($x) ? strnatcasecmp($x, $y) : $x <=> $y;
                if ($dir === 'desc') {
                    $cmp = -$cmp;
                }
            }

            return $cmp ?: strnatcasecmp($keyed[$a]['name'], $keyed[$b]['name']);
        });
    }

    /** Actual quantity sold per day over the last 8 weeks of the training period, for the forecast chart. */
    private function history(AnalysisRun $run): array
    {
        $start = $run->period_end->copy()->subDays(55)->max($run->period_start);

        $rows = ImportedPosSale::query()
            ->join('sales_import_batches', 'sales_import_batches.id', '=', 'imported_pos_sales.sales_import_batch_id')
            ->whereIn('imported_pos_sales.sales_import_batch_id', $run->batches->pluck('id'))
            ->whereNotNull('imported_pos_sales.product_id')
            ->whereBetween('imported_pos_sales.sale_datetime', [$start->copy()->startOfDay(), $run->period_end->copy()->endOfDay()])
            ->selectRaw('sales_import_batches.location_id, imported_pos_sales.product_id, '
                .'DATE(imported_pos_sales.sale_datetime) as sale_date, SUM(imported_pos_sales.quantity_sold) as quantity')
            ->groupByRaw('sales_import_batches.location_id, imported_pos_sales.product_id, DATE(imported_pos_sales.sale_datetime)')
            ->get();

        $history = ['start' => $start->toDateString(), 'sold' => []];
        foreach ($rows as $row) {
            $history['sold']["{$row->product_id}-{$row->location_id}"][Carbon::parse($row->sale_date)->toDateString()] = (float) $row->quantity;
        }

        return $history;
    }

    private function runOrFail(callable $run): RedirectResponse
    {
        try {
            $result = $run();
        } catch (AnalysisException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('analysis.show', $result)->with('success', 'The analysis finished and was saved.');
    }

    /** Analysis period: required, not in the future, at most MAX_PERIOD_DAYS long. */
    private function period(Request $request): array
    {
        $request->validate([
            'from' => ['required', 'date', 'before_or_equal:today'],
            'to' => ['required', 'date', 'after_or_equal:from', 'before_or_equal:today'],
        ]);

        $from = Carbon::parse($request->input('from'))->startOfDay();
        $to = Carbon::parse($request->input('to'))->startOfDay();

        if ($from->diffInDays($to) + 1 > self::MAX_PERIOD_DAYS) {
            abort(back()->withInput()->withErrors(['from' => 'The period can be at most '.self::MAX_PERIOD_DAYS.' days.']));
        }

        return [$from, $to];
    }
}

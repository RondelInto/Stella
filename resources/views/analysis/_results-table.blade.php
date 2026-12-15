{{--
    Product analysis results (used by the run page and report R6).
    Variables: $results (collection, or a paginator on the run page);
    optional $sortable (true on the run page) with $sort and $dir for the clickable headers.
--}}
@php
    $sortable = $sortable ?? false;
    $paged = $results instanceof \Illuminate\Contracts\Pagination\LengthAwarePaginator;
    $th = fn (string $column, string $label, string $first, ?string $align = null) => compact('column', 'label', 'first', 'align');
    $columns = [
        $th('product', __('Product'), 'asc'),
        $th('group', __('Group'), 'asc'),
        $th('qty', __('Qty Sold'), 'desc', 'end'),
        $th('receipts', __('Receipts'), 'desc', 'end'),
        $th('sales', __('Net Sales (₱)'), 'desc', 'end'),
        $th('unit_cost', __('Unit Cost (₱)'), 'desc', 'end'),
        $th('total_cost', __('Total Cost (₱)'), 'desc', 'end'),
        $th('profit', __('Gross Profit (₱)'), 'desc', 'end'),
        $th('margin', __('Margin'), 'desc', 'end'),
    ];
@endphp
<div class="card border-0 shadow-sm">
    <div class="table-responsive">
        <table class="table table-sm table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    @foreach ($columns as $col)
                        @if ($sortable)
                            <x-sort-th :column="$col['column']" :label="$col['label']" :first="$col['first']" :align="$col['align']"
                                       :sort="$sort ?? null" :dir="$dir ?? 'desc'" fragment="products" />
                        @else
                            <th @class(["text-{$col['align']}" => $col['align']])>{{ $col['label'] }}</th>
                        @endif
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @forelse ($results as $r)
                    <tr>
                        <td class="fw-semibold">{{ $r->product->pos_product_name }}</td>
                        <td><x-cluster-badge :label="$r->cluster_label" /></td>
                        <td class="text-end"><x-qty :value="$r->total_quantity_sold" /></td>
                        <td class="text-end">{{ number_format($r->sales_frequency) }}</td>
                        <td class="text-end">{{ number_format((float) $r->total_sales, 2) }}</td>
                        @if ($r->unit_cost_used === null)
                            <td colspan="4" class="text-center small text-warning-emphasis">{{ __('Cost not set') }}</td>
                        @else
                            <td class="text-end">{{ number_format((float) $r->unit_cost_used, 2) }}</td>
                            <td class="text-end">{{ number_format((float) $r->total_cost, 2) }}</td>
                            <td class="text-end {{ (float) $r->gross_profit < 0 ? 'text-danger' : '' }}">{{ number_format((float) $r->gross_profit, 2) }}</td>
                            <td class="text-end">{{ $r->profit_margin !== null ? number_format((float) $r->profit_margin * 100, 1).'%' : '—' }}</td>
                        @endif
                    </tr>
                @empty
                    <tr><td colspan="9" class="text-center text-muted py-4">{{ __('No results.') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if ($paged && $results->hasPages())
        <div class="card-footer bg-white no-print">{{ $results->links() }}</div>
    @endif
</div>

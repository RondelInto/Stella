<?php

namespace App\Services;

use App\Models\ImportedPosSale;
use App\Models\InventoryItem;
use App\Models\InventoryTransaction;
use App\Models\ProductionRecord;
use App\Models\StockCount;
use App\Models\StockCountDetail;
use App\Models\StockTransfer;
use App\Models\StockTransferDetail;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Key performance indicators for the Dashboard (decisions OQ8 = B, OQ9 = A).
 * Every KPI is calculated from data the system already records; nothing extra is typed in.
 *
 *  - Inventory KPIs: Management (any location) and Branch Managers (own branch only, no peso values).
 *  - Sales KPIs: Management only, because sales are Management-only in the Security Plan.
 *
 * All methods take the locations the viewer may see and a date range (inclusive).
 */
class KpiService
{
    /**
     * @param  array<int, int>  $locationIds
     * @return array<string, mixed>
     */
    public function inventory(array $locationIds, CarbonInterface $from, CarbonInterface $to): array
    {
        return [
            'count_accuracy' => $this->countAccuracy($locationIds, $from, $to),
            'losses' => $this->stockLosses($locationIds, $from, $to),
            'transfers' => $this->transferPerformance($locationIds, $from, $to),
            'low_stock' => array_sum(array_map(
                fn ($id) => InventoryItem::active()->lowStockAt($id)->count(), $locationIds)),
            'production' => ProductionRecord::where('status', ProductionRecord::STATUS_COMPLETED)
                ->whereIn('location_id', $locationIds)
                ->whereBetween('production_date', [$from->toDateString(), $to->toDateString()])
                ->count(),
        ];
    }

    /**
     * Count accuracy = share of counted lines where the physical count matched the system.
     * Opening balances are left out: a line where the system had nothing recorded yet and stock was
     * found is the item's first count at that location, not a mistake.
     *
     * @return array{lines: int, matched: int, percent: ?float}
     */
    private function countAccuracy(array $locationIds, CarbonInterface $from, CarbonInterface $to): array
    {
        $lines = StockCountDetail::query()
            ->whereNotNull('variance')
            ->whereHas('stockCount', fn ($q) => $q
                ->where('status', StockCount::STATUS_COMPLETED)
                ->whereIn('location_id', $locationIds)
                ->whereBetween('count_date', [$from->toDateString(), $to->toDateString()]))
            ->whereNot(fn ($q) => $q->where('system_quantity', 0)->where('counted_quantity', '>', 0));

        $total = (clone $lines)->count();
        $matched = (clone $lines)->where('variance', 0)->count();

        return [
            'lines' => $total,
            'matched' => $matched,
            'percent' => $total ? round($matched / $total * 100, 1) : null,
        ];
    }

    /**
     * Stock losses = damaged/spoiled records plus counts that found LESS than the system.
     *
     * @return array{records: int, damaged: int, count_shortages: int, items: int}
     */
    private function stockLosses(array $locationIds, CarbonInterface $from, CarbonInterface $to): array
    {
        $losses = InventoryTransaction::query()
            ->whereIn('location_id', $locationIds)
            ->whereBetween('transaction_date', [$from->copy()->startOfDay(), $to->copy()->endOfDay()])
            ->where(fn ($q) => $q
                ->where('transaction_type', InventoryTransaction::DAMAGED)
                ->orWhere(fn ($q) => $q->where('transaction_type', InventoryTransaction::COUNT_ADJUSTMENT)->where('quantity', '<', 0)));

        $damaged = (clone $losses)->where('transaction_type', InventoryTransaction::DAMAGED)->count();
        $records = (clone $losses)->count();

        return [
            'records' => $records,
            'damaged' => $damaged,
            'count_shortages' => $records - $damaged,
            'items' => (clone $losses)->distinct()->count('inventory_item_id'),
        ];
    }

    /**
     * For transfers RECEIVED in the period: how many item lines arrived short, and the average
     * time from release (commissary) to receipt (branch).
     *
     * @return array{received: int, lines: int, short_lines: int, shortage_percent: ?float, avg_hours: ?float}
     */
    private function transferPerformance(array $locationIds, CarbonInterface $from, CarbonInterface $to): array
    {
        $received = StockTransfer::query()
            ->involvingLocations($locationIds)
            ->where('status', StockTransfer::STATUS_RECEIVED)
            ->whereBetween('received_at', [$from->copy()->startOfDay(), $to->copy()->endOfDay()]);

        $ids = (clone $received)->pluck('id');
        $lines = StockTransferDetail::whereIn('stock_transfer_id', $ids)->count();
        $short = StockTransferDetail::whereIn('stock_transfer_id', $ids)
            ->whereColumn('quantity_received', '<', 'quantity_sent')->count();

        $minutes = (clone $received)->whereNotNull('released_at')
            ->avg(DB::raw('TIMESTAMPDIFF(MINUTE, released_at, received_at)'));

        return [
            'received' => $ids->count(),
            'lines' => $lines,
            'short_lines' => $short,
            'shortage_percent' => $lines ? round($short / $lines * 100, 1) : null,
            'avg_hours' => $minutes !== null ? round($minutes / 60, 1) : null,
        ];
    }

    /**
     * Sales KPIs from imported POS sales (Management only).
     * A receipt is one receipt number at one location (different branches may reuse numbers).
     *
     * @param  array<int, int>  $locationIds
     * @return array<string, mixed>
     */
    public function sales(array $locationIds, CarbonInterface $from, CarbonInterface $to): array
    {
        $current = $this->salesTotals($locationIds, $from, $to);

        // Same number of days just before, for the "vs previous period" comparison.
        $days = $from->diffInDays($to) + 1;
        $previous = $this->salesTotals($locationIds, $from->copy()->subDays($days), $from->copy()->subDay());

        $top = $this->salesQuery($locationIds, $from, $to)
            ->selectRaw('COALESCE(products.pos_product_name, imported_pos_sales.pos_product_name) as name, SUM(imported_pos_sales.quantity_sold) as qty, SUM(imported_pos_sales.net_amount) as net')
            ->leftJoin('products', 'products.id', '=', 'imported_pos_sales.product_id')
            ->groupBy('name')
            ->orderByDesc('net')
            ->first();

        $perBranch = $this->salesQuery($locationIds, $from, $to)
            ->join('locations', 'locations.id', '=', 'sales_import_batches.location_id')
            ->selectRaw('locations.id, locations.name, SUM(imported_pos_sales.net_amount) as net, '
                .'COUNT(DISTINCT COALESCE(imported_pos_sales.pos_receipt_no, imported_pos_sales.id)) as receipts')
            ->groupBy('locations.id', 'locations.name')
            ->orderBy('locations.name')
            ->get()
            ->map(fn ($row) => [
                'name' => $row->name,
                'net' => (float) $row->net,
                'receipts' => (int) $row->receipts,
                'average' => $row->receipts ? round($row->net / $row->receipts, 2) : null,
            ]);

        return $current + [
            'previous_net' => $previous['net'],
            'net_change_percent' => $previous['net'] > 0 ? round(($current['net'] - $previous['net']) / $previous['net'] * 100, 1) : null,
            'previous_receipts' => $previous['receipts'],
            'top_product' => $top ? ['name' => $top->name, 'qty' => (float) $top->qty, 'net' => (float) $top->net] : null,
            'per_branch' => $perBranch,
        ];
    }

    /**
     * Net sales per day per branch, for the Dashboard trend chart. Days without sales are 0.
     *
     * @param  array<int, int>  $locationIds
     * @return array{days: array<int, string>, series: array<int, array{location_id: int, name: string, data: array<int, float>}>}
     */
    public function dailySales(array $locationIds, CarbonInterface $from, CarbonInterface $to): array
    {
        $rows = $this->salesQuery($locationIds, $from, $to)
            ->join('locations', 'locations.id', '=', 'sales_import_batches.location_id')
            ->selectRaw('locations.id as location_id, locations.name, DATE(imported_pos_sales.sale_datetime) as day, SUM(imported_pos_sales.net_amount) as net')
            ->groupBy('locations.id', 'locations.name', 'day')
            ->get();

        $days = [];
        for ($d = $from->copy(); $d->lte($to); $d = $d->addDay()) {
            $days[] = $d->toDateString();
        }

        // Days before the first or after the last imported sale have no data (not zero sales), e.g. today
        // before the next import. They are left empty (null) instead of showing a false drop to 0.
        $firstDay = $rows->min('day');
        $lastDay = $rows->max('day');

        $series = $rows->groupBy('location_id')->sortKeys()->map(fn ($group, $locationId) => [
            'location_id' => (int) $locationId,
            'name' => $group->first()->name,
            'data' => array_map(fn ($day) => ($day < $firstDay || $day > $lastDay)
                ? null
                : round((float) ($group->firstWhere('day', $day)?->net ?? 0), 2), $days),
        ])->values()->all();

        return compact('days', 'series');
    }

    /**
     * Number of stock movements IN (received, transfer in, production output, count gains) and
     * OUT (issued, transfer out, used in production, damaged, count shortages) per location.
     * Movements are counted, not quantities, because items use different units.
     *
     * @param  array<int, int>  $locationIds
     * @return \Illuminate\Support\Collection<int, array{location_id: int, name: string, in: int, out: int}>
     */
    public function movementsPerLocation(array $locationIds, CarbonInterface $from, CarbonInterface $to)
    {
        return InventoryTransaction::query()
            ->join('locations', 'locations.id', '=', 'inventory_transactions.location_id')
            ->whereIn('inventory_transactions.location_id', $locationIds)
            ->whereBetween('transaction_date', [$from->copy()->startOfDay(), $to->copy()->endOfDay()])
            ->selectRaw('locations.id as location_id, locations.name, '
                .'SUM(CASE WHEN inventory_transactions.quantity > 0 AND transaction_type IN (?, ?, ?, ?) THEN 1 ELSE 0 END) as moves_in, '
                .'COUNT(*) as moves_total', [
                    InventoryTransaction::RECEIVED, InventoryTransaction::TRANSFER_IN,
                    InventoryTransaction::PRODUCTION_OUTPUT, InventoryTransaction::COUNT_ADJUSTMENT,
                ])
            ->groupBy('locations.id', 'locations.name')
            ->orderBy('locations.id')
            ->get()
            ->map(fn ($r) => [
                'location_id' => (int) $r->location_id,
                'name' => $r->name,
                'in' => (int) $r->moves_in,
                'out' => (int) $r->moves_total - (int) $r->moves_in,
            ]);
    }

    /** @return array{net: float, receipts: int, average: ?float, latest: ?string} */
    private function salesTotals(array $locationIds, CarbonInterface $from, CarbonInterface $to): array
    {
        $row = $this->salesQuery($locationIds, $from, $to)
            ->selectRaw('SUM(imported_pos_sales.net_amount) as net, '
                ."COUNT(DISTINCT CONCAT(sales_import_batches.location_id, '|', COALESCE(imported_pos_sales.pos_receipt_no, imported_pos_sales.id))) as receipts, "
                .'MAX(imported_pos_sales.sale_datetime) as latest')
            ->first();

        $net = (float) ($row->net ?? 0);
        $receipts = (int) ($row->receipts ?? 0);

        return [
            'net' => $net,
            'receipts' => $receipts,
            'average' => $receipts ? round($net / $receipts, 2) : null,
            'latest' => $row->latest,
        ];
    }

    private function salesQuery(array $locationIds, CarbonInterface $from, CarbonInterface $to)
    {
        return ImportedPosSale::query()
            ->join('sales_import_batches', 'sales_import_batches.id', '=', 'imported_pos_sales.sales_import_batch_id')
            ->where('sales_import_batches.status', 'completed')
            ->whereIn('sales_import_batches.location_id', $locationIds)
            ->whereBetween('imported_pos_sales.sale_datetime', [$from->copy()->startOfDay(), $to->copy()->endOfDay()]);
    }
}

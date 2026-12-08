<?php

namespace App\Http\Controllers;

use App\Models\InventoryItem;
use App\Models\InventoryTransaction;
use App\Models\Location;
use App\Models\ProductionRecord;
use App\Models\SopRecord;
use App\Models\StockTransfer;
use App\Models\User;
use App\Services\KpiService;
use App\Support\Charts;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Dashboard with role-based summary cards.
 * Each module adds its own summary here as it is built. Only real database counts are shown.
 */
class DashboardController extends Controller
{
    /** KPI periods offered on the Dashboard, in days (ending today). */
    public const KPI_PERIODS = [7, 30, 90];

    public function __invoke(Request $request, KpiService $kpis): View
    {
        $user = $request->user();
        $stats = [];
        $kpi = null;

        // KPIs (decisions OQ8 = B, OQ9 = A): Management sees any location; Branch Managers only their own.
        if ($user->can('view-kpis')) {
            $filters = $request->validate([
                'period' => ['nullable', 'integer', Rule::in(self::KPI_PERIODS)],
                'kpi_location' => ['nullable', 'integer', 'exists:locations,id'],
            ]);

            $days = (int) ($filters['period'] ?? 30);
            $to = today();
            $from = today()->subDays($days - 1);

            $allowed = $user->accessibleLocationIds();
            $selected = null;
            if (! empty($filters['kpi_location'])) {
                // Server-side check: a manager cannot ask for another branch by editing the URL.
                abort_unless(in_array((int) $filters['kpi_location'], $allowed, true), 403);
                $selected = Location::find($filters['kpi_location']);
            }
            $locationIds = $selected ? [$selected->id] : $allowed;

            $kpi = [
                'days' => $days,
                'from' => $from,
                'to' => $to,
                'selected' => $selected,
                'locations' => $user->isManagement() ? Location::orderByRaw("type = 'commissary' desc")->orderBy('name')->get() : collect(),
                'inventory' => $kpis->inventory($locationIds, $from, $to),
                'show_production' => Location::whereIn('id', $locationIds)->where('type', Location::TYPE_COMMISSARY)->exists(),
                // Sales are in pesos and Management-only (Security Plan), so managers never get them.
                'sales' => $user->can('view-sales-analysis')
                    ? $kpis->sales(
                        Location::whereIn('id', $locationIds)->where('type', Location::TYPE_BRANCH)->pluck('id')->all(),
                        $from, $to)
                    : null,
            ];

            // Charts (decision OQ10 = A). Each location keeps one colour everywhere (by id order).
            $slot = Location::orderBy('id')->pluck('id')->flip();

            $movements = $kpis->movementsPerLocation($locationIds, $from, $to);
            $kpi['movements'] = $movements;
            $kpi['movement_chart'] = $movements->isEmpty() ? null : Charts::bar(
                $movements->pluck('name')->all(),
                [
                    ['label' => __('Stock in'), 'data' => $movements->pluck('in')->all(), 'slot' => 0],
                    ['label' => __('Stock out'), 'data' => $movements->pluck('out')->all(), 'slot' => 1],
                ],
                __('Movements recorded'),
            );

            $kpi['sales_chart'] = null;
            if ($kpi['sales'] !== null && $kpi['sales']['receipts'] > 0) {
                $daily = $kpis->dailySales(
                    Location::whereIn('id', $locationIds)->where('type', Location::TYPE_BRANCH)->pluck('id')->all(), $from, $to);
                $kpi['sales_chart'] = Charts::line(
                    array_map(fn ($d) => Carbon::parse($d)->format('M d'), $daily['days']),
                    array_map(fn ($s) => ['label' => $s['name'], 'data' => $s['data'], 'slot' => $slot[$s['location_id']]], $daily['series']),
                    __('Net sales (₱)'),
                );
            }
        }

        if ($user->can('manage-users')) {
            $stats['employees'] = [
                'active' => User::where('account_status', 'active')->count(),
                'inactive' => User::where('account_status', 'inactive')->count(),
                'without_role' => User::where('account_status', 'active')->doesntHave('activeRoles')->count(),
                'locations' => Location::active()->count(),
            ];
        }

        if ($user->can('view-inventory')) {
            $locationIds = $user->accessibleLocationIds();

            // Active items at or below their reorder level, per accessible location
            // (each location's own level, or the item's default; items never stocked count as 0).
            $stats['low_stock'] = Location::whereIn('id', $locationIds)
                ->orderByRaw("type = 'commissary' desc")
                ->orderBy('name')
                ->get()
                ->map(fn (Location $location) => [
                    'location' => $location,
                    'count' => InventoryItem::active()->lowStockAt($location->id)->count(),
                ]);

            $stats['transactions_today'] = InventoryTransaction::whereIn('location_id', $locationIds)
                ->whereDate('transaction_date', today())
                ->count();
        }

        if ($user->can('view-stock-transfers')) {
            $transfers = StockTransfer::involvingLocations($user->accessibleLocationIds());

            $stats['transfers'] = [
                'pending' => (clone $transfers)->where('status', StockTransfer::STATUS_PENDING)->count(),
                'in_transit' => (clone $transfers)->where('status', StockTransfer::STATUS_RELEASED)->count(),
                // For branch receivers: released transfers addressed to THEIR branch.
                'to_receive' => $user->can('receive-stock-transfers') && $user->location_id
                    ? StockTransfer::where('destination_location_id', $user->location_id)
                        ->where('status', StockTransfer::STATUS_RELEASED)->count()
                    : null,
            ];
        }

        if ($user->can('view-production')) {
            $stats['production_today'] = ProductionRecord::where('status', ProductionRecord::STATUS_COMPLETED)
                ->whereDate('production_date', today())
                ->count();
        }

        if ($user->can('view-sops')) {
            $visible = SopRecord::query()->visibleTo($user);

            $stats['sops'] = [
                'count' => (clone $visible)->count(),
                // For staff: procedures added or changed in the last 7 days (so they notice updates).
                'recent' => (clone $visible)->where('updated_at', '>=', now()->subDays(7))
                    ->latest('updated_at')->take(5)->get(['id', 'sop_code', 'title', 'version_no', 'updated_at']),
            ];
        }

        return view('dashboard', compact('stats', 'kpi'));
    }
}

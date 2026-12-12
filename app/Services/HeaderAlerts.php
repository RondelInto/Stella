<?php

namespace App\Services;

use App\Models\InventoryItem;
use App\Models\Location;
use App\Models\StockCount;
use App\Models\StockTransfer;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Alerts shown under the bell in the header (decision 2026-12-12: "existing to-dos").
 *
 * There is no separate notifications table: each alert is work that is already tracked and is still
 * open right now. An alert disappears by itself once the work is done (stock topped up, transfer
 * released or received, count completed). Every alert follows the user's permissions and locations,
 * the same rules the linked page applies on the server.
 */
class HeaderAlerts
{
    /**
     * @return Collection<int, array{icon: string, text: string, url: string}>
     */
    public function for(User $user): Collection
    {
        $alerts = collect();
        $locationIds = $user->accessibleLocationIds();

        // Low stock: one alert per location the user can see.
        if ($user->can('view-inventory')) {
            Location::whereIn('id', $locationIds)
                ->orderByRaw("type = 'commissary' desc")
                ->orderBy('name')
                ->get()
                ->each(function (Location $location) use ($alerts) {
                    $count = InventoryItem::active()->lowStockAt($location->id)->count();
                    if ($count > 0) {
                        $alerts->push([
                            'icon' => 'box-seam',
                            'text' => trans_choice(':count item at or below reorder level · :location|:count items at or below reorder level · :location',
                                $count, ['location' => $location->name]),
                            'url' => route('stock-levels.index', ['location' => $location->id, 'low' => 1]),
                        ]);
                    }
                });
        }

        // Transfers released to the user's branch and waiting to be received.
        if ($user->can('receive-stock-transfers') && $user->location_id) {
            $count = StockTransfer::where('destination_location_id', $user->location_id)
                ->where('status', StockTransfer::STATUS_RELEASED)->count();
            if ($count > 0) {
                $alerts->push([
                    'icon' => 'truck',
                    'text' => trans_choice(':count transfer to receive|:count transfers to receive', $count),
                    'url' => route('stock-transfers.index', ['status' => StockTransfer::STATUS_RELEASED]),
                ]);
            }
        }

        // Transfers the commissary prepared but has not released yet.
        if ($user->can('prepare-stock-transfers') && $user->location_id) {
            $count = StockTransfer::where('source_location_id', $user->location_id)
                ->where('status', StockTransfer::STATUS_PENDING)->count();
            if ($count > 0) {
                $alerts->push([
                    'icon' => 'box-arrow-right',
                    'text' => trans_choice(':count transfer waiting to be released|:count transfers waiting to be released', $count),
                    'url' => route('stock-transfers.index', ['status' => StockTransfer::STATUS_PENDING]),
                ]);
            }
        }

        // Stock counts that were started but not completed.
        if ($user->can('record-stock-counts')) {
            $count = StockCount::whereIn('location_id', $locationIds)
                ->where('status', StockCount::STATUS_DRAFT)->count();
            if ($count > 0) {
                $alerts->push([
                    'icon' => 'clipboard-check',
                    'text' => trans_choice(':count stock count not yet completed|:count stock counts not yet completed', $count),
                    'url' => route('stock-counts.index', ['status' => StockCount::STATUS_DRAFT]),
                ]);
            }
        }

        return $alerts;
    }
}

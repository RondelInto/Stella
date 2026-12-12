<?php

namespace App\Http\Controllers;

use App\Models\InventoryItem;
use App\Models\Product;
use App\Models\SopRecord;
use App\Models\StockTransfer;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Global search from the header (decision 2026-12-12).
 *
 * Searches only what the user may already open: each group is checked with the same permission
 * (and location rule) that protects its own page, so search never shows extra records.
 */
class SearchController extends Controller
{
    /** Results per group. */
    public const LIMIT = 8;

    public function __invoke(Request $request): View
    {
        $validated = $request->validate(['q' => ['nullable', 'string', 'max:100']]);
        $query = trim($validated['q'] ?? '');
        $user = $request->user();
        $groups = [];

        if (mb_strlen($query) >= 2) {
            // Treat % and _ typed by the user as normal characters, not wildcards.
            $like = '%'.addcslashes($query, '%_\\').'%';

            if ($user->can('view-inventory')) {
                $groups[] = [
                    'title' => __('Inventory Items'),
                    'icon' => 'box-seam',
                    'results' => InventoryItem::query()
                        ->where(fn ($q) => $q->where('name', 'like', $like)->orWhere('item_code', 'like', $like))
                        ->orderBy('name')->limit(self::LIMIT)->get()
                        ->map(fn (InventoryItem $item) => [
                            'label' => $item->name,
                            'meta' => trim($item->item_code.' · '.$item->unit_of_measure, ' ·'),
                            'url' => route('inventory-items.show', $item),
                        ]),
                ];
            }

            if ($user->can('manage-inventory-items')) {
                $groups[] = [
                    'title' => __('Products'),
                    'icon' => 'basket',
                    'results' => Product::query()
                        ->where(fn ($q) => $q->where('pos_product_name', 'like', $like)->orWhere('pos_product_code', 'like', $like))
                        ->orderBy('pos_product_name')->limit(self::LIMIT)->get()
                        ->map(fn (Product $product) => [
                            'label' => $product->pos_product_name,
                            'meta' => $product->selling_price !== null ? '₱'.number_format((float) $product->selling_price, 2) : '',
                            'url' => route('products.edit', $product),
                        ]),
                ];
            }

            if ($user->can('view-stock-transfers')) {
                $groups[] = [
                    'title' => __('Stock Transfers'),
                    'icon' => 'truck',
                    'results' => StockTransfer::involvingLocations($user->accessibleLocationIds())
                        ->with(['sourceLocation', 'destinationLocation'])
                        ->where('reference_no', 'like', $like)
                        ->latest('id')->limit(self::LIMIT)->get()
                        ->filter(fn (StockTransfer $transfer) => $user->can('view', $transfer))
                        ->map(fn (StockTransfer $transfer) => [
                            'label' => $transfer->reference_no,
                            'meta' => $transfer->sourceLocation?->name.' → '.$transfer->destinationLocation?->name.' · '.ucfirst($transfer->status),
                            'url' => route('stock-transfers.show', $transfer),
                        ])->values(),
                ];
            }

            if ($user->can('view-sops')) {
                $groups[] = [
                    'title' => __('SOPs'),
                    'icon' => 'journal-text',
                    'results' => SopRecord::visibleTo($user)
                        ->where(fn ($q) => $q->where('title', 'like', $like)->orWhere('sop_code', 'like', $like))
                        ->orderBy('title')->limit(self::LIMIT)->get()
                        ->map(fn (SopRecord $sop) => [
                            'label' => $sop->title,
                            'meta' => trim($sop->sop_code.' · '.$sop->category, ' ·'),
                            'url' => route('sops.show', $sop),
                        ]),
                ];
            }

            if ($user->can('manage-users')) {
                $groups[] = [
                    'title' => __('Employees'),
                    'icon' => 'people',
                    'results' => User::query()
                        ->where(fn ($q) => $q->whereRaw("CONCAT(first_name, ' ', last_name) like ?", [$like])
                            ->orWhere('username', 'like', $like))
                        ->orderBy('first_name')->orderBy('last_name')->limit(self::LIMIT)->get()
                        ->map(fn (User $employee) => [
                            'label' => $employee->name,
                            'meta' => $employee->username,
                            'url' => route('users.edit', $employee),
                        ]),
                ];
            }
        }

        return view('search.index', [
            'query' => $query,
            'groups' => $groups,
            'total' => collect($groups)->sum(fn ($g) => count($g['results'])),
        ]);
    }
}

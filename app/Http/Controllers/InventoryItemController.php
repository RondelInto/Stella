<?php

namespace App\Http\Controllers;

use App\Http\Requests\InventoryItemRequest;
use App\Models\InventoryCategory;
use App\Models\InventoryItem;
use App\Models\InventoryStock;
use App\Models\Location;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Inventory item list.
 *  - View (list + detail): anyone with 'view-inventory'
 *  - Add/edit/deactivate: Management only ('manage-inventory-items')
 * Unit costs are only shown to users who can manage items.
 */
class InventoryItemController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->only(['search', 'category', 'type', 'status']);
        $canManage = $request->user()->can('manage-inventory-items');

        // Non-managers only see active items unless they filter otherwise.
        $status = $filters['status'] ?? ($canManage ? null : 'active');

        $items = InventoryItem::query()
            ->with('category')
            ->when($filters['search'] ?? null, fn ($q, $search) => $q->where(fn ($q) => $q
                ->where('name', 'like', "%{$search}%")
                ->orWhere('item_code', 'like', "%{$search}%")))
            ->when($filters['category'] ?? null, fn ($q, $id) => $q->where('inventory_category_id', $id))
            ->when($filters['type'] ?? null, fn ($q, $type) => $q->where('item_type', $type))
            ->when($status, fn ($q, $status) => $q->where('status', $status))
            ->orderBy('name')
            ->paginate(20)
            ->withQueryString();

        return view('inventory.items.index', [
            'items' => $items,
            'filters' => $filters,
            'categories' => InventoryCategory::orderBy('name')->get(),
            'types' => self::typeLabels(),
            'canManage' => $canManage,
        ]);
    }

    public function create(): View
    {
        return view('inventory.items.create', $this->formOptions());
    }

    public function store(InventoryItemRequest $request): RedirectResponse
    {
        $item = InventoryItem::create($request->validated() + ['status' => 'active']);

        return redirect()->route('inventory-items.show', $item)
            ->with('success', "Item '{$item->name}' ({$item->item_code}) was added.");
    }

    /**
     * Item detail: stock at each location the user may see + movement history (traceability).
     */
    public function show(Request $request, InventoryItem $item): View
    {
        $user = $request->user();
        $locationIds = $user->accessibleLocationIds();

        $locations = Location::whereIn('id', $locationIds)
            ->orderByRaw("type = 'commissary' desc")
            ->orderBy('name')
            ->get();

        $stocks = $item->stocks()->whereIn('location_id', $locationIds)->get()->keyBy('location_id');

        $transactions = $item->transactions()
            ->with(['location', 'user'])
            ->whereIn('location_id', $locationIds)
            ->latest('transaction_date')
            ->latest('id')
            ->paginate(20);

        return view('inventory.items.show', [
            'item' => $item->load('category'),
            'locations' => $locations,
            'stocks' => $stocks,
            'transactions' => $transactions,
            'types' => self::typeLabels(),
            'canManage' => $user->can('manage-inventory-items'),
        ]);
    }

    public function edit(InventoryItem $item): View
    {
        return view('inventory.items.edit', ['item' => $item] + $this->formOptions());
    }

    public function update(InventoryItemRequest $request, InventoryItem $item): RedirectResponse
    {
        $item->update($request->validated());

        return redirect()->route('inventory-items.show', $item)->with('success', "Item '{$item->name}' was updated.");
    }

    public function updateStatus(Request $request, InventoryItem $item): RedirectResponse
    {
        $validated = $request->validate(['status' => ['required', 'in:active,inactive']]);

        $item->update($validated);

        $action = $validated['status'] === 'active' ? 'activated' : 'deactivated';

        return back()->with('success', "Item '{$item->name}' was {$action}.");
    }

    /**
     * Save each location's own reorder level (decision OQ3). An empty box means "use the default".
     * Only the reorder_level column changes; quantity on hand is never touched here.
     */
    public function updateReorderLevels(Request $request, InventoryItem $item): RedirectResponse
    {
        $validated = $request->validate([
            'levels' => ['present', 'array'],
            'levels.*' => ['nullable', 'numeric', 'min:0', 'max:999999999.999', 'decimal:0,3'],
        ], [
            'levels.*.numeric' => 'Enter a number.',
            'levels.*.min' => 'The reorder level cannot be negative.',
            'levels.*.decimal' => 'Use up to 3 decimal places.',
        ]);

        $locationIds = Location::pluck('id')->flip();

        DB::transaction(function () use ($validated, $item, $locationIds) {
            foreach ($validated['levels'] as $locationId => $level) {
                if (! isset($locationIds[$locationId])) {
                    continue; // ignore unknown locations
                }

                $level = ($level === null || $level === '') ? null : $level;

                if ($level !== null) {
                    // No stock row yet at this location? Create one with 0 on hand to hold the level
                    // (insertOrIgnore is safe if two saves happen at the same time).
                    InventoryStock::insertOrIgnore([
                        'inventory_item_id' => $item->id,
                        'location_id' => $locationId,
                        'quantity_on_hand' => 0,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }

                InventoryStock::where('inventory_item_id', $item->id)
                    ->where('location_id', $locationId)
                    ->update(['reorder_level' => $level, 'updated_at' => now()]);
            }
        });

        return back()->with('success', "Reorder levels for '{$item->name}' were saved.");
    }

    /** Human-readable labels for item types. */
    public static function typeLabels(): array
    {
        return [
            InventoryItem::TYPE_INGREDIENT => 'Ingredient',
            InventoryItem::TYPE_IN_PREPARATION => 'In Preparation',
            InventoryItem::TYPE_FINISHED_PRODUCT => 'Finished Product',
        ];
    }

    private function formOptions(): array
    {
        return [
            'categories' => InventoryCategory::orderBy('name')->get(),
            'types' => self::typeLabels(),
        ];
    }
}

<?php

namespace Tests\Feature;

use App\Models\ImportedPosSale;
use App\Models\InventoryCategory;
use App\Models\InventoryItem;
use App\Models\InventoryTransaction;
use App\Models\Location;
use App\Models\Product;
use App\Models\Role;
use App\Models\SalesImportBatch;
use App\Models\StockCount;
use App\Models\StockTransfer;
use App\Models\User;
use App\Services\InventoryService;
use App\Services\KpiService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Dashboard KPIs (decisions OQ8 = B, OQ9 = A). All items, products and sales here are TEST DATA.
 */
class KpiTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private Location $commissary;
    private Location $branch;
    private Location $otherBranch;
    private InventoryItem $item;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);

        $this->admin = User::where('username', 'admin')->first();
        $this->commissary = Location::where('type', Location::TYPE_COMMISSARY)->first();
        [$this->branch, $this->otherBranch] = Location::where('type', Location::TYPE_BRANCH)->orderBy('id')->take(2)->get()->all();

        $this->item = InventoryItem::create([
            'inventory_category_id' => InventoryCategory::first()->id, 'item_code' => 'TEST-FLOUR',
            'name' => 'TEST Flour', 'item_type' => InventoryItem::TYPE_INGREDIENT, 'unit_of_measure' => 'kg', 'reorder_level' => 2,
        ]);
    }

    private function userWithRole(string $slug, ?Location $location): User
    {
        $user = User::factory()->create(['location_id' => $location?->id]);
        $user->syncRoleAssignments([Role::where('slug', $slug)->value('id')]);

        return $user->fresh();
    }

    private function kpis(): KpiService
    {
        return app(KpiService::class);
    }

    /** One SAMPLE sale line in its own import batch for that location. */
    private function sale(Location $location, string $receipt, string $at, string $net, ?Product $product = null): void
    {
        $batch = SalesImportBatch::firstOrCreate(
            ['location_id' => $location->id, 'file_name' => "TEST {$location->id}.csv"],
            ['imported_by' => $this->admin->id, 'period_start' => '2026-01-01', 'period_end' => '2026-12-31', 'total_records' => 1, 'status' => 'completed'],
        );

        ImportedPosSale::create([
            'sales_import_batch_id' => $batch->id, 'product_id' => $product?->id,
            'pos_product_name' => $product?->pos_product_name ?? 'TEST Unmatched', 'pos_receipt_no' => $receipt,
            'sale_datetime' => $at, 'quantity_sold' => 1, 'unit_price' => $net, 'discount_amount' => 0, 'net_amount' => $net,
        ]);
    }

    // ================= Who sees what =================

    public function test_admin_sees_sales_and_inventory_kpis(): void
    {
        $this->actingAs($this->admin)->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Key Performance Indicators')
            ->assertSee('Net Sales')
            ->assertSee('Count Accuracy')
            ->assertSee('Production Output');
    }

    public function test_branch_manager_sees_own_branch_inventory_kpis_without_pesos(): void
    {
        $manager = $this->userWithRole(Role::BRANCH_MANAGER, $this->branch);
        $this->sale($this->branch, 'R1', now()->subDay()->format('Y-m-d 10:00:00'), '999.00');

        $this->actingAs($manager)->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Count Accuracy')
            ->assertSee('Transfer Shortage Rate')
            ->assertDontSee('Net Sales')
            ->assertDontSee('999.00')
            ->assertDontSee('Production Output');

        // Their own branch is fine; another branch is refused on the server.
        $this->actingAs($manager)->get(route('dashboard', ['kpi_location' => $this->branch->id]))->assertOk();
        $this->actingAs($manager)->get(route('dashboard', ['kpi_location' => $this->otherBranch->id]))->assertForbidden();
    }

    public function test_staff_see_no_kpis(): void
    {
        foreach ([[Role::BRANCH_STAFF, $this->branch], [Role::COMMISSARY_STAFF, $this->commissary]] as [$slug, $location]) {
            $this->actingAs($this->userWithRole($slug, $location))->get(route('dashboard'))
                ->assertOk()
                ->assertDontSee('Key Performance Indicators');
        }
    }

    public function test_invalid_period_is_rejected(): void
    {
        $this->actingAs($this->admin)->get(route('dashboard', ['period' => 5]))->assertSessionHasErrors('period');
    }

    // ================= Inventory KPIs =================

    public function test_count_accuracy_leaves_out_opening_balances(): void
    {
        $inventory = app(InventoryService::class);
        $other = InventoryItem::create([
            'inventory_category_id' => InventoryCategory::first()->id, 'item_code' => 'TEST-SUGAR',
            'name' => 'TEST Sugar', 'item_type' => InventoryItem::TYPE_INGREDIENT, 'unit_of_measure' => 'kg',
        ]);

        $count = function (array $counted) use ($inventory) {
            $count = StockCount::create(['location_id' => $this->branch->id, 'counted_by' => $this->admin->id,
                'count_date' => today(), 'status' => StockCount::STATUS_DRAFT]);
            foreach ($counted as [$item, $qty]) {
                $out = $inventory->adjustToCount($item, $this->branch, $qty, $this->admin, $count->id);
                $count->details()->create(['inventory_item_id' => $item->id, 'counted_quantity' => $qty,
                    'system_quantity' => $out['system'], 'variance' => $out['variance']]);
            }
            $count->update(['status' => StockCount::STATUS_COMPLETED, 'completed_at' => now()]);
        };

        $count([[$this->item, '10'], [$other, '5']]); // opening balances: not mistakes
        $this->assertNull($this->kpis()->inventory([$this->branch->id], today(), today())['count_accuracy']['percent']);

        $count([[$this->item, '10'], [$other, '4']]); // flour matches, sugar is 1 short
        $accuracy = $this->kpis()->inventory([$this->branch->id], today(), today())['count_accuracy'];
        $this->assertSame(['lines' => 2, 'matched' => 1, 'percent' => 50.0], $accuracy);
    }

    public function test_stock_losses_count_damage_and_count_shortages_only(): void
    {
        $inventory = app(InventoryService::class);
        $inventory->record($this->item, $this->branch, InventoryTransaction::RECEIVED, '10', $this->admin);
        $inventory->record($this->item, $this->branch, InventoryTransaction::DAMAGED, '1', $this->admin);
        $inventory->record($this->item, $this->branch, InventoryTransaction::COUNT_ADJUSTMENT, '-2', $this->admin);
        $inventory->record($this->item, $this->branch, InventoryTransaction::COUNT_ADJUSTMENT, '3', $this->admin); // a gain, not a loss
        $inventory->record($this->item, $this->otherBranch, InventoryTransaction::RECEIVED, '5', $this->admin);
        $inventory->record($this->item, $this->otherBranch, InventoryTransaction::DAMAGED, '1', $this->admin); // other branch

        $losses = $this->kpis()->inventory([$this->branch->id], today(), today())['losses'];

        $this->assertSame(['records' => 2, 'damaged' => 1, 'count_shortages' => 1, 'items' => 1], $losses);
    }

    public function test_transfer_shortage_rate_and_delivery_time(): void
    {
        $make = function (string $ref, string $released, string $received, array $lines) {
            $transfer = StockTransfer::create([
                'reference_no' => $ref, 'source_location_id' => $this->commissary->id, 'destination_location_id' => $this->branch->id,
                'prepared_by' => $this->admin->id, 'transfer_date' => today(), 'status' => StockTransfer::STATUS_RECEIVED,
                'released_at' => $released, 'received_at' => $received,
            ]);
            foreach ($lines as $i => [$sent, $got]) {
                $item = $i === 0 ? $this->item : InventoryItem::create([
                    'inventory_category_id' => InventoryCategory::first()->id, 'item_code' => "TEST-{$ref}-{$i}",
                    'name' => "TEST {$ref} {$i}", 'item_type' => InventoryItem::TYPE_INGREDIENT, 'unit_of_measure' => 'kg',
                ]);
                $transfer->details()->create(['inventory_item_id' => $item->id, 'quantity_sent' => $sent, 'quantity_received' => $got]);
            }
        };

        $day = today()->format('Y-m-d');
        $make('TEST-TR-1', "$day 08:00:00", "$day 10:00:00", [['10', '10'], ['5', '4']]); // 2 hours, 1 short line
        $make('TEST-TR-2', "$day 08:00:00", "$day 12:00:00", [['3', '3']]);              // 4 hours

        $transfers = $this->kpis()->inventory([$this->branch->id], today(), today())['transfers'];

        $this->assertSame(2, $transfers['received']);
        $this->assertSame(3, $transfers['lines']);
        $this->assertSame(1, $transfers['short_lines']);
        $this->assertSame(33.3, $transfers['shortage_percent']);
        $this->assertSame(3.0, $transfers['avg_hours']);

        // The other branch had no transfers.
        $this->assertNull($this->kpis()->inventory([$this->otherBranch->id], today(), today())['transfers']['shortage_percent']);
    }

    // ================= Sales KPIs =================

    public function test_sales_kpis_count_receipts_per_branch_and_compare_periods(): void
    {
        $latte = Product::create(['pos_product_name' => 'TEST Latte', 'selling_price' => 100]);
        $bilao = Product::create(['pos_product_name' => 'TEST Bilao', 'selling_price' => 500]);
        $d = fn (int $daysAgo) => today()->subDays($daysAgo)->format('Y-m-d 10:00:00');

        // Current 7 days: receipt R1 has two lines; R1 at the other branch is a DIFFERENT receipt.
        $this->sale($this->branch, 'R1', $d(1), '100.00', $latte);
        $this->sale($this->branch, 'R1', $d(1), '500.00', $bilao);
        $this->sale($this->otherBranch, 'R1', $d(2), '100.00', $latte);
        // Previous 7 days (days 7-13 ago)
        $this->sale($this->branch, 'R0', $d(8), '350.00', $latte);
        // Outside both periods
        $this->sale($this->branch, 'R9', $d(30), '9999.00', $latte);

        $sales = $this->kpis()->sales([$this->branch->id, $this->otherBranch->id], today()->subDays(6), today());

        $this->assertSame(700.0, $sales['net']);
        $this->assertSame(2, $sales['receipts']);
        $this->assertSame(350.0, $sales['average']);
        $this->assertSame(350.0, $sales['previous_net']);
        $this->assertSame(100.0, $sales['net_change_percent']);
        $this->assertSame('TEST Bilao', $sales['top_product']['name']);
        $this->assertCount(2, $sales['per_branch']);

        // Daily trend: days outside the imported range are empty (null), not a false 0.
        $daily = $this->kpis()->dailySales([$this->branch->id], today()->subDays(9), today());
        $this->assertCount(10, $daily['days']);
        $this->assertSame([null, 350.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 600.0, null], $daily['series'][0]['data']);

        // Branch filter on the Dashboard: only that branch's sales.
        $this->actingAs($this->admin)->get(route('dashboard', ['kpi_location' => $this->otherBranch->id, 'period' => 7]))
            ->assertOk()
            ->assertSee('₱100.00')
            ->assertDontSee('₱700.00');
    }

    // ================= Charts (decision OQ10 = A) =================

    public function test_dashboard_charts_follow_the_same_role_rules(): void
    {
        $latte = Product::create(['pos_product_name' => 'TEST Latte', 'selling_price' => 100]);
        $this->sale($this->branch, 'R1', now()->subDay()->format('Y-m-d 10:00:00'), '100.00', $latte);
        app(InventoryService::class)->record($this->item, $this->branch, InventoryTransaction::RECEIVED, '5', $this->admin);

        $this->actingAs($this->admin)->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Daily Net Sales per Branch')
            ->assertSee('Stock Movements per Location')
            ->assertSee('data-chart=', false);

        // Branch Manager: the stock movement chart for their branch, never the sales chart.
        $manager = $this->userWithRole(Role::BRANCH_MANAGER, $this->branch);
        $this->actingAs($manager)->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Stock Movements per Location')
            ->assertDontSee('Daily Net Sales per Branch');
    }

    public function test_movements_are_counted_in_and_out_per_location(): void
    {
        $inventory = app(InventoryService::class);
        $inventory->record($this->item, $this->branch, InventoryTransaction::RECEIVED, '10', $this->admin);
        $inventory->record($this->item, $this->branch, InventoryTransaction::ISSUED, '2', $this->admin);
        $inventory->record($this->item, $this->branch, InventoryTransaction::DAMAGED, '1', $this->admin);
        $inventory->record($this->item, $this->branch, InventoryTransaction::COUNT_ADJUSTMENT, '1', $this->admin);

        $rows = $this->kpis()->movementsPerLocation([$this->branch->id], today(), today());

        $this->assertSame([['location_id' => $this->branch->id, 'name' => $this->branch->name, 'in' => 2, 'out' => 2]], $rows->all());
    }

    public function test_report_pages_show_charts_when_there_is_data(): void
    {
        $day = today()->format('Y-m-d');
        $transfer = StockTransfer::create([
            'reference_no' => 'TEST-TR-9', 'source_location_id' => $this->commissary->id, 'destination_location_id' => $this->branch->id,
            'prepared_by' => $this->admin->id, 'transfer_date' => today(), 'status' => StockTransfer::STATUS_RECEIVED,
            'released_at' => "$day 08:00:00", 'received_at' => "$day 09:00:00",
        ]);
        $transfer->details()->create(['inventory_item_id' => $this->item->id, 'quantity_sent' => 5, 'quantity_received' => 4]);

        $range = ['from' => today()->toDateString(), 'to' => today()->toDateString()];

        $this->actingAs($this->admin)->get(route('reports.transfers', $range))
            ->assertOk()->assertSee('Transfers per Branch by Status');
        $this->actingAs($this->admin)->get(route('reports.discrepancies', $range))
            ->assertOk()->assertSee('Discrepancies per Location');

        // No data in the range: no empty chart.
        $old = ['from' => '2026-01-01', 'to' => '2026-01-02'];
        $this->actingAs($this->admin)->get(route('reports.transfers', $old))
            ->assertOk()->assertDontSee('Transfers per Branch by Status');
    }
}

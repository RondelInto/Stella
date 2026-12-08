<?php

namespace Tests\Feature;

use App\Models\InventoryCategory;
use App\Models\InventoryItem;
use App\Models\InventoryStock;
use App\Models\Location;
use App\Models\Role;
use App\Models\User;
use App\Services\InventoryService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Decision OQ3 = C (2026-12-09): each location can have its own reorder level;
 * empty means "use the item's default". All items and numbers here are TEST DATA.
 */
class ReorderLevelTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private InventoryItem $item;
    private Location $commissary;
    private Location $branch;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);

        $this->admin = User::where('username', 'admin')->first();
        $this->commissary = Location::where('type', Location::TYPE_COMMISSARY)->first();
        $this->branch = Location::where('type', Location::TYPE_BRANCH)->orderBy('id')->first();

        $this->item = InventoryItem::create([
            'inventory_category_id' => InventoryCategory::first()->id,
            'item_code' => 'TEST-RICE',
            'name' => 'TEST White Rice',
            'item_type' => InventoryItem::TYPE_INGREDIENT,
            'unit_of_measure' => 'kg',
            'reorder_level' => 6,
        ]);

        // 15 kg at both locations
        foreach ([$this->commissary, $this->branch] as $location) {
            app(InventoryService::class)->record($this->item, $location, 'received', '15', $this->admin, remarks: 'TEST');
        }
    }

    private function saveLevels(User $user, array $levels)
    {
        return $this->actingAs($user)->put(route('inventory-items.reorder-levels', $this->item), ['levels' => $levels]);
    }

    private function lowAt(Location $location): bool
    {
        return InventoryItem::whereKey($this->item->id)->lowStockAt($location->id)->exists();
    }

    public function test_default_level_applies_when_a_location_has_none(): void
    {
        // 15 kg > default 6 kg at both
        $this->assertFalse($this->lowAt($this->commissary));
        $this->assertFalse($this->lowAt($this->branch));
    }

    public function test_each_location_uses_its_own_level(): void
    {
        $this->saveLevels($this->admin, [$this->commissary->id => '20', $this->branch->id => ''])
            ->assertSessionHas('success');

        // Commissary: 15 <= its own 20 -> low. Branch: no own level -> default 6 -> not low.
        $this->assertTrue($this->lowAt($this->commissary));
        $this->assertFalse($this->lowAt($this->branch));

        $this->assertSame('20.000', InventoryStock::where('location_id', $this->commissary->id)->value('reorder_level'));
        $this->assertNull(InventoryStock::where('location_id', $this->branch->id)->value('reorder_level'));
    }

    public function test_saving_levels_never_changes_quantity_on_hand(): void
    {
        $this->saveLevels($this->admin, [$this->commissary->id => '20']);

        $this->assertSame('15.000', InventoryStock::where('location_id', $this->commissary->id)->value('quantity_on_hand'));
    }

    public function test_clearing_a_level_goes_back_to_the_default(): void
    {
        $this->saveLevels($this->admin, [$this->commissary->id => '20']);
        $this->saveLevels($this->admin, [$this->commissary->id => '']);

        $this->assertNull(InventoryStock::where('location_id', $this->commissary->id)->value('reorder_level'));
        $this->assertFalse($this->lowAt($this->commissary));
    }

    public function test_level_can_be_set_where_the_item_was_never_stocked(): void
    {
        $puan = Location::where('type', Location::TYPE_BRANCH)->orderBy('id')->skip(1)->first();

        $this->saveLevels($this->admin, [$puan->id => '3'])->assertSessionHas('success');

        $row = InventoryStock::where('location_id', $puan->id)->where('inventory_item_id', $this->item->id)->sole();
        $this->assertSame('0.000', $row->quantity_on_hand);
        $this->assertSame('3.000', $row->reorder_level);
        $this->assertTrue($this->lowAt($puan)); // 0 on hand <= 3
    }

    public function test_invalid_levels_are_rejected(): void
    {
        $this->saveLevels($this->admin, [$this->commissary->id => '-1'])->assertSessionHasErrors("levels.{$this->commissary->id}");
        $this->saveLevels($this->admin, [$this->commissary->id => 'abc'])->assertSessionHasErrors("levels.{$this->commissary->id}");

        $this->assertNull(InventoryStock::where('location_id', $this->commissary->id)->value('reorder_level'));
    }

    public function test_only_management_can_set_levels(): void
    {
        $manager = User::factory()->create(['location_id' => $this->branch->id]);
        $manager->syncRoleAssignments([Role::where('slug', Role::BRANCH_MANAGER)->value('id')]);

        $this->saveLevels($manager->fresh(), [$this->branch->id => '1'])->assertForbidden();
        $this->assertNull(InventoryStock::where('location_id', $this->branch->id)->value('reorder_level'));
    }

    public function test_pages_show_the_location_level(): void
    {
        $this->saveLevels($this->admin, [$this->commissary->id => '20']);

        $this->actingAs($this->admin)->get(route('inventory-items.show', $this->item))
            ->assertOk()
            ->assertSee('Reorder Level per Location')
            ->assertSee('Low stock');

        $this->actingAs($this->admin)->get(route('stock-levels.index', ['location' => $this->commissary->id, 'low' => 1]))
            ->assertOk()
            ->assertSee('TEST White Rice');

        $this->actingAs($this->admin)->get(route('stock-levels.index', ['location' => $this->branch->id, 'low' => 1]))
            ->assertOk()
            ->assertDontSee('TEST White Rice');

        $this->actingAs($this->admin)->get(route('dashboard'))->assertOk();
    }
}

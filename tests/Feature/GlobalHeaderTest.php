<?php

namespace Tests\Feature;

use App\Models\InventoryCategory;
use App\Models\InventoryItem;
use App\Models\Location;
use App\Models\Role;
use App\Models\StockTransfer;
use App\Models\User;
use App\Services\InventoryService;
use App\Services\StockTransferService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Global header: breadcrumb, header search and alerts (decision 2026-12-12). All records are TEST DATA.
 * Search and alerts must never show records the user could not open on the record's own page.
 */
class GlobalHeaderTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $commissaryStaff;
    private User $branchStaff;
    private User $otherBranchStaff;
    private Location $commissary;
    private Location $branch;
    private Location $otherBranch;
    private InventoryItem $flour;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);

        $this->admin = User::where('username', 'admin')->first();
        $this->commissary = Location::where('type', Location::TYPE_COMMISSARY)->first();
        [$this->branch, $this->otherBranch] = Location::where('type', Location::TYPE_BRANCH)->orderBy('id')->take(2)->get();

        $this->commissaryStaff = $this->employee(Role::COMMISSARY_STAFF, $this->commissary);
        $this->branchStaff = $this->employee(Role::BRANCH_STAFF, $this->branch);
        $this->otherBranchStaff = $this->employee(Role::BRANCH_STAFF, $this->otherBranch);

        $this->flour = InventoryItem::create([
            'inventory_category_id' => InventoryCategory::first()->id, 'item_code' => 'TEST-F', 'name' => 'TEST Flour',
            'item_type' => InventoryItem::TYPE_INGREDIENT, 'unit_of_measure' => 'kg',
        ]);
        app(InventoryService::class)->record($this->flour, $this->commissary, 'received', '20', $this->admin);
    }

    private function employee(string $roleSlug, Location $location): User
    {
        $user = User::factory()->create(['location_id' => $location->id]);
        $user->syncRoleAssignments([Role::where('slug', $roleSlug)->value('id')]);

        return $user->fresh();
    }

    private function transferTo(Location $destination, bool $release = false): StockTransfer
    {
        $service = app(StockTransferService::class);
        $transfer = $service->create($this->commissaryStaff, $this->commissary, $destination, today()->toDateString(),
            [['inventory_item_id' => $this->flour->id, 'quantity' => '1']], null);

        if ($release) {
            $service->release($transfer, $this->commissaryStaff);
        }

        return $transfer->fresh();
    }

    public function test_header_shows_breadcrumb_with_section_and_list_page(): void
    {
        $transfer = $this->transferTo($this->branch);

        $this->actingAs($this->admin)->get(route('stock-transfers.show', $transfer))
            ->assertOk()
            ->assertSee(config('app.name'))
            ->assertSee('aria-current="page"', false)
            ->assertSeeInOrder(['Inventory', 'Stock Transfers']);

        $this->actingAs($this->admin)->get(route('dashboard'))
            ->assertOk()
            ->assertSee('id="header-search"', false);
    }

    public function test_search_requires_login(): void
    {
        $this->get(route('search', ['q' => 'flour']))->assertRedirect(route('login'));
    }

    public function test_search_finds_items_and_treats_wildcards_as_text(): void
    {
        $this->actingAs($this->branchStaff)->get(route('search', ['q' => 'flour']))
            ->assertOk()->assertSee('TEST Flour');

        $this->actingAs($this->branchStaff)->get(route('search', ['q' => '%%']))
            ->assertOk()->assertDontSee('TEST Flour');
    }

    public function test_search_only_shows_transfers_of_the_users_own_location(): void
    {
        $mine = $this->transferTo($this->branch);
        $theirs = $this->transferTo($this->otherBranch);

        $this->actingAs($this->branchStaff)->get(route('search', ['q' => 'TR-']))
            ->assertOk()
            ->assertSee($mine->reference_no)
            ->assertDontSee($theirs->reference_no);

        $this->actingAs($this->admin)->get(route('search', ['q' => 'TR-']))
            ->assertOk()
            ->assertSee($mine->reference_no)
            ->assertSee($theirs->reference_no);
    }

    public function test_search_hides_groups_the_role_cannot_open(): void
    {
        // Branch staff cannot manage employees, so no employee results even for an exact username.
        $this->actingAs($this->branchStaff)->get(route('search', ['q' => 'admin']))
            ->assertOk()
            ->assertDontSee(route('users.edit', $this->admin), false);

        $this->actingAs($this->admin)->get(route('search', ['q' => 'admin']))
            ->assertOk()
            ->assertSee(route('users.edit', $this->admin), false);
    }

    public function test_alerts_list_transfers_to_receive_only_for_the_destination_branch(): void
    {
        $this->transferTo($this->branch, release: true);

        $this->actingAs($this->branchStaff)->get(route('dashboard'))
            ->assertOk()->assertSee('1 transfer to receive');

        $this->actingAs($this->otherBranchStaff)->get(route('dashboard'))
            ->assertOk()->assertDontSee('transfer to receive');
    }

    public function test_alerts_list_pending_transfers_for_the_commissary_and_clear_when_released(): void
    {
        $transfer = $this->transferTo($this->branch);

        $this->actingAs($this->commissaryStaff)->get(route('dashboard'))
            ->assertOk()->assertSee('1 transfer waiting to be released');

        app(StockTransferService::class)->release($transfer, $this->commissaryStaff);

        $this->actingAs($this->commissaryStaff)->get(route('dashboard'))
            ->assertOk()->assertDontSee('waiting to be released');
    }
}

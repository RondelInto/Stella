<?php

namespace Tests\Feature;

use App\Models\Location;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Problems & Solutions page (decision OQ7).
 */
class SystemOverviewTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_management_sees_every_chapter_1_problem_and_objective(): void
    {
        $admin = User::where('username', 'admin')->first();

        $this->actingAs($admin)->get(route('system-overview'))
            ->assertOk()
            ->assertSee('Difficulty in Tracing Inventory Movements and Stock Discrepancies')
            ->assertSee('Challenges in Estimating Food Production Quantities')
            ->assertSee('Inconsistency in Work Procedures During Staff Transitions')
            ->assertSee('centralized reporting features', false)
            ->assertSee('4 locations');

        $this->actingAs($admin)->get(route('dashboard'))->assertSee('Problems &amp; Solutions', false);
    }

    public function test_other_roles_cannot_open_it(): void
    {
        $branch = Location::where('type', Location::TYPE_BRANCH)->first();

        foreach ([Role::BRANCH_MANAGER, Role::BRANCH_STAFF, Role::COMMISSARY_STAFF] as $slug) {
            $user = User::factory()->create(['location_id' => $branch->id]);
            $user->syncRoleAssignments([Role::where('slug', $slug)->value('id')]);

            $this->actingAs($user->fresh())->get(route('system-overview'))->assertForbidden();
            $this->actingAs($user->fresh())->get(route('dashboard'))->assertDontSee('Problems &amp; Solutions', false);
        }
    }
}

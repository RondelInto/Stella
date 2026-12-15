<?php

namespace Tests\Feature;

use App\Models\Location;
use App\Models\Role;
use App\Models\SopRecord;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\SystemGuideSopSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The "how to use the system" guides in the SOP Library (SystemGuideSopSeeder). */
class SystemGuideSopTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->seed(SystemGuideSopSeeder::class);
    }

    private function employee(string $roleSlug, string $locationType): User
    {
        $user = User::factory()->create(['location_id' => Location::where('type', $locationType)->value('id')]);
        $user->syncRoleAssignments([Role::where('slug', $roleSlug)->value('id')]);

        return $user->fresh();
    }

    private function visibleCodes(User $user): array
    {
        return SopRecord::visibleTo($user)->where('sop_code', 'like', 'GUIDE-%')->orderBy('sop_code')->pluck('sop_code')->all();
    }

    public function test_each_role_sees_only_the_guides_for_its_modules(): void
    {
        $this->assertSame(16, SopRecord::where('sop_code', 'like', 'GUIDE-%')->where('status', SopRecord::STATUS_ACTIVE)->count());

        $this->assertSame(['GUIDE-01', 'GUIDE-02', 'GUIDE-03', 'GUIDE-04', 'GUIDE-05', 'GUIDE-07', 'GUIDE-16'],
            $this->visibleCodes($this->employee(Role::BRANCH_STAFF, Location::TYPE_BRANCH)));
        $this->assertSame(['GUIDE-01', 'GUIDE-02', 'GUIDE-03', 'GUIDE-04', 'GUIDE-05', 'GUIDE-07', 'GUIDE-09', 'GUIDE-12', 'GUIDE-16'],
            $this->visibleCodes($this->employee(Role::BRANCH_MANAGER, Location::TYPE_BRANCH)));
        $this->assertSame(['GUIDE-01', 'GUIDE-02', 'GUIDE-03', 'GUIDE-04', 'GUIDE-05', 'GUIDE-06', 'GUIDE-08', 'GUIDE-09', 'GUIDE-16'],
            $this->visibleCodes($this->employee(Role::COMMISSARY_STAFF, Location::TYPE_COMMISSARY)));
    }

    public function test_staff_can_open_their_guide_but_not_another_roles_guide(): void
    {
        $staff = $this->employee(Role::BRANCH_STAFF, Location::TYPE_BRANCH);
        $receiving = SopRecord::where('sop_code', 'GUIDE-07')->first();
        $releasing = SopRecord::where('sop_code', 'GUIDE-06')->first();

        $this->actingAs($staff)->get(route('sops.index'))->assertOk()->assertSee('GUIDE-07')->assertDontSee('GUIDE-06');
        $this->actingAs($staff)->get(route('sops.show', $receiving))->assertOk()->assertSee('Confirm Receipt');
        $this->actingAs($staff)->get(route('sops.show', $releasing))->assertForbidden();
    }

    public function test_side_panel_lists_and_opens_only_the_users_procedures(): void
    {
        $staff = $this->employee(Role::BRANCH_STAFF, Location::TYPE_BRANCH);
        $receiving = SopRecord::where('sop_code', 'GUIDE-07')->first();
        $releasing = SopRecord::where('sop_code', 'GUIDE-06')->first();
        $draft = SopRecord::where('status', SopRecord::STATUS_DRAFT)->first(); // the owner's SOPs are drafts

        // Every page has the Procedures button and the panel.
        $this->actingAs($staff)->get(route('dashboard'))->assertOk()
            ->assertSee('data-bs-target="#sopPanel"', false)->assertSee('id="sopPanel"', false);

        $list = $this->actingAs($staff)->get(route('sops.panel'))->assertOk();
        $list->assertSee('GUIDE-07')->assertDontSee('GUIDE-06');
        if ($draft) {
            $list->assertDontSee($draft->sop_code);
            $this->actingAs($staff)->get(route('sops.panel.show', $draft))->assertForbidden();
        }

        $this->actingAs($staff)->get(route('sops.panel.show', $receiving))->assertOk()
            ->assertSee('Confirm Receipt')->assertDontSee('<html', false); // a fragment, not a full page
        $this->actingAs($staff)->get(route('sops.panel.show', $releasing))->assertForbidden();

        // Guests are sent to the login page.
        auth()->logout();
        $this->get(route('sops.panel'))->assertRedirect(route('login'));
    }

    public function test_running_the_seeder_again_keeps_managements_edits(): void
    {
        SopRecord::where('sop_code', 'GUIDE-03')->update(['title' => 'Edited by Management']);

        $this->seed(SystemGuideSopSeeder::class);

        $this->assertSame(16, SopRecord::where('sop_code', 'like', 'GUIDE-%')->count());
        $this->assertSame('Edited by Management', SopRecord::where('sop_code', 'GUIDE-03')->value('title'));
    }
}

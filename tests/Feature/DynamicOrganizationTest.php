<?php

namespace Tests\Feature;

use App\Actions\Rkap\ReviewRkapSubmissionAction;
use App\Enums\SubmissionStatus;
use App\Models\OrganizationLevel;
use App\Models\OrganizationUnit;
use App\Models\RkapPeriod;
use App\Models\RkapSubmission;
use App\Models\User;
use App\Queries\Rkap\RkapOrgFilterScope;
use App\Services\OrgTreeService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class DynamicOrganizationTest extends TestCase
{
    use DatabaseTransactions;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['rkap.create', 'rkap.show', 'rkap.review', 'settings.show'] as $p) {
            Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']);
        }

        $adminRole = Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        $adminRole->givePermissionTo(['rkap.create', 'rkap.show', 'rkap.review', 'settings.show']);

        $this->admin = User::factory()->create([
            'password' => Hash::make('Password123!'),
            'must_change_password' => false,
        ]);
        $this->admin->assignRole($adminRole);
    }

    public function test_admin_can_add_insert_and_delete_empty_organization_levels(): void
    {
        $this->actingAs($this->admin);

        // Initial 3 levels exist from migration
        $this->assertGreaterThanOrEqual(3, OrganizationLevel::count());

        $this->get('/settings/organization/levels')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Settings/Organization')
                ->where('tab', 'levels')
                ->has('levels')
            );

        // Insert a 4th level at depth 2 ("Divisi"), shifting existing depth >= 2 down
        $this->post('/settings/organization/levels', [
            'name' => 'Divisi',
            'name_en' => 'Division',
            'depth' => 2,
            'can_submit_rkap' => false,
            'requires_approval' => true,
            'approval_role_name' => 'direksi',
            'is_summary_level' => false,
            'is_active' => true,
        ])->assertRedirect();

        $divisi = OrganizationLevel::where('name', 'Divisi')->firstOrFail();
        $this->assertEquals(2, $divisi->depth);

        // Delete empty Divisi level -> re-sequences depths back cleanly
        $this->delete("/settings/organization/levels/{$divisi->id}")->assertRedirect();
        $this->assertDatabaseMissing('organization_levels', ['id' => $divisi->id]);

        // Deleting a level that has units must fail validation
        $lvl1 = OrganizationLevel::where('depth', 1)->firstOrFail();
        $this->post('/settings/organization/units', [
            'organization_level_id' => $lvl1->id,
            'code' => 'UNIT-L1-TEST',
            'name' => 'Direktorat Test',
            'is_active' => true,
        ])->assertRedirect();

        $this->delete("/settings/organization/levels/{$lvl1->id}")
            ->assertSessionHasErrors('level');
    }

    public function test_n_level_tree_scoping_and_dynamic_approval_pipeline(): void
    {
        $this->actingAs($this->admin);

        // Create clean 4th level at bottom (depth 4)
        $this->post('/settings/organization/levels', [
            'name' => 'Seksi',
            'name_en' => 'Section',
            'can_submit_rkap' => true,
            'requires_approval' => false,
            'is_active' => true,
        ])->assertRedirect();

        $lvl1 = OrganizationLevel::where('depth', 1)->firstOrFail();
        $lvl2 = OrganizationLevel::where('depth', 2)->firstOrFail();
        $lvl3 = OrganizationLevel::where('depth', 3)->firstOrFail();
        $lvl4 = OrganizationLevel::where('depth', 4)->firstOrFail();

        $u1 = OrgTreeService::saveUnit(null, ['organization_level_id' => $lvl1->id, 'code' => 'NL-D1', 'name' => 'Dir N1']);
        $u2 = OrgTreeService::saveUnit(null, ['organization_level_id' => $lvl2->id, 'parent_id' => $u1->id, 'code' => 'NL-D2', 'name' => 'Dept N2']);
        $u3 = OrgTreeService::saveUnit(null, ['organization_level_id' => $lvl3->id, 'parent_id' => $u2->id, 'code' => 'NL-D3', 'name' => 'Biro N3']);
        $u4 = OrgTreeService::saveUnit(null, ['organization_level_id' => $lvl4->id, 'parent_id' => $u3->id, 'code' => 'NL-D4', 'name' => 'Seksi N4']);

        $this->assertEquals("/{$u1->id}/{$u2->id}/{$u3->id}/{$u4->id}/", $u4->path);
        $this->assertEquals([$u1->id, $u2->id, $u3->id, $u4->id], $u1->subtreeIds());

        // Assign user at depth 4 (non-legacy level!) and another reviewer at depth 2
        $kadeptRole = Role::firstOrCreate(['name' => 'kepala_departemen', 'guard_name' => 'web']);
        $direksiRole = Role::firstOrCreate(['name' => 'direksi', 'guard_name' => 'web']);
        $verifRole = Role::firstOrCreate(['name' => 'verifikator', 'guard_name' => 'web']);

        $submitter = User::factory()->create(['organization_unit_id' => $u4->id, 'must_change_password' => false]);
        $reviewerL2 = User::factory()->create(['organization_unit_id' => $u2->id, 'must_change_password' => false]);
        $reviewerL2->assignRole($kadeptRole);
        $reviewerL1 = User::factory()->create(['organization_unit_id' => $u1->id, 'must_change_password' => false]);
        $reviewerL1->assignRole($direksiRole);
        $verifikator = User::factory()->create(['must_change_password' => false]);
        $verifikator->assignRole($verifRole);

        // Verify dynamic filter options cover 4 levels
        $filterLevels = RkapOrgFilterScope::dynamicFilterOptions($this->admin, [1 => $u1->id, 2 => $u2->id, 3 => $u3->id]);
        $this->assertCount(4, $filterLevels);
        $this->assertEquals([$u4->id], RkapOrgFilterScope::targetUnitIds($this->admin, [1 => $u1->id, 2 => $u2->id, 3 => $u3->id, 4 => $u4->id]));

        // Create period & submission at depth 4
        $period = RkapPeriod::create([
            'year' => 2099,
            'title' => 'RKAP Uji N-Level 2099',
            'status' => 'open',
        ]);

        $submission = RkapSubmission::create([
            'rkap_period_id' => $period->id,
            'organization_unit_id' => $u4->id,
            'created_by' => $submitter->id,
            'status' => SubmissionStatus::Draft->value,
        ]);

        $this->assertTrue($submission->canBeEditedBy($submitter));

        $submission->submit();
        $submission->refresh();

        // Pipeline has depth 2 (kepala_departemen) -> depth 1 (direksi) -> verifikator -> pdir
        $this->assertEquals(4, $submission->steps()->count());
        $this->assertTrue($submission->canBeReviewedBy($reviewerL2));
        $this->assertFalse($submission->canBeReviewedBy($reviewerL1));

        $reviewAction = app(ReviewRkapSubmissionAction::class);

        // Step 1: Level 2 approves -> advances to Level 1 (dir_review)
        $reviewAction->approve($reviewerL2, $submission, 'OK L2');
        $submission->refresh();
        $this->assertEquals(SubmissionStatus::DirReview->value, $submission->status);
        $this->assertTrue($submission->canBeReviewedBy($reviewerL1));

        // Step 2: Level 1 approves -> advances to Verifikator (final_review)
        $reviewAction->approve($reviewerL1, $submission, 'OK L1');
        $submission->refresh();
        $this->assertEquals(SubmissionStatus::FinalReview->value, $submission->status);
        $this->assertTrue($submission->canBeReviewedBy($verifikator));
    }
}

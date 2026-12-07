<?php

namespace Tests\Feature;

use App\Helpers\OrgLabelHelper;
use App\Models\Setting;
use App\Models\User;
use App\Services\NavigationService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class OrganizationLabelSettingsTest extends TestCase
{
    use DatabaseTransactions;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $perm = Permission::firstOrCreate(['name' => 'analytics.summary.dept', 'guard_name' => 'web']);
        $role = Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        $role->givePermissionTo($perm);

        $this->admin = User::factory()->create([
            'password' => Hash::make('Password123!'),
            'must_change_password' => false,
        ]);
        $this->admin->assignRole($role);
    }

    public function test_admin_can_update_and_reset_organization_labels(): void
    {
        $this->actingAs($this->admin);

        // Default falls back to config('rkap.org_labels')
        $this->assertFalse(OrgLabelHelper::isCustom());
        $this->assertEquals(config('rkap.org_labels.level_1', 'Direktorat'), OrgLabelHelper::level1());
        $this->assertEquals(config('rkap.org_labels.level_2', 'Departemen'), OrgLabelHelper::level2());
        $this->assertEquals(config('rkap.org_labels.level_3', 'Biro'), OrgLabelHelper::level3());

        // Update labels via settings endpoint
        $this->put('/settings/organization/labels', [
            'level_1' => 'Divisi',
            'level_2' => 'Bagian',
            'level_3' => 'Sub Bagian',
        ])->assertRedirect();

        $this->assertTrue(OrgLabelHelper::isCustom());
        $this->assertEquals('Divisi', Setting::get(OrgLabelHelper::KEY_LEVEL_1));
        $this->assertEquals('Bagian', Setting::get(OrgLabelHelper::KEY_LEVEL_2));
        $this->assertEquals('Sub Bagian', Setting::get(OrgLabelHelper::KEY_LEVEL_3));

        // Shared Inertia props reflect updated org_labels immediately
        $this->get('/settings/organization/directorates')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Settings/Organization')
                ->where('rkapConfig.org_labels.level_1', 'Divisi')
                ->where('rkapConfig.org_labels.level_2', 'Bagian')
                ->where('rkapConfig.org_labels.level_3', 'Sub Bagian')
                ->where('orgLabelMeta.isCustom', true)
            );

        // Navigation adapts Summary Department label to level_2
        $navJson = json_encode(app(NavigationService::class)->forUser($this->admin));
        $this->assertStringContainsString('Summary Bagian', (string) $navJson);

        // Flash message on organization CRUD uses configured label
        $this->post('/settings/organization/directorates', [
            'code' => 'DIV99',
            'name' => 'Divisi Uji',
            'is_active' => true,
        ])->assertSessionHas('success', fn (string $msg) => str_contains($msg, 'Divisi'));

        // Reset back to .env defaults
        $this->delete('/settings/organization/labels')->assertRedirect();

        $this->assertFalse(OrgLabelHelper::isCustom());
        $this->assertNull(Setting::get(OrgLabelHelper::KEY_LEVEL_1));
        $this->assertEquals(config('rkap.org_labels.level_1', 'Direktorat'), OrgLabelHelper::level1());
    }

    public function test_organization_labels_validation_and_authorization(): void
    {
        $regular = User::factory()->create(['must_change_password' => false]);
        $this->actingAs($regular);

        $this->put('/settings/organization/labels', [
            'level_1' => 'Divisi',
            'level_2' => 'Bagian',
            'level_3' => 'Seksi',
        ])->assertForbidden();

        $this->delete('/settings/organization/labels')->assertForbidden();

        $this->actingAs($this->admin);
        $this->put('/settings/organization/labels', [
            'level_1' => '',
            'level_2' => str_repeat('A', 51),
            'level_3' => 'Seksi',
        ])->assertSessionHasErrors(['level_1', 'level_2']);
    }
}

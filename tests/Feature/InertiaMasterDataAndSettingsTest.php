<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\Bureau;
use App\Models\CashflowGroup;
use App\Models\CdsGroup;
use App\Models\Coa;
use App\Models\CoaCategory;
use App\Models\CoaGroup;
use App\Models\Department;
use App\Models\DifferenceGroup;
use App\Models\Directorate;
use App\Models\ReportGroup;
use App\Models\Satuan;
use App\Models\Setting;
use App\Models\User;
use App\Models\WorkPlan;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class InertiaMasterDataAndSettingsTest extends TestCase
{
    use DatabaseTransactions;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $permissions = [
            'masterdata.workplan.view',
            'masterdata.workplan.manage',
            'masterdata.activity.view',
            'masterdata.activity.manage',
            'masterdata.coa.manage',
            'masterdata.coagroup.manage',
            'masterdata.coaprofitloss.manage',
            'settings.show',
            'settings.satuan.manage',
            'settings.reportgroup.manage',
            'settings.cashflowgroup.manage',
            'settings.differencegroup.manage',
            'settings.cdsgroup.manage',
        ];

        foreach ($permissions as $perm) {
            Permission::firstOrCreate(['name' => $perm, 'guard_name' => 'web']);
        }

        $role = Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        $role->syncPermissions($permissions);

        $this->admin = User::factory()->create([
            'password' => Hash::make('Password123!'),
            'must_change_password' => false,
        ]);
        $this->admin->assignRole($role);
    }

    public function test_master_data_inertia_pages_render_and_mutate(): void
    {
        $this->actingAs($this->admin);

        // 1. Work Plans
        $this->get('/master-data/work-plans')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('MasterData/WorkPlans')->has('workPlans'));

        $this->post('/master-data/work-plans', [
            'code' => 'WP-99901',
            'title' => 'Program Kerja Modernisasi',
        ])->assertRedirect();

        $wp = WorkPlan::where('code', 'WP-99901')->firstOrFail();

        // 2. Activities & COA Mapping
        $this->get('/master-data/activities')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('MasterData/Activities')->has('activities'));

        $this->post('/master-data/activities', [
            'work_plan_id' => $wp->id,
            'code' => 'ACT-99901',
            'title' => 'Kegiatan Uji Coba',
            'description' => 'Deskripsi uji',
        ])->assertRedirect();

        $act = Activity::where('code', 'ACT-99901')->firstOrFail();

        // 3. COA Groups & COAs
        $this->get('/master-data/coa-groups')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('MasterData/CoaGroups'));

        $this->post('/master-data/coa-groups', [
            'code' => 'CG-999',
            'name' => 'Group Beban Uji',
        ])->assertRedirect();

        $cg = CoaGroup::where('code', 'CG-999')->firstOrFail();

        $this->get('/master-data/coas')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('MasterData/Coas')->has('coas'));

        $this->post('/master-data/coas', [
            'code' => '599901',
            'title' => 'Beban Modernisasi IT',
            'coa_group_id' => $cg->id,
            'cf_type' => 'CASH OUT',
        ])->assertRedirect();

        $coa = Coa::where('code', '599901')->firstOrFail();

        // Activity-COA mapping
        $this->get('/master-data/activity-coa-mapping')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('MasterData/ActivityCoaMapping'));

        $this->post("/master-data/activity-coa-mapping/{$act->id}/attach", [
            'coa_ids' => [$coa->id],
        ])->assertRedirect();

        $this->assertTrue($act->coas()->where('coas.id', $coa->id)->exists());

        // Profit & Loss mapping
        $this->get('/master-data/coa-profit-loss-mapping')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('MasterData/CoaProfitLossMapping')->has('stats'));

        $cat = CoaCategory::first();
        if ($cat) {
            $this->patch("/master-data/coa-profit-loss-mapping/{$coa->id}", [
                'coa_category_id' => $cat->id,
            ])->assertRedirect();
            $this->assertEquals($cat->id, $coa->fresh()->coa_category_id);
        }
    }

    public function test_settings_inertia_pages_render_and_mutate(): void
    {
        $this->actingAs($this->admin);

        // User Management tabs
        $this->get('/settings/user-management/users')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Settings/UserManagement')->where('tab', 'users'));

        $this->get('/settings/user-management/roles')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Settings/UserManagement')->where('tab', 'roles'));

        $this->get('/settings/user-management/permissions')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Settings/UserManagement')->where('tab', 'permissions'));

        // Organization tabs & mutations
        $this->get('/settings/organization/directorates')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Settings/Organization')->where('tab', 'directorates'));

        $this->post('/settings/organization/directorates', [
            'code' => 'DIR99',
            'name' => 'Direktorat Uji',
            'is_active' => true,
        ])->assertRedirect();

        $dir = Directorate::where('code', 'DIR99')->firstOrFail();

        $this->post('/settings/organization/departments', [
            'directorate_id' => $dir->id,
            'code' => 'DEPT99',
            'name' => 'Departemen Uji',
            'is_verifier' => false,
            'is_active' => true,
        ])->assertRedirect();

        $dept = Department::where('code', 'DEPT99')->firstOrFail();

        $this->post('/settings/organization/bureaus', [
            'department_id' => $dept->id,
            'code' => 'BIRO99',
            'name' => 'Biro Uji',
            'is_active' => true,
        ])->assertRedirect();

        $this->assertDatabaseHas('bureaus', ['code' => 'BIRO99', 'department_id' => $dept->id]);

        // Satuans
        $this->get('/settings/satuans')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Settings/Satuans'));

        $this->post('/settings/satuans', [
            'name' => 'Lisensi Uji',
            'description' => 'Satuan paket lisensi',
        ])->assertRedirect();

        $this->assertDatabaseHas('satuans', ['name' => 'Lisensi Uji']);

        // Brand settings
        $this->get('/settings/brand')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Settings/Brand')->has('details')->has('logos'));

        $this->post('/settings/brand/details', [
            'company_name' => 'PT Uji Modernisasi',
            'company_short_name' => 'UJI',
            'company_tagline' => 'Tagline Uji',
            'theme_primary' => '#123456',
            'theme_dark' => '#1a1f5e',
            'theme_accent' => '#654321',
        ])->assertRedirect();

        $this->assertEquals('PT Uji Modernisasi', Setting::get('brand_company_name'));

        // Report, Cashflow, Difference, CDS Groups & Data Migration
        $this->get('/settings/report-groups')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Settings/ReportGroups'));

        $this->post('/settings/report-groups', [
            'code' => 'RG-99',
            'type' => 'PL',
            'name' => 'Report Group Uji',
        ])->assertRedirect();

        $this->get('/settings/cashflow-groups')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Settings/CashflowGroups'));

        $this->post('/settings/cashflow-groups', [
            'code' => 'CF-99',
            'name' => 'Cashflow Group Uji',
        ])->assertRedirect();

        $this->get('/settings/difference-groups')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Settings/DifferenceGroups'));

        $this->post('/settings/difference-groups', [
            'code' => 'DG-99',
            'name' => 'Difference Group Uji',
        ])->assertRedirect();

        $this->get('/settings/cds-groups')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Settings/CdsGroups'));

        $this->post('/settings/cds-groups', [
            'code' => 'CDS-99',
            'name' => 'CDS Group Uji',
        ])->assertRedirect();

        $this->get('/settings/data-migration-upload')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Settings/DataMigrationUpload'));

        // Verify navigation slugs mark migrated MasterData & Settings pages as inertia=true
        $this->get('/master-data/work-plans')
            ->assertInertia(fn (Assert $page) => $page
                ->where('navigation', function ($nav) {
                    $json = json_encode($nav);
                    return str_contains($json, '"inertia":true');
                })
            );
    }

    public function test_non_admin_cannot_access_admin_settings(): void
    {
        $regular = User::factory()->create(['must_change_password' => false]);
        $this->actingAs($regular);

        $this->get('/settings/user-management')->assertForbidden();
        $this->get('/settings/organization')->assertForbidden();
        $this->get('/settings/brand')->assertForbidden();
    }
}

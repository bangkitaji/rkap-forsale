<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\RkapPeriod;
use App\Models\Bureau;
use App\Models\Department;
use App\Models\Directorate;
use App\Models\User;
use App\Models\RkapSubmission;
use App\Models\RkapWorkPlan;
use App\Models\RkapBudgetItem;
use App\Models\RkapBudgetItemRealization;
use App\Models\RkapBudgetItemProjection;
use Spatie\Permission\Models\Role;
use Spatie\Permission\Models\Permission;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

class RkapDashboardTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;
    protected User $kabiro1;
    protected User $kabiro2;
    protected RkapPeriod $period;
    protected Bureau $bureau1;
    protected Bureau $bureau2;
    protected RkapSubmission $submission1;
    protected RkapSubmission $submission2;

    protected function setUp(): void
    {
        parent::setUp();

        // 1. Roles & Permissions setup
        Role::firstOrCreate(['name' => 'admin']);
        
        $roleKabiro = Role::firstOrCreate(['name' => 'kepala_biro']);
        $roleKabiro->givePermissionTo(Permission::firstOrCreate(['name' => 'rkap.show', 'guard_name' => 'web']));

        $this->admin = User::create([
            'name' => 'Admin User',
            'email' => 'admin@example.com',
            'password' => bcrypt('password'),
        ]);
        $this->admin->assignRole('admin');

        // 2. Setup active Period
        $this->period = RkapPeriod::create([
            'year' => (int) date('Y'),
            'title' => 'RKAP ' . date('Y'),
            'status' => 'finalized',
            'submission_start' => now()->subDay(),
            'submission_end' => now()->addDay(),
        ]);

        // 3. Organization Setup
        $directorate = Directorate::create(['code' => 'D1', 'name' => 'Dir 1']);
        $department = Department::create(['directorate_id' => $directorate->id, 'code' => 'DP1', 'name' => 'Dept 1']);
        
        $this->bureau1 = Bureau::create(['department_id' => $department->id, 'code' => 'B1', 'name' => 'Bur 1']);
        $this->bureau2 = Bureau::create(['department_id' => $department->id, 'code' => 'B2', 'name' => 'Bur 2']);

        $this->kabiro1 = User::create([
            'name' => 'Kabiro 1',
            'email' => 'kabiro1@example.com',
            'password' => bcrypt('password'),
            'bureau_id' => $this->bureau1->id,
        ]);
        $this->kabiro1->assignRole($roleKabiro);

        $this->kabiro2 = User::create([
            'name' => 'Kabiro 2',
            'email' => 'kabiro2@example.com',
            'password' => bcrypt('password'),
            'bureau_id' => $this->bureau2->id,
        ]);
        $this->kabiro2->assignRole($roleKabiro);

        // 4. Submissions & Budgets
        $this->submission1 = RkapSubmission::create([
            'rkap_period_id' => $this->period->id,
            'bureau_id' => $this->bureau1->id,
            'created_by' => $this->kabiro1->id,
            'status' => 'approved',
            'total_budget' => 60000,
        ]);

        $this->submission2 = RkapSubmission::create([
            'rkap_period_id' => $this->period->id,
            'bureau_id' => $this->bureau2->id,
            'created_by' => $this->kabiro2->id,
            'status' => 'approved',
            'total_budget' => 40000,
        ]);

        // Mock work plans and items
        $wp1 = RkapWorkPlan::create([
            'rkap_submission_id' => $this->submission1->id,
            'program_code' => 'WP1',
            'program_name' => 'WP1',
        ]);
        $bi1 = RkapBudgetItem::create([
            'rkap_work_plan_id' => $wp1->id,
            'account_code' => '521111',
            'description' => 'Item 1',
            'quantity' => 1,
            'unit_price' => 60000,
            'projection' => 50000,
        ]);

        $wp2 = RkapWorkPlan::create([
            'rkap_submission_id' => $this->submission2->id,
            'program_code' => 'WP2',
            'program_name' => 'WP2',
        ]);
        $bi2 = RkapBudgetItem::create([
            'rkap_work_plan_id' => $wp2->id,
            'account_code' => '522222',
            'description' => 'Item 2',
            'quantity' => 1,
            'unit_price' => 40000,
            'projection' => 38000,
        ]);

        // Add Realization & Projection for Bureau 1
        RkapBudgetItemRealization::create([
            'rkap_budget_item_id' => $bi1->id,
            'rkap_period_id' => $this->period->id,
            'month' => 3,
            'amount' => 15000,
            'uploaded_by' => $this->admin->id,
            'uploaded_at' => now(),
        ]);
        RkapBudgetItemProjection::create([
            'rkap_budget_item_id' => $bi1->id,
            'rkap_period_id' => $this->period->id,
            'month' => 12,
            'amount' => 50000,
            'inputted_by' => $this->kabiro1->id,
        ]);

        // Add Realization & Projection for Bureau 2
        RkapBudgetItemRealization::create([
            'rkap_budget_item_id' => $bi2->id,
            'rkap_period_id' => $this->period->id,
            'month' => 4,
            'amount' => 10000,
            'uploaded_by' => $this->admin->id,
            'uploaded_at' => now(),
        ]);
        RkapBudgetItemProjection::create([
            'rkap_budget_item_id' => $bi2->id,
            'rkap_period_id' => $this->period->id,
            'month' => 12,
            'amount' => 38000,
            'inputted_by' => $this->kabiro2->id,
        ]);

        // Setup Report Groups, COA Groups, and COAs for P&L filtering
        $rgRevenue = \App\Models\ReportGroup::firstOrCreate(
            ['code' => 'PL0001'],
            ['type' => 'PL', 'name' => 'Revenue']
        );
        $rgDirectCost = \App\Models\ReportGroup::firstOrCreate(
            ['code' => 'PL0002'],
            ['type' => 'PL', 'name' => 'Direct Cost']
        );

        $cgRevenue = \App\Models\CoaGroup::firstOrCreate(
            ['code' => '4000'],
            ['name' => 'PENDAPATAN PENUMPANG', 'report_group_id' => $rgRevenue->id]
        );
        $cgDirectCost = \App\Models\CoaGroup::firstOrCreate(
            ['code' => '5000'],
            ['name' => 'PEGAWAI LANGSUNG', 'report_group_id' => $rgDirectCost->id]
        );

        \App\Models\Coa::firstOrCreate(
            ['code' => '521111'],
            ['coa_group_id' => $cgRevenue->id, 'title' => 'Tiket KA']
        );
        \App\Models\Coa::firstOrCreate(
            ['code' => '522222'],
            ['coa_group_id' => $cgDirectCost->id, 'title' => 'Energi Traksi']
        );
    }

    public function test_guest_is_redirected(): void
    {
        $response = $this->get('/analytics');
        $response->assertRedirect('/login');
    }

    public function test_admin_sees_aggregated_statistics(): void
    {
        $response = $this->actingAs($this->admin)->get('/analytics');

        $response->assertStatus(200);
        $response->assertInertia(fn (Assert $page) => $page
            ->component('Analytics/Dashboard')
            ->has('activePeriod')
            ->has('stats')
        );

        $stats = $response->inertiaProps('stats');
        
        // Sum of both submission budgets (60000 + 40000)
        $this->assertEquals(100000.0, $stats['total_budget']);
        
        // Sum of both realizations (15000 + 10000)
        $this->assertEquals(25000.0, $stats['total_realization']);
        
        // Sum of both projections (50000 + 38000)
        $this->assertEquals(88000.0, $stats['total_projection']);

        // Absorption Rate: (25000 / 100000) * 100 = 25%
        $this->assertEquals(25.0, $stats['absorption_rate']);

        // Outlook Rate: (88000 / 100000) * 100 = 88%
        $this->assertEquals(88.0, $stats['outlook_rate']);
    }

    public function test_kabiro_scoping_limits_data(): void
    {
        $response = $this->actingAs($this->kabiro1)->get('/analytics');

        $response->assertStatus(200);
        $stats = $response->inertiaProps('stats');

        // Only Bureau 1 budget (60000)
        $this->assertEquals(60000.0, $stats['total_budget']);
        
        // Only Bureau 1 realization (15000)
        $this->assertEquals(15000.0, $stats['total_realization']);
        
        // Only Bureau 1 projection (50000)
        $this->assertEquals(50000.0, $stats['total_projection']);

        // Absorption Rate: (15000 / 60000) * 100 = 25%
        $this->assertEquals(25.0, $stats['absorption_rate']);

        // Outlook Rate: (50000 / 60000) * 100 = 83.3%
        $this->assertEquals(83.3, $stats['outlook_rate']);
    }

    public function test_user_scoping_limits_data(): void
    {
        // Create user with 'user' role mapped to Bureau 1
        $roleUser = Role::firstOrCreate(['name' => 'user']);
        $roleUser->givePermissionTo(Permission::firstOrCreate(['name' => 'dashboard.show', 'guard_name' => 'web']));

        $regularUser = User::create([
            'name' => 'Regular User',
            'email' => 'regular@example.com',
            'password' => bcrypt('password'),
            'bureau_id' => $this->bureau1->id,
        ]);
        $regularUser->assignRole($roleUser);

        $response = $this->actingAs($regularUser)->get('/analytics');

        $response->assertStatus(200);
        $stats = $response->inertiaProps('stats');

        // Only Bureau 1 budget (60000)
        $this->assertEquals(60000.0, $stats['total_budget']);
        
        // Only Bureau 1 realization (15000)
        $this->assertEquals(15000.0, $stats['total_realization']);
        
        // Only Bureau 1 projection (50000)
        $this->assertEquals(50000.0, $stats['total_projection']);
    }

    public function test_admin_sees_profit_and_loss_summary(): void
    {
        // 1. Create Report Groups (PL type)
        $rgRevenue = \App\Models\ReportGroup::firstOrCreate(
            ['code' => 'PL0001'],
            ['type' => 'PL', 'name' => 'Revenue']
        );
        $rgDirectCost = \App\Models\ReportGroup::firstOrCreate(
            ['code' => 'PL0002'],
            ['type' => 'PL', 'name' => 'Direct Cost']
        );
        $rgIndirectCost = \App\Models\ReportGroup::firstOrCreate(
            ['code' => 'PL0003'],
            ['type' => 'PL', 'name' => 'Indirect Cost']
        );
        $rgOther = \App\Models\ReportGroup::firstOrCreate(
            ['code' => 'PL0004'],
            ['type' => 'PL', 'name' => 'Other Income']
        );

        // 2. Create COA groups mapped to report groups
        $cgRevenue = \App\Models\CoaGroup::firstOrCreate(
            ['code' => '4000'],
            ['name' => 'PENDAPATAN PENUMPANG', 'report_group_id' => $rgRevenue->id]
        );
        $cgDirectCost = \App\Models\CoaGroup::firstOrCreate(
            ['code' => '5000'],
            ['name' => 'PEGAWAI LANGSUNG', 'report_group_id' => $rgDirectCost->id]
        );

        // 3. Create COAs mapped to COA groups
        \App\Models\Coa::firstOrCreate(
            ['code' => '521111'],
            ['coa_group_id' => $cgRevenue->id, 'title' => 'Tiket KA']
        );

        \App\Models\Coa::firstOrCreate(
            ['code' => '522222'],
            ['coa_group_id' => $cgDirectCost->id, 'title' => 'Energi Traksi']
        );

        $response = $this->actingAs($this->admin)->get('/analytics/report');

        $response->assertStatus(200);
        $response->assertInertia(fn (Assert $page) => $page
            ->component('Analytics/ProfitLoss')
            ->has('plGroups')
            ->has('plSummary')
        );

        $plGroups = $response->inertiaProps('plGroups');
        $plSummary = $response->inertiaProps('plSummary');

        // Check revenue is correct
        // bi1 (60000) is mapped to PENDAPATAN PENUMPANG via 521111
        $this->assertEquals(60000.0, $plGroups['Revenue']['budget_subtotal']);

        // bi2 (40000) is mapped to PEGAWAI LANGSUNG via 522222
        $this->assertEquals(40000.0, $plGroups['Direct Cost']['budget_subtotal']);

        // Gross Profit: Revenue (60000) - Direct Cost (40000) = 20000
        $this->assertEquals(20000.0, $plSummary['gross_profit']['budget']);

        // Check expected group/item labels in Inertia payload
        $this->assertArrayHasKey('Revenue', $plGroups);
        $this->assertArrayHasKey('Direct Cost', $plGroups);
        $this->assertSame('Laba Kotor (Gross Profit)', $plSummary['gross_profit']['label']);
        $this->assertSame('Laba (Rugi) Usaha', $plSummary['operating_profit']['label']);
        $this->assertSame('Laba Bersih (Net Profit)', $plSummary['net_profit']['label']);
        $response->assertSee('PENDAPATAN PENUMPANG');
        $response->assertSee('PEGAWAI LANGSUNG');
    }

    public function test_direksi_sees_pending_reviews_in_tugas_saya(): void
    {
        // Create role Direksi
        $roleDireksi = Role::firstOrCreate(['name' => 'direksi']);
        $roleDireksi->givePermissionTo(Permission::firstOrCreate(['name' => 'rkap.show', 'guard_name' => 'web']));

        // Create a Directorate and Department
        $directorate = Directorate::create(['code' => 'DIR_TEST', 'name' => 'Directorate Test']);
        $department = Department::create(['directorate_id' => $directorate->id, 'code' => 'DEPT_TEST', 'name' => 'Department Test']);
        $bureau = Bureau::create(['department_id' => $department->id, 'code' => 'BUR_TEST', 'name' => 'Bureau Test']);

        // Create a Direksi User
        $direksiUser = User::create([
            'name' => 'Direksi User Test',
            'email' => 'direksitest@example.com',
            'password' => bcrypt('password'),
            'directorate_id' => $directorate->id,
        ]);
        $direksiUser->assignRole($roleDireksi);

        // Create a submission with status 'dir_review'
        $submission = RkapSubmission::create([
            'rkap_period_id' => $this->period->id,
            'bureau_id' => $bureau->id,
            'created_by' => $this->kabiro1->id,
            'status' => 'dir_review',
            'total_budget' => 50000,
        ]);

        $this->actingAs($direksiUser);

        // Test the Livewire component RkapDashboard
        \Livewire\Livewire::test(\App\Livewire\Rkap\RkapDashboard::class)
            ->assertStatus(200)
            ->assertViewHas('myActions', function ($myActions) use ($submission) {
                return $myActions->contains('id', $submission->id);
            });
    }

    public function test_verifikator_sees_pending_reviews_in_tugas_saya(): void
    {
        // Create role Verifikator
        $roleVerifikator = Role::firstOrCreate(['name' => 'verifikator']);
        $roleVerifikator->givePermissionTo(Permission::firstOrCreate(['name' => 'rkap.show', 'guard_name' => 'web']));

        // Create a Directorate and Department
        $directorate = Directorate::create(['code' => 'DIR_TEST_V', 'name' => 'Directorate Test V']);
        $department = Department::create(['directorate_id' => $directorate->id, 'code' => 'DEPT_TEST_V', 'name' => 'Department Test V']);
        $bureau = Bureau::create(['department_id' => $department->id, 'code' => 'BUR_TEST_V', 'name' => 'Bureau Test V']);

        // Create a Verifikator User
        $verifikatorUser = User::create([
            'name' => 'Verifikator User Test',
            'email' => 'verifikatortest@example.com',
            'password' => bcrypt('password'),
        ]);
        $verifikatorUser->assignRole($roleVerifikator);

        // Create a submission with status 'final_review'
        $submission = RkapSubmission::create([
            'rkap_period_id' => $this->period->id,
            'bureau_id' => $bureau->id,
            'created_by' => $this->kabiro1->id,
            'status' => 'final_review',
            'total_budget' => 50000,
        ]);

        $this->actingAs($verifikatorUser);

        // Test the Livewire component RkapDashboard
        \Livewire\Livewire::test(\App\Livewire\Rkap\RkapDashboard::class)
            ->assertStatus(200)
            ->assertViewHas('myActions', function ($myActions) use ($submission) {
                return $myActions->contains('id', $submission->id);
            });
    }

    public function test_kadept_sees_scoped_analytics_data(): void
    {
        $roleKadept = Role::firstOrCreate(['name' => 'kepala_departemen']);
        $roleKadept->givePermissionTo(Permission::firstOrCreate(['name' => 'dashboard.show', 'guard_name' => 'web']));

        $department = Department::where('code', 'DP1')->first();
        $directorate = Directorate::where('code', 'D1')->first();

        // Create Kepala Departemen user for DP1 department
        $kadeptUser = User::create([
            'name' => 'Kadept Scoped Test',
            'email' => 'kadeptscoped@example.com',
            'password' => bcrypt('password'),
            'department_id' => $department->id,
            'directorate_id' => $directorate->id,
        ]);
        $kadeptUser->assignRole($roleKadept);

        // Create a different department and bureau with an approved submission
        $otherDept = Department::create(['directorate_id' => $directorate->id, 'code' => 'DP2', 'name' => 'Dept 2']);
        $otherBureau = Bureau::create(['department_id' => $otherDept->id, 'code' => 'B3', 'name' => 'Bur 3']);
        RkapSubmission::create([
            'rkap_period_id' => $this->period->id,
            'bureau_id' => $otherBureau->id,
            'created_by' => $this->kabiro1->id,
            'status' => 'approved',
            'total_budget' => 50000,
        ]);

        // Access the analytics dashboard as Kepala Departemen
        $response = $this->actingAs($kadeptUser)->get('/analytics');

        $response->assertStatus(200);
        $stats = $response->inertiaProps('stats');

        // Total budget should only be the sum of bureau1 and bureau2 budgets (60000 + 40000 = 100000)
        // and should exclude the other department's budget (50000)
        $this->assertEquals(100000.0, $stats['total_budget']);

        // Assert that P&L summary and table are not included on Dashboard props
        $this->assertNull($response->inertiaProps('plSummary'));
        $this->assertNull($response->inertiaProps('plGroups'));

        // Assert comparative data options
        $deptData = $response->inertiaProps('departmentData');
        $burData = $response->inertiaProps('bureauData');

        // Kadept should only see their own department DP1
        $this->assertCount(1, $deptData);
        $this->assertEquals('Dept 1', $deptData[0]['label']);

        // Kadept should see their bureaus: Bur 1 and Bur 2
        $this->assertCount(2, $burData);
        $bureauLabels = collect($burData)->pluck('label')->toArray();
        $this->assertContains('Bur 1', $bureauLabels);
        $this->assertContains('Bur 2', $bureauLabels);
    }

    public function test_direksi_and_direktur_utama_see_global_analytics_data(): void
    {
        $roleDireksi = Role::firstOrCreate(['name' => 'direksi']);
        $roleDireksi->givePermissionTo(Permission::firstOrCreate(['name' => 'dashboard.show', 'guard_name' => 'web']));
        
        $roleDirut = Role::firstOrCreate(['name' => 'direktur_utama']);
        $roleDirut->givePermissionTo(Permission::firstOrCreate(['name' => 'dashboard.show', 'guard_name' => 'web']));

        $directorate = Directorate::where('code', 'D1')->first();

        // Create Direksi User
        $direksiUser = User::create([
            'name' => 'Direksi Global Test',
            'email' => 'direksiglobal@example.com',
            'password' => bcrypt('password'),
            'directorate_id' => $directorate->id,
            'must_change_password' => false,
        ]);
        $direksiUser->assignRole($roleDireksi);

        // Create Direktur Utama User
        $dirutUser = User::create([
            'name' => 'Dirut Global Test',
            'email' => 'dirutglobal@example.com',
            'password' => bcrypt('password'),
            'must_change_password' => false,
        ]);
        $dirutUser->assignRole($roleDirut);

        // Create another department in a different directorate to ensure it's global
        $otherDirectorate = Directorate::create(['code' => 'D2', 'name' => 'Dir 2']);
        $otherDept = Department::create(['directorate_id' => $otherDirectorate->id, 'code' => 'DP2', 'name' => 'Dept 2']);
        $otherBureau = Bureau::create(['department_id' => $otherDept->id, 'code' => 'B3', 'name' => 'Bur 3']);
        $subOther = RkapSubmission::create([
            'rkap_period_id' => $this->period->id,
            'bureau_id' => $otherBureau->id,
            'created_by' => $this->kabiro1->id,
            'status' => 'approved',
            'total_budget' => 50000,
        ]);
        $wpOther = RkapWorkPlan::create([
            'rkap_submission_id' => $subOther->id,
            'program_code' => 'WPOTHER',
            'program_name' => 'WPOTHER',
        ]);
        RkapBudgetItem::create([
            'rkap_work_plan_id' => $wpOther->id,
            'account_code' => '521111',
            'description' => 'Other item',
            'quantity' => 1,
            'unit_price' => 50000,
        ]);

        // 1. Assert Direksi User sees global data (60000 + 40000 + 50000 = 150000)
        $response1 = $this->actingAs($direksiUser)->get('/analytics');
        $response1->assertStatus(200);
        $stats1 = $response1->inertiaProps('stats');
        $this->assertEquals(150000.0, $stats1['total_budget']);

        // 2. Assert Direktur Utama User sees global data (150000)
        $this->flushSession();
        $response2 = $this->actingAs($dirutUser)->get('/analytics');
        $response2->assertStatus(200);
        $stats2 = $response2->inertiaProps('stats');
        $this->assertEquals(150000.0, $stats2['total_budget']);
    }

    public function test_kabiro_sees_draft_and_revision_submissions_in_tugas_saya(): void
    {
        // 1. Change existing submission1 to draft status
        $this->submission1->update(['status' => 'draft']);

        // 2. Create a new bureau and a revision submission for it in the same period
        $roleKabiro = Role::where('name', 'kepala_biro')->first();
        $department = Department::first();
        $bureau3 = Bureau::create(['department_id' => $department->id, 'code' => 'B3', 'name' => 'Bur 3']);
        $kabiro3 = User::create([
            'name' => 'Kabiro 3',
            'email' => 'kabiro3@example.com',
            'password' => bcrypt('password'),
            'bureau_id' => $bureau3->id,
        ]);
        $kabiro3->assignRole($roleKabiro);

        $submissionRevision = RkapSubmission::create([
            'rkap_period_id' => $this->period->id,
            'bureau_id' => $bureau3->id,
            'created_by' => $kabiro3->id,
            'status' => 'dept_revision',
            'total_budget' => 25000,
        ]);

        // 3. Test that kabiro1 sees their draft submission
        $this->actingAs($this->kabiro1);
        \Livewire\Livewire::test(\App\Livewire\Rkap\RkapDashboard::class)
            ->assertStatus(200)
            ->assertViewHas('myActions', function ($myActions) {
                return $myActions->contains('id', $this->submission1->id);
            });

        // 4. Test that kabiro3 sees their revision submission
        $this->actingAs($kabiro3);
        \Livewire\Livewire::test(\App\Livewire\Rkap\RkapDashboard::class)
            ->assertStatus(200)
            ->assertViewHas('myActions', function ($myActions) use ($submissionRevision) {
                return $myActions->contains('id', $submissionRevision->id);
            });
    }

    public function test_user_can_select_finalized_rkap_period_on_analytics_dashboard(): void
    {
        // Create an additional finalized period for previous year (e.g. 2025)
        $previousYearPeriod = RkapPeriod::create([
            'year' => 2025,
            'title' => 'RKAP 2025',
            'status' => 'finalized',
            'submission_start' => now()->subYear(),
            'submission_end' => now()->subYear()->addMonth(),
        ]);

        // Create an approved submission for the previous year period
        $submission2025 = RkapSubmission::create([
            'rkap_period_id' => $previousYearPeriod->id,
            'bureau_id' => $this->bureau1->id,
            'created_by' => $this->kabiro1->id,
            'status' => 'approved',
            'total_budget' => 75000,
        ]);
        $wp2025 = RkapWorkPlan::create([
            'rkap_submission_id' => $submission2025->id,
            'program_code' => 'WP2025',
            'program_name' => 'WP2025',
        ]);
        RkapBudgetItem::create([
            'rkap_work_plan_id' => $wp2025->id,
            'account_code' => '521111',
            'description' => '2025 item',
            'quantity' => 1,
            'unit_price' => 75000,
        ]);

        // Access the analytics dashboard as admin
        $response = $this->actingAs($this->admin)->get('/analytics');

        $response->assertStatus(200);
        $response->assertInertia(fn (Assert $page) => $page
            ->component('Analytics/Dashboard')
            ->has('finalizedPeriods')
        );
        $response->assertSee('RKAP ' . date('Y'));
        $response->assertSee('RKAP 2025');

        // Assert cumulative realization on current year period
        $cumulativeRealizationCurrent = $response->inertiaProps('cumulativeRealization');
        $currentMonth = (int) date('n');
        $this->assertCount(12, $cumulativeRealizationCurrent);
        for ($i = 0; $i < $currentMonth; $i++) {
            $this->assertNotNull($cumulativeRealizationCurrent[$i]);
        }
        for ($i = $currentMonth; $i < 12; $i++) {
            $this->assertNull($cumulativeRealizationCurrent[$i]);
        }

        // Request with period_id of the previous year period
        $responseWithPeriod = $this->actingAs($this->admin)->get('/analytics?period_id=' . $previousYearPeriod->id);

        $responseWithPeriod->assertStatus(200);
        $stats = $responseWithPeriod->inertiaProps('stats');
        // Total budget should be the sum of submissions in 2025 (75000)
        $this->assertEquals(75000.0, $stats['total_budget']);
        $responseWithPeriod->assertInertia(fn (Assert $page) => $page
            ->where('activePeriod.title', 'RKAP 2025')
        );

        // Assert cumulative realization on past year period (all 12 months should be non-null)
        $cumulativeRealization2025 = $responseWithPeriod->inertiaProps('cumulativeRealization');
        $this->assertCount(12, $cumulativeRealization2025);
        foreach ($cumulativeRealization2025 as $val) {
            $this->assertNotNull($val);
        }
    }

    public function test_annual_rkap_comparison_chart_data(): void
    {
        $currentYear = (int) date('Y');

        // Create last year's period and next year's period (current year period already exists in setUp)
        $lastYearPeriod = RkapPeriod::create([
            'year' => $currentYear - 1,
            'title' => 'RKAP ' . ($currentYear - 1),
            'status' => 'finalized',
            'submission_start' => now()->subYear(),
            'submission_end' => now()->subYear()->addMonth(),
        ]);

        $nextYearPeriod = RkapPeriod::create([
            'year' => $currentYear + 1,
            'title' => 'RKAP ' . ($currentYear + 1),
            'status' => 'finalized',
            'submission_start' => now()->addYear(),
            'submission_end' => now()->addYear()->addMonth(),
        ]);

        // Create approved submissions, work plans, items, realizations, projections for last year
        $subLastYear = RkapSubmission::create([
            'rkap_period_id' => $lastYearPeriod->id,
            'bureau_id' => $this->bureau1->id,
            'created_by' => $this->kabiro1->id,
            'status' => 'approved',
            'total_budget' => 50000,
        ]);
        $wpLast = RkapWorkPlan::create([
            'rkap_submission_id' => $subLastYear->id,
            'program_code' => 'WPLAST',
            'program_name' => 'WPLAST',
        ]);
        $biLast = RkapBudgetItem::create([
            'rkap_work_plan_id' => $wpLast->id,
            'account_code' => '521111',
            'description' => 'Last Year Item',
            'quantity' => 1,
            'unit_price' => 50000,
            'projection' => 45000,
        ]);
        RkapBudgetItemRealization::create([
            'rkap_budget_item_id' => $biLast->id,
            'rkap_period_id' => $lastYearPeriod->id,
            'month' => 6,
            'amount' => 30000,
            'uploaded_by' => $this->admin->id,
            'uploaded_at' => now(),
        ]);
        RkapBudgetItemProjection::create([
            'rkap_budget_item_id' => $biLast->id,
            'rkap_period_id' => $lastYearPeriod->id,
            'month' => 12,
            'amount' => 45000,
            'inputted_by' => $this->kabiro1->id,
        ]);

        // Create draft submissions, work plans, items, realizations, projections for next year
        // We set status = 'draft' to verify that comparison chart includes next year data even when status is not approved
        $subNextYear = RkapSubmission::create([
            'rkap_period_id' => $nextYearPeriod->id,
            'bureau_id' => $this->bureau1->id,
            'created_by' => $this->kabiro1->id,
            'status' => 'draft',
            'total_budget' => 90000,
        ]);
        $wpNext = RkapWorkPlan::create([
            'rkap_submission_id' => $subNextYear->id,
            'program_code' => 'WPNEXT',
            'program_name' => 'WPNEXT',
        ]);
        $biNext = RkapBudgetItem::create([
            'rkap_work_plan_id' => $wpNext->id,
            'account_code' => '521111',
            'description' => 'Next Year Item',
            'quantity' => 1,
            'unit_price' => 90000,
            'projection' => 85000,
        ]);
        RkapBudgetItemRealization::create([
            'rkap_budget_item_id' => $biNext->id,
            'rkap_period_id' => $nextYearPeriod->id,
            'month' => 6,
            'amount' => 10000,
            'uploaded_by' => $this->admin->id,
            'uploaded_at' => now(),
        ]);
        RkapBudgetItemProjection::create([
            'rkap_budget_item_id' => $biNext->id,
            'rkap_period_id' => $nextYearPeriod->id,
            'month' => 12,
            'amount' => 85000,
            'inputted_by' => $this->kabiro1->id,
        ]);

        // 1. Assert admin (global view) sees aggregated data for all three years
        $responseAdmin = $this->actingAs($this->admin)->get('/analytics');
        $responseAdmin->assertStatus(200);
        $responseAdmin->assertInertia(fn (Assert $page) => $page
            ->component('Analytics/Dashboard')
            ->has('comparisonData', 3)
        );

        $compDataAdmin = $responseAdmin->inertiaProps('comparisonData');
        $this->assertCount(3, $compDataAdmin);

        // Last Year details (index 0)
        $this->assertEquals($currentYear - 1, $compDataAdmin[0]['year']);
        $this->assertEquals(($currentYear - 1) . ' (Tahun Lalu)', $compDataAdmin[0]['label']);
        $this->assertEquals(50000.0, $compDataAdmin[0]['income_budget']);
        $this->assertEquals(30000.0, $compDataAdmin[0]['income_realization']);
        $this->assertEquals(45000.0, $compDataAdmin[0]['income_projection']);
        $this->assertEquals(0.0, $compDataAdmin[0]['expense_budget']);
        $this->assertEquals(0.0, $compDataAdmin[0]['expense_realization']);
        $this->assertEquals(0.0, $compDataAdmin[0]['expense_projection']);

        // Current Year details (index 1)
        $this->assertEquals($currentYear, $compDataAdmin[1]['year']);
        $this->assertEquals($currentYear . ' (Tahun Berjalan)', $compDataAdmin[1]['label']);
        $this->assertEquals(60000.0, $compDataAdmin[1]['income_budget']);
        $this->assertEquals(15000.0, $compDataAdmin[1]['income_realization']);
        $this->assertEquals(50000.0, $compDataAdmin[1]['income_projection']);
        $this->assertEquals(40000.0, $compDataAdmin[1]['expense_budget']);
        $this->assertEquals(10000.0, $compDataAdmin[1]['expense_realization']);
        $this->assertEquals(38000.0, $compDataAdmin[1]['expense_projection']);

        // Next Year details (index 2)
        $this->assertEquals($currentYear + 1, $compDataAdmin[2]['year']);
        $this->assertEquals(($currentYear + 1) . ' (Tahun Depan)', $compDataAdmin[2]['label']);
        $this->assertEquals(90000.0, $compDataAdmin[2]['income_budget']);
        $this->assertEquals(10000.0, $compDataAdmin[2]['income_realization']);
        $this->assertEquals(85000.0, $compDataAdmin[2]['income_projection']);
        $this->assertEquals(0.0, $compDataAdmin[2]['expense_budget']);
        $this->assertEquals(0.0, $compDataAdmin[2]['expense_realization']);
        $this->assertEquals(0.0, $compDataAdmin[2]['expense_projection']);

        // 2. Assert kabiro1 scoping limits data to Bureau 1 for all three years
        $this->flushSession();
        $responseKabiro = $this->actingAs($this->kabiro1)->get('/analytics');
        $responseKabiro->assertStatus(200);
        $compDataKabiro = $responseKabiro->inertiaProps('comparisonData');

        $this->assertCount(3, $compDataKabiro);
        
        // Last Year Bureau 1
        $this->assertEquals(50000.0, $compDataKabiro[0]['income_budget']);
        $this->assertEquals(30000.0, $compDataKabiro[0]['income_realization']);
        $this->assertEquals(45000.0, $compDataKabiro[0]['income_projection']);
        $this->assertEquals(0.0, $compDataKabiro[0]['expense_budget']);
        $this->assertEquals(0.0, $compDataKabiro[0]['expense_realization']);
        $this->assertEquals(0.0, $compDataKabiro[0]['expense_projection']);

        // Current Year Bureau 1
        $this->assertEquals(60000.0, $compDataKabiro[1]['income_budget']);
        $this->assertEquals(15000.0, $compDataKabiro[1]['income_realization']);
        $this->assertEquals(50000.0, $compDataKabiro[1]['income_projection']);
        $this->assertEquals(0.0, $compDataKabiro[1]['expense_budget']);
        $this->assertEquals(0.0, $compDataKabiro[1]['expense_realization']);
        $this->assertEquals(0.0, $compDataKabiro[1]['expense_projection']);

        // Next Year Bureau 1
        $this->assertEquals(90000.0, $compDataKabiro[2]['income_budget']);
        $this->assertEquals(10000.0, $compDataKabiro[2]['income_realization']);
        $this->assertEquals(85000.0, $compDataKabiro[2]['income_projection']);
        $this->assertEquals(0.0, $compDataKabiro[2]['expense_budget']);
        $this->assertEquals(0.0, $compDataKabiro[2]['expense_realization']);
        $this->assertEquals(0.0, $compDataKabiro[2]['expense_projection']);
    }

    public function test_analytics_profit_and_loss_formulas_calculation(): void
    {
        // 1. Create Report Groups
        $rgRev = \App\Models\ReportGroup::firstOrCreate(['code' => 'PL0001'], ['type' => 'PL', 'name' => 'Revenue']);
        $rgDc = \App\Models\ReportGroup::firstOrCreate(['code' => 'PL0002'], ['type' => 'PL', 'name' => 'Direct Cost']);
        $rgIdc = \App\Models\ReportGroup::firstOrCreate(['code' => 'PL0003'], ['type' => 'PL', 'name' => 'Indirect Cost']);
        $rgOtherIncome = \App\Models\ReportGroup::firstOrCreate(['code' => 'PL0004'], ['type' => 'PL', 'name' => 'Other Income']);
        $rgOtherExpense = \App\Models\ReportGroup::firstOrCreate(['code' => 'PL0005'], ['type' => 'PL', 'name' => 'Other Expense']);

        // 2. Create COA groups
        $cgRev = \App\Models\CoaGroup::firstOrCreate(['code' => '4000'], ['name' => 'Revenue Group', 'report_group_id' => $rgRev->id]);
        $cgDc = \App\Models\CoaGroup::firstOrCreate(['code' => '5000'], ['name' => 'Direct Cost Group', 'report_group_id' => $rgDc->id]);
        $cgIntInc = \App\Models\CoaGroup::firstOrCreate(['code' => '7003'], ['name' => 'Pendapatan Bunga', 'report_group_id' => $rgOtherIncome->id]);
        $cgIntExp = \App\Models\CoaGroup::firstOrCreate(['code' => '7000'], ['name' => 'FINANCING COST', 'report_group_id' => $rgOtherExpense->id]);
        $cgLainnya = \App\Models\CoaGroup::firstOrCreate(['code' => '7005'], ['name' => 'LAINNYA', 'report_group_id' => $rgOtherExpense->id]);
        $cgDeprDirect = \App\Models\CoaGroup::firstOrCreate(['code' => '5006'], ['name' => 'Depr Direct', 'report_group_id' => $rgDc->id]);
        $cgDeprIndirect = \App\Models\CoaGroup::firstOrCreate(['code' => '6005'], ['name' => 'Depr Indirect', 'report_group_id' => $rgIdc->id]);
        $cgRent = \App\Models\CoaGroup::firstOrCreate(['code' => '6001'], ['name' => 'Rent Group', 'report_group_id' => $rgIdc->id]);

        // 3. Create COAs
        $coaRev = \App\Models\Coa::firstOrCreate(['code' => '410001'], ['coa_group_id' => $cgRev->id, 'title' => 'Revenue COA']);
        $coaDc = \App\Models\Coa::firstOrCreate(['code' => '510001'], ['coa_group_id' => $cgDc->id, 'title' => 'Direct Cost COA']);
        $coaIntInc = \App\Models\Coa::firstOrCreate(['code' => '710001'], ['coa_group_id' => $cgIntInc->id, 'title' => 'Interest Income COA']);
        $coaIntExp = \App\Models\Coa::firstOrCreate(['code' => '760001'], ['coa_group_id' => $cgIntExp->id, 'title' => 'Interest Expense COA']);
        $coaLainnyaInc = \App\Models\Coa::firstOrCreate(['code' => '710002'], ['coa_group_id' => $cgLainnya->id, 'title' => 'Other Income COA']);
        $coaLainnyaExp = \App\Models\Coa::firstOrCreate(['code' => '760002'], ['coa_group_id' => $cgLainnya->id, 'title' => 'Other Expense COA']);
        $coaLainnyaCapex = \App\Models\Coa::firstOrCreate(['code' => '810001'], ['coa_group_id' => $cgLainnya->id, 'title' => 'Capex COA (exclude)']);
        $coaDeprDirect = \App\Models\Coa::firstOrCreate(['code' => '540001'], ['coa_group_id' => $cgDeprDirect->id, 'title' => 'Depr Direct COA']);
        $coaDeprIndirect = \App\Models\Coa::firstOrCreate(['code' => '630001'], ['coa_group_id' => $cgDeprIndirect->id, 'title' => 'Depr Indirect COA']);
        $coaRent = \App\Models\Coa::firstOrCreate(['code' => '650001'], ['coa_group_id' => $cgRent->id, 'title' => 'Rent COA']);

        // 4. Create active finalized period and submission
        $period = \App\Models\RkapPeriod::create([
            'year' => 2026,
            'title' => 'RKAP 2026',
            'status' => 'finalized',
            'submission_start' => now()->subDay(),
            'submission_end' => now()->addDay(),
        ]);
        $submission = \App\Models\RkapSubmission::create([
            'rkap_period_id' => $period->id,
            'bureau_id' => $this->bureau1->id,
            'created_by' => $this->kabiro1->id,
            'status' => 'approved',
            'total_budget' => 300000.0,
        ]);
        $workPlan = \App\Models\RkapWorkPlan::create([
            'rkap_submission_id' => $submission->id,
            'program_name' => 'Work Plan',
            'program_code' => 'WP1',
        ]);

        // 5. Create budget items
        $createBudgetItem = fn($coaCode, $amount) => \App\Models\RkapBudgetItem::create([
            'rkap_work_plan_id' => $workPlan->id,
            'account_code' => $coaCode,
            'description' => 'Item ' . $coaCode,
            'quantity' => 1,
            'unit_price' => $amount,
        ]);

        $createBudgetItem('410001', 100000.0);
        $createBudgetItem('510001', 40000.0);
        $createBudgetItem('710001', 5000.0);
        $createBudgetItem('760001', 3000.0);
        $createBudgetItem('710002', 10000.0);
        $createBudgetItem('760002', 4000.0);
        $createBudgetItem('810001', 25000.0); // Should be excluded from P&L group PL0004!
        $createBudgetItem('540001', 5000.0); // Depreciation Direct
        $createBudgetItem('630001', 3000.0); // Depreciation Indirect
        $createBudgetItem('650001', 10000.0); // Rent Expense

        $response = $this->actingAs($this->admin)->get('/analytics/report?period_id=' . $period->id);
        $response->assertStatus(200);

        $plGroups = $response->inertiaProps('plGroups');
        $plSummary = $response->inertiaProps('plSummary');

        // Revenue subtotal
        $this->assertEquals(100000.0, $plGroups['Revenue']['budget_subtotal']);

        // Direct Cost subtotal (Direct Cost Group 40000 + Depr Direct 5000)
        $this->assertEquals(45000.0, $plGroups['Direct Cost']['budget_subtotal']);

        // Gross Profit (Revenue 100000 - Direct Cost 45000)
        $this->assertEquals(55000.0, $plSummary['gross_profit']['budget']);

        // Indirect Cost subtotal (Depr Indirect 3000 + Rent 10000)
        $this->assertEquals(13000.0, $plGroups['Indirect Cost']['budget_subtotal']);

        // Operating Profit (Gross Profit 55000 - Indirect Cost 13000)
        $this->assertEquals(42000.0, $plSummary['operating_profit']['budget']);

        // EBITDA (Operating Profit 42000 + Depreciation/Amortization (5000 + 3000) + Rent (10000 * 0.82)) = 42000 + 8000 + 8196.01179442502 = 58196.01179442502
        $this->assertEquals(58196.01179442502, $plSummary['ebitda']['budget']);

        // Check individual items inside PL0004 (Other Income)
        // Pendapatan Bunga (7003) = 5000
        $this->assertEquals(5000.0, collect($plGroups['Other Income']['items'])->firstWhere('key', '7003')['budget']);

        // Check individual items inside PL0005 (Other Expense)
        // FINANCING COST (7000) = 3000
        $this->assertEquals(3000.0, collect($plGroups['Other Expense']['items'])->firstWhere('key', '7000')['budget']);

        // LAINNYA (7005) = 4000 (expense) - 10000 (income) = -6000 (excludes CapEx 25000)
        $this->assertEquals(-6000.0, collect($plGroups['Other Expense']['items'])->firstWhere('key', '7005')['budget']);

        // Other Income subtotal = 5000
        $this->assertEquals(5000.0, $plGroups['Other Income']['budget_subtotal']);

        // Other Expense subtotal = 3000 (cgIntExp) + (-6000) (cgLainnya net) = -3000
        $this->assertEquals(-3000.0, $plGroups['Other Expense']['budget_subtotal']);

        // Net Profit = Operating Profit (42000) + Other Income (5000) - Other Expense (-3000) = 50000
        $this->assertEquals(50000.0, $plSummary['net_profit']['budget']);
    }

    public function test_admin_sees_cashflow_summary(): void
    {
        // 1. Retrieve existing COA groups
        $cgRevenue = \App\Models\CoaGroup::where('code', '4000')->first();
        $cgDirectCost = \App\Models\CoaGroup::where('code', '5000')->first();

        // 2. Create Cashflow Groups
        $cgFarebox = \App\Models\CashflowGroup::firstOrCreate(
            ['code' => 'CF0A1B'],
            ['name' => 'Penerimaan Pelanggan Farebox']
        );
        $cgOpex = \App\Models\CashflowGroup::firstOrCreate(
            ['code' => 'CF0B2'],
            ['name' => 'Pembayaran Pemasok']
        );

        // 3. Create COAs mapped to Cashflow Groups
        $coaFarebox = \App\Models\Coa::firstOrCreate(
            ['code' => '411111'],
            ['coa_group_id' => $cgRevenue->id, 'title' => 'Tiket KA', 'cashflow_group_id' => $cgFarebox->id]
        );
        $coaOpex = \App\Models\Coa::firstOrCreate(
            ['code' => '521112'],
            ['coa_group_id' => $cgDirectCost->id, 'title' => 'Belanja Pegawai', 'cashflow_group_id' => $cgOpex->id]
        );

        // 4. Create Budget Period & Submission
        $period = \App\Models\RkapPeriod::create([
            'year' => 2027,
            'title' => 'RKAP 2027',
            'status' => 'finalized',
            'submission_start' => now()->subDay(),
            'submission_end' => now()->addDay(),
        ]);

        $submission = \App\Models\RkapSubmission::create([
            'rkap_period_id' => $period->id,
            'bureau_id' => $this->bureau1->id,
            'created_by' => $this->kabiro1->id,
            'status' => 'approved',
            'total_budget' => 150000.0,
        ]);

        $workPlan = \App\Models\RkapWorkPlan::create([
            'rkap_submission_id' => $submission->id,
            'program_name' => 'Work Plan',
            'program_code' => 'WP1',
        ]);

        $bi1 = \App\Models\RkapBudgetItem::create([
            'rkap_work_plan_id' => $workPlan->id,
            'account_code' => '411111',
            'description' => 'Farebox Budget Item',
            'quantity' => 1,
            'unit_price' => 100000.0,
            'projection' => 90000.0,
        ]);

        $bi2 = \App\Models\RkapBudgetItem::create([
            'rkap_work_plan_id' => $workPlan->id,
            'account_code' => '521112',
            'description' => 'Opex Budget Item',
            'quantity' => 1,
            'unit_price' => 50000.0,
            'projection' => 45000.0,
        ]);

        // Realizations
        \App\Models\RkapBudgetItemRealization::create([
            'rkap_budget_item_id' => $bi1->id,
            'rkap_period_id' => $period->id,
            'month' => 3,
            'amount' => 80000.0,
            'uploaded_by' => $this->admin->id,
            'uploaded_at' => now(),
        ]);

        \App\Models\RkapBudgetItemRealization::create([
            'rkap_budget_item_id' => $bi2->id,
            'rkap_period_id' => $period->id,
            'month' => 4,
            'amount' => 30000.0,
            'uploaded_by' => $this->admin->id,
            'uploaded_at' => now(),
        ]);

        $response = $this->actingAs($this->admin)->get('/analytics/cashflow?period_id=' . $period->id);
        $response->assertStatus(200);

        $response->assertInertia(fn (Assert $page) => $page
            ->component('Analytics/Cashflow')
            ->has('inflowGroups')
            ->has('outflowGroups')
            ->has('cfSummary')
        );

        $inflow = $response->inertiaProps('inflowGroups');
        $outflow = $response->inertiaProps('outflowGroups');
        $cfSummary = $response->inertiaProps('cfSummary');

        // Check values
        $this->assertEquals(100000.0, $cfSummary['inflow']['budget']);
        $this->assertEquals(80000.0, $cfSummary['inflow']['realization']);
        $this->assertEquals(90000.0, $cfSummary['inflow']['projection']);

        $this->assertEquals(50000.0, $cfSummary['outflow']['budget']);
        $this->assertEquals(30000.0, $cfSummary['outflow']['realization']);
        $this->assertEquals(45000.0, $cfSummary['outflow']['projection']);

        $this->assertEquals(50000.0, $cfSummary['net']['budget']);
        $this->assertEquals(50000.0, $cfSummary['net']['realization']);
        $this->assertEquals(45000.0, $cfSummary['net']['projection']);

        $response->assertSee('Penerimaan Pelanggan Farebox');
        $response->assertSee('Pembayaran Pemasok');

        // Test AJAX group detail endpoint
        $detailResponse = $this->actingAs($this->admin)->get("/analytics/cashflow-group-detail?cashflow_group_id={$cgFarebox->id}&period_id={$period->id}");
        $detailResponse->assertStatus(200);
        $detailResponse->assertJsonStructure(['data']);
        $data = $detailResponse->json('data');
        $this->assertCount(1, $data);
        $this->assertEquals('411111', $data[0]['coa_code']);
    }

    public function test_kepala_departemen_cannot_access_cashflow_report(): void
    {
        $roleKadept = Role::firstOrCreate(['name' => 'kepala_departemen']);
        $roleKadept->givePermissionTo(Permission::firstOrCreate(['name' => 'dashboard.show', 'guard_name' => 'web']));

        $department = Department::where('code', 'DP1')->first();
        $directorate = Directorate::where('code', 'D1')->first();

        $kadeptUser = User::create([
            'name' => 'Kadept Test User',
            'email' => 'kadepttest@example.com',
            'password' => bcrypt('password'),
            'department_id' => $department->id,
            'directorate_id' => $directorate->id,
        ]);
        $kadeptUser->assignRole($roleKadept);

        $response = $this->actingAs($kadeptUser)->get('/analytics/cashflow');
        $response->assertStatus(200);
        $response->assertInertia(fn (Assert $page) => $page
            ->component('Analytics/Cashflow')
            ->where('restricted', true)
            ->where('inflowGroups', [])
            ->where('outflowGroups', [])
        );
        $response->assertSee('Akses Dibatasi');
        $response->assertSee('Kepala Departemen tidak memiliki hak akses untuk melihat Laporan Cash Flow.');
    }

    public function test_bureau_level_users_cannot_access_cashflow_and_reconciliation_reports(): void
    {
        // Try as kepala_biro
        $response1 = $this->actingAs($this->kabiro1)->get('/analytics/cashflow');
        $response1->assertStatus(403);

        $response2 = $this->actingAs($this->kabiro1)->get('/analytics/cashflow-matrix');
        $response2->assertStatus(403);

        $response3 = $this->actingAs($this->kabiro1)->get('/analytics/reconciliation');
        $response3->assertStatus(403);

        // Try as regular biro user
        $roleUser = Role::firstOrCreate(['name' => 'user']);
        $regularUser = User::create([
            'name' => 'Regular User Bureau',
            'email' => 'regularbureau@example.com',
            'password' => bcrypt('password'),
            'bureau_id' => $this->bureau1->id,
            'must_change_password' => false,
        ]);
        $regularUser->assignRole($roleUser);

        $this->flushSession();
        $response4 = $this->actingAs($regularUser)->get('/analytics/cashflow');
        $response4->assertStatus(403);

        $response5 = $this->actingAs($regularUser)->get('/analytics/cashflow-matrix');
        $response5->assertStatus(403);

        $response6 = $this->actingAs($regularUser)->get('/analytics/reconciliation');
        $response6->assertStatus(403);
    }

    public function test_admin_sees_reconciliation_summary(): void
    {
        // Setup period
        $period = RkapPeriod::create([
            'year' => 2028,
            'title' => 'RKAP 2028',
            'status' => 'finalized',
            'submission_start' => now()->subDay(),
            'submission_end' => now()->addDay(),
        ]);

        $submission = RkapSubmission::create([
            'rkap_period_id' => $period->id,
            'bureau_id' => $this->bureau1->id,
            'created_by' => $this->kabiro1->id,
            'status' => 'approved',
            'total_budget' => 100000.0,
        ]);

        $workPlan = RkapWorkPlan::create([
            'rkap_submission_id' => $submission->id,
            'program_name' => 'Work Plan Reconciliation',
            'program_code' => 'WPREC',
        ]);

        $dgAsset = \App\Models\DifferenceGroup::firstOrCreate(
            ['code' => '1007'],
            ['name' => 'Asset Tetap - Bersih']
        );

        $coaGroup = \App\Models\CoaGroup::first();
        $coaAsset = \App\Models\Coa::firstOrCreate(
            ['code' => '121111'],
            ['coa_group_id' => $coaGroup->id, 'title' => 'Asset COA']
        );
        $coaAsset->differenceGroups()->sync([$dgAsset->id]);

        $bi = RkapBudgetItem::create([
            'rkap_work_plan_id' => $workPlan->id,
            'account_code' => $coaAsset->code,
            'description' => 'Recon Item',
            'quantity' => 1,
            'unit_price' => 75000.0,
            'projection' => 60000.0,
        ]);

        RkapBudgetItemRealization::create([
            'rkap_budget_item_id' => $bi->id,
            'rkap_period_id' => $period->id,
            'month' => 5,
            'amount' => 45000.0,
            'uploaded_by' => $this->admin->id,
            'uploaded_at' => now(),
        ]);

        $response = $this->actingAs($this->admin)->get('/analytics/reconciliation?period_id=' . $period->id);
        $response->assertStatus(200);
        $response->assertInertia(fn (Assert $page) => $page
            ->component('Analytics/Reconciliation')
            ->has('reconciliationItems')
        );

        $reconciliationItems = $response->inertiaProps('reconciliationItems');
        $this->assertCount(1, $reconciliationItems);
        $this->assertEquals(75000.0, $reconciliationItems[0]['budget']);
        $this->assertEquals(45000.0, $reconciliationItems[0]['realization']);
        $this->assertEquals(60000.0, $reconciliationItems[0]['projection']);

        $response->assertSee('Asset Tetap - Bersih');

        // Test AJAX difference group detail endpoint
        $detailResponse = $this->actingAs($this->admin)->get("/analytics/difference-group-detail?difference_group_id={$dgAsset->id}&period_id={$period->id}");
        $detailResponse->assertStatus(200);
        $detailResponse->assertJsonStructure(['data']);
        $data = $detailResponse->json('data');
        $this->assertCount(1, $data);
        $this->assertEquals('121111', $data[0]['coa_code']);
    }

    public function test_cashflow_matrix_page_includes_rkap_periods(): void
    {
        $response = $this->actingAs($this->admin)->get('/analytics/cashflow-matrix');
        $response->assertStatus(200);
        $response->assertInertia(fn (Assert $page) => $page
            ->component('Analytics/CashflowMatrix')
            ->has('rkapPeriods')
        );

        $periods = $response->inertiaProps('rkapPeriods');
        $this->assertGreaterThanOrEqual(1, count($periods));
    }

    public function test_cashflow_sync_inserts_operasi_facts(): void
    {
        // Arrange: cf_categories uses custom PK not in $fillable, use DB::table
        \Illuminate\Support\Facades\DB::table('cf_categories')->insertOrIgnore([
            'category_id' => 1,
            'name'        => 'Arus Kas Aktivitas Operasi',
            'created_at'  => now(),
            'updated_at'  => now(),
        ]);

        // Create a cashflow group with the same code as the line item
        $cfGroup = \App\Models\CashflowGroup::firstOrCreate(
            ['code' => 'CF0A1B'],
            ['name' => 'Penerimaan Pelanggan Farebox']
        );

        // Create a cf_line_item with matching item_code
        \App\Models\CfLineItem::firstOrCreate(
            ['item_code' => 'CF0A1B'],
            ['category_id' => 1, 'description' => 'Penerimaan Pelanggan Farebox']
        );

        // Map COA to the cashflow group
        $coaInflow = \App\Models\Coa::firstOrCreate(
            ['code' => 'CF_TEST_COA_INFLOW'],
            ['title' => 'Test COA Inflow', 'cashflow_group_id' => $cfGroup->id]
        );
        // Update to set cashflow_group_id correctly
        $coaInflow->update(['cashflow_group_id' => $cfGroup->id]);

        // Create a budget item using this COA (inflow: total_price stays positive)
        $wp = \App\Models\RkapWorkPlan::create([
            'rkap_submission_id' => $this->submission1->id,
            'program_code' => 'WP_CF_TEST',
            'program_name' => 'CF Test Work Plan',
        ]);
        \App\Models\RkapBudgetItem::create([
            'rkap_work_plan_id' => $wp->id,
            'account_code'      => $coaInflow->code,
            'description'       => 'CF Test Budget Item',
            'quantity'          => 1,
            'unit_price'        => 500000.0,
            'projection'        => 400000.0,
        ]);

        // Act: call sync
        $response = $this->actingAs($this->admin)->postJson('/analytics/cashflow-matrix/sync', [
            'period_id' => $this->period->id,
        ]);

        // Assert: success response
        $response->assertStatus(200);
        $response->assertJson(['success' => true]);
        $this->assertStringContainsString('RKAP', $response->json('version'));

        // Assert: cash_flow_facts was upserted with correct amount (inflow → positive) for RKAP
        $this->assertDatabaseHas('cash_flow_facts', [
            'item_code' => 'CF0A1B',
            'amount'    => 500000.0,
        ]);

        // Assert: cash_flow_facts was upserted with correct amount for PROGNOSA
        $prognosaVersion = \App\Models\FinancialVersion::where('name', 'PROGNOSA')->where('year', $this->period->year)->first();
        $this->assertNotNull($prognosaVersion);
        $this->assertDatabaseHas('cash_flow_facts', [
            'item_code'  => 'CF0A1B',
            'version_id' => $prognosaVersion->version_id,
            'amount'     => 400000.0,
        ]);
    }

    public function test_cashflow_sync_negates_outflow_items(): void
    {
        // Arrange: cf_categories uses custom PK not in $fillable, use DB::table
        \Illuminate\Support\Facades\DB::table('cf_categories')->insertOrIgnore([
            'category_id' => 1,
            'name'        => 'Arus Kas Aktivitas Operasi',
            'created_at'  => now(),
            'updated_at'  => now(),
        ]);

        $cfGroupOutflow = \App\Models\CashflowGroup::firstOrCreate(
            ['code' => 'CF0B2'],
            ['name' => 'Pembayaran Pemasok']
        );

        \App\Models\CfLineItem::firstOrCreate(
            ['item_code' => 'CF0B2'],
            ['category_id' => 1, 'description' => 'Pembayaran Pemasok']
        );

        $coaOutflow = \App\Models\Coa::firstOrCreate(
            ['code' => 'CF_TEST_COA_OUTFLOW'],
            ['title' => 'Test COA Outflow', 'cashflow_group_id' => $cfGroupOutflow->id]
        );
        $coaOutflow->update(['cashflow_group_id' => $cfGroupOutflow->id]);

        $wp = \App\Models\RkapWorkPlan::create([
            'rkap_submission_id' => $this->submission1->id,
            'program_code' => 'WP_CF_OUT',
            'program_name' => 'CF Outflow Test',
        ]);
        \App\Models\RkapBudgetItem::create([
            'rkap_work_plan_id' => $wp->id,
            'account_code'      => $coaOutflow->code,
            'description'       => 'Outflow Budget Item',
            'quantity'          => 1,
            'unit_price'        => 200000.0,
        ]);

        // Act
        $response = $this->actingAs($this->admin)->postJson('/analytics/cashflow-matrix/sync', [
            'period_id' => $this->period->id,
        ]);

        // Assert: success and amount is negated (outflow)
        $response->assertStatus(200);
        $response->assertJson(['success' => true]);

        $this->assertDatabaseHas('cash_flow_facts', [
            'item_code' => 'CF0B2',
            'amount'    => -200000.0,
        ]);
    }

    public function test_cashflow_sync_negates_cf0b2b_outflow_item(): void
    {
        \Illuminate\Support\Facades\DB::table('cf_categories')->insertOrIgnore([
            'category_id' => 1,
            'name'        => 'Arus Kas Aktivitas Operasi',
            'created_at'  => now(),
            'updated_at'  => now(),
        ]);

        $cfGroupMra = \App\Models\CashflowGroup::firstOrCreate(
            ['code' => 'CF0B2B'],
            ['name' => 'Pembayaran ke Maintenance Reserved Account (MRA)']
        );

        $cfLineItemMra = \App\Models\CfLineItem::firstOrCreate(
            ['item_code' => 'CF0B2B'],
            ['category_id' => 1, 'description' => 'Pembayaran ke Maintenance Reserved Account (MRA)']
        );

        $coaMra = \App\Models\Coa::firstOrCreate(
            ['code' => 'CF_TEST_COA_MRA'],
            ['title' => 'Test COA MRA', 'cashflow_group_id' => $cfGroupMra->id]
        );
        $coaMra->update(['cashflow_group_id' => $cfGroupMra->id]);

        $wp = \App\Models\RkapWorkPlan::create([
            'rkap_submission_id' => $this->submission1->id,
            'program_code' => 'WP_CF_MRA',
            'program_name' => 'CF MRA Outflow Test',
        ]);
        \App\Models\RkapBudgetItem::create([
            'rkap_work_plan_id' => $wp->id,
            'account_code'      => $coaMra->code,
            'description'       => 'MRA Budget Item',
            'quantity'          => 1,
            'unit_price'        => 350000.0,
        ]);

        $response = $this->actingAs($this->admin)->postJson('/analytics/cashflow-matrix/sync', [
            'period_id' => $this->period->id,
        ]);

        $response->assertStatus(200);
        $response->assertJson(['success' => true]);

        $this->assertDatabaseHas('cash_flow_facts', [
            'item_code' => 'CF0B2B',
            'amount'    => -350000.0,
        ]);
    }

    public function test_cashflow_sync_uses_cash_out_plan_over_budget_total(): void
    {
        // Arrange
        \Illuminate\Support\Facades\DB::table('cf_categories')->insertOrIgnore([
            'category_id' => 1,
            'name'        => 'Arus Kas Aktivitas Operasi',
            'created_at'  => now(),
            'updated_at'  => now(),
        ]);

        $cfGroup = \App\Models\CashflowGroup::firstOrCreate(
            ['code' => 'CF0B3'],
            ['name' => 'Pembayaran ke Karyawan']
        );

        \App\Models\CfLineItem::firstOrCreate(
            ['item_code' => 'CF0B3'],
            ['category_id' => 1, 'description' => 'Pembayaran ke Karyawan']
        );

        $coa = \App\Models\Coa::firstOrCreate(
            ['code' => 'CF_TEST_COA_CASHOUT'],
            ['title' => 'Test COA Cashout', 'cashflow_group_id' => $cfGroup->id]
        );
        $coa->update(['cashflow_group_id' => $cfGroup->id]);

        $wp = \App\Models\RkapWorkPlan::create([
            'rkap_submission_id' => $this->submission1->id,
            'program_code'       => 'WP_CF_CASHOUT',
            'program_name'       => 'CF Cashout Test',
        ]);

        $budgetItem = \App\Models\RkapBudgetItem::create([
            'rkap_work_plan_id' => $wp->id,
            'account_code'      => $coa->code,
            'description'       => 'Cashout Budget Item',
            'quantity'          => 1,
            'unit_price'        => 1000000.0,
        ]);

        \App\Models\RkapBudgetItemCashOut::create([
            'rkap_budget_item_id' => $budgetItem->id,
            'month'               => 1,
            'amount'              => 300000.0,
        ]);
        \App\Models\RkapBudgetItemCashOut::create([
            'rkap_budget_item_id' => $budgetItem->id,
            'month'               => 2,
            'amount'              => 400000.0,
        ]);

        // Act: call sync
        $response = $this->actingAs($this->admin)->postJson('/analytics/cashflow-matrix/sync', [
            'period_id' => $this->period->id,
        ]);

        // Assert: amount synced for RKAP is -700000 (outflow) instead of -1000000
        $response->assertStatus(200);
        $response->assertJson(['success' => true]);

        $this->assertDatabaseHas('cash_flow_facts', [
            'item_code' => 'CF0B3',
            'amount'    => -700000.0,
        ]);
    }

    public function test_cashflow_sync_updates_existing_fact_on_re_sync(): void
    {
        // Arrange: cf_categories uses custom PK not in $fillable, use DB::table
        \Illuminate\Support\Facades\DB::table('cf_categories')->insertOrIgnore([
            'category_id' => 1,
            'name'        => 'Arus Kas Aktivitas Operasi',
            'created_at'  => now(),
            'updated_at'  => now(),
        ]);

        $cfGroup = \App\Models\CashflowGroup::firstOrCreate(
            ['code' => 'CF0A3'],
            ['name' => 'Penerimaan Pelanggan Non Farebox']
        );

        \App\Models\CfLineItem::firstOrCreate(
            ['item_code' => 'CF0A3'],
            ['category_id' => 1, 'description' => 'Penerimaan Pelanggan Non Farebox']
        );

        $coa = \App\Models\Coa::firstOrCreate(
            ['code' => 'CF_TEST_COA_RESYNC'],
            ['title' => 'Re-sync COA', 'cashflow_group_id' => $cfGroup->id]
        );
        $coa->update(['cashflow_group_id' => $cfGroup->id]);

        $wp = \App\Models\RkapWorkPlan::create([
            'rkap_submission_id' => $this->submission1->id,
            'program_code' => 'WP_RESYNC',
            'program_name' => 'Re-sync Work Plan',
        ]);
        \App\Models\RkapBudgetItem::create([
            'rkap_work_plan_id' => $wp->id,
            'account_code'      => $coa->code,
            'description'       => 'Initial budget',
            'quantity'          => 1,
            'unit_price'        => 100000.0,
        ]);

        // First sync
        $this->actingAs($this->admin)->postJson('/analytics/cashflow-matrix/sync', [
            'period_id' => $this->period->id,
        ])->assertJson(['success' => true]);

        $this->assertDatabaseHas('cash_flow_facts', ['item_code' => 'CF0A3', 'amount' => 100000.0]);

        // Update budget item to new value
        \App\Models\RkapBudgetItem::where('account_code', $coa->code)->update(['unit_price' => 999000.0, 'total_price' => 999000.0]);

        // Second sync — should update, not duplicate
        $this->actingAs($this->admin)->postJson('/analytics/cashflow-matrix/sync', [
            'period_id' => $this->period->id,
        ])->assertJson(['success' => true]);

        // Only one fact row per version, with updated value
        $this->assertDatabaseMissing('cash_flow_facts', ['item_code' => 'CF0A3', 'amount' => 100000.0]);
        $this->assertDatabaseHas('cash_flow_facts', ['item_code' => 'CF0A3', 'amount' => 999000.0]);

        $version = \App\Models\FinancialVersion::where('name', 'RKAP')->where('year', $this->period->year)->first();
        $this->assertEquals(
            1,
            \Illuminate\Support\Facades\DB::table('cash_flow_facts')
                ->where('item_code', 'CF0A3')
                ->where('version_id', $version->version_id)
                ->count(),
            'Re-sync should update existing RKAP fact, not create duplicate'
        );

        $prognosaVersion = \App\Models\FinancialVersion::where('name', 'PROGNOSA')->where('year', $this->period->year)->first();
        $this->assertEquals(
            1,
            \Illuminate\Support\Facades\DB::table('cash_flow_facts')
                ->where('item_code', 'CF0A3')
                ->where('version_id', $prognosaVersion->version_id)
                ->count(),
            'Re-sync should update existing PROGNOSA fact, not create duplicate'
        );
    }

    public function test_cf0b9_flow_direction_sync_and_reporting(): void
    {
        // 1. Setup DB category
        \Illuminate\Support\Facades\DB::table('cf_categories')->insertOrIgnore([
            'category_id' => 1,
            'name'        => 'Arus Kas Aktivitas Operasi',
            'created_at'  => now(),
            'updated_at'  => now(),
        ]);

        // 2. Create CF0B9 cashflow group
        $cfGroup = \App\Models\CashflowGroup::create([
            'code' => 'CF0B9',
            'name' => 'Penarikan Dana Dibatasi Pengunannya Operasi',
        ]);

        \App\Models\CfLineItem::firstOrCreate(
            ['item_code' => 'CF0B9'],
            ['category_id' => 1, 'description' => 'Penarikan Dana Dibatasi Pengunannya Operasi']
        );

        // 3. Create COA mapped to CF0B9
        $coa = \App\Models\Coa::firstOrCreate(
            ['code' => 'CF_TEST_COA_CF0B9'],
            ['title' => 'Test COA CF0B9', 'cashflow_group_id' => $cfGroup->id]
        );
        $coa->update(['cashflow_group_id' => $cfGroup->id]);

        // 4. Create budget item with flow_direction = 'IN'
        $wp = \App\Models\RkapWorkPlan::create([
            'rkap_submission_id' => $this->submission1->id,
            'program_code'       => 'WP_CF0B9',
            'program_name'       => 'CF0B9 Work Plan',
        ]);

        $budgetItem = \App\Models\RkapBudgetItem::create([
            'rkap_work_plan_id' => $wp->id,
            'account_code'      => $coa->code,
            'description'       => 'Test Item IN',
            'quantity'          => 1,
            'unit_price'        => 500000.0,
            'total_price'       => 500000.0,
            'flow_direction'    => 'IN',
        ]);

        // Sync and verify
        $this->actingAs($this->admin)->postJson('/analytics/cashflow-matrix/sync', [
            'period_id' => $this->period->id,
        ])->assertJson(['success' => true]);

        // Amount should be positive for IN
        $this->assertDatabaseHas('cash_flow_facts', [
            'item_code' => 'CF0B9',
            'amount'    => 500000.0,
        ]);

        // Verify Dashboard Reporting for IN
        $response = $this->actingAs($this->admin)->get('/analytics/cashflow');
        $response->assertStatus(200);
        $outflowGroups = $response->inertiaProps('outflowGroups');
        $cfSummary = $response->inertiaProps('cfSummary');

        $this->assertNotEmpty($outflowGroups);
        $cf0b9Item = collect($outflowGroups)->firstWhere('code', 'CF0B9');
        $this->assertNotNull($cf0b9Item);
        // IN means it should be dynamically calculated as 500000.0
        $this->assertEquals(500000.0, $cf0b9Item['budget']);

        // Now test OUT
        $budgetItem->update([
            'flow_direction' => 'OUT',
        ]);

        // Sync and verify
        $this->actingAs($this->admin)->postJson('/analytics/cashflow-matrix/sync', [
            'period_id' => $this->period->id,
        ])->assertJson(['success' => true]);

        // Amount should be negative for OUT
        $this->assertDatabaseHas('cash_flow_facts', [
            'item_code' => 'CF0B9',
            'amount'    => -500000.0,
        ]);

        // Verify Dashboard Reporting for OUT
        $response = $this->actingAs($this->admin)->get('/analytics/cashflow');
        $response->assertStatus(200);
        $outflowGroups = $response->inertiaProps('outflowGroups');
        $cf0b9Item = collect($outflowGroups)->firstWhere('code', 'CF0B9');
        // OUT means it should be dynamically calculated as -500000.0
        $this->assertEquals(-500000.0, $cf0b9Item['budget']);
    }
}

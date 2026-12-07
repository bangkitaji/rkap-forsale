<?php

namespace Tests\Feature;

use App\Models\BalanceSheetOpeningBalance;
use App\Models\Coa;
use App\Models\CoaGroup;
use App\Models\ReportGroup;
use App\Models\RkapPeriod;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class InertiaAnalyticsTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;
    protected User $biroUser;
    protected RkapPeriod $period;

    protected function setUp(): void
    {
        parent::setUp();

        foreach ([
            'analytics.balancesheet.view',
            'analytics.openingbalance.manage',
            'analytics.summary.dept',
            'analytics.cds.view',
        ] as $perm) {
            Permission::firstOrCreate(['name' => $perm, 'guard_name' => 'web']);
        }

        $roleAdmin = Role::firstOrCreate(['name' => 'admin']);
        $roleAdmin->syncPermissions([
            'analytics.balancesheet.view',
            'analytics.openingbalance.manage',
            'analytics.summary.dept',
            'analytics.cds.view',
        ]);

        $roleBiro = Role::firstOrCreate(['name' => 'kepala_biro']);

        $this->admin = User::factory()->create();
        $this->admin->assignRole($roleAdmin);

        $this->biroUser = User::factory()->create();
        $this->biroUser->assignRole($roleBiro);

        $this->period = RkapPeriod::create([
            'year' => (int) date('Y'),
            'title' => 'RKAP ' . date('Y'),
            'status' => 'finalized',
        ]);
    }

    public function test_analytics_dashboard_renders_inertia_page(): void
    {
        $this->actingAs($this->admin)
            ->get(route('dashboard-analytics'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Analytics/Dashboard')
                ->has('stats')
                ->has('incomeStats')
                ->has('expenseStats')
                ->has('comparisonData')
            );
    }

    public function test_analytics_cashflow_and_matrix_and_reconciliation_render_inertia(): void
    {
        $this->actingAs($this->admin)
            ->get(route('analytics-cashflow'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Analytics/Cashflow')->has('cfSummary'));

        $this->actingAs($this->admin)
            ->get(route('analytics-cashflow-matrix'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Analytics/CashflowMatrix')->has('versions'));

        $this->actingAs($this->admin)
            ->get(route('analytics-reconciliation'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Analytics/Reconciliation')->has('reconciliationItems'));

        $this->actingAs($this->biroUser)
            ->get(route('analytics-cashflow'))
            ->assertStatus(403);
    }

    public function test_balance_sheet_and_opening_balance_save_via_inertia(): void
    {
        $rg = ReportGroup::create(['code' => 'BS0001', 'name' => 'Aset Lancar', 'type' => 'BS']);
        $cg = CoaGroup::create(['code' => '1101', 'name' => 'Kas & Setara Kas', 'report_group_id' => $rg->id]);
        $coa = Coa::create(['code' => '110101', 'title' => 'Kas Kecil', 'coa_group_id' => $cg->id, 'is_active' => true]);

        $this->actingAs($this->admin)
            ->get(route('analytics-opening-balance-form', ['period_id' => $this->period->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Analytics/OpeningBalanceForm')
                ->has('bsReportGroups', 1)
            );

        $this->actingAs($this->admin)
            ->put(route('analytics-opening-balance-save'), [
                'periodId' => $this->period->id,
                'openingBalances' => [
                    $coa->id => 125000000,
                ],
            ])
            ->assertRedirect(route('analytics-opening-balance-form', ['period_id' => $this->period->id]))
            ->assertSessionHas('success');

        $this->assertDatabaseHas('balance_sheet_opening_balances', [
            'rkap_period_id' => $this->period->id,
            'coa_id' => $coa->id,
            'amount' => 125000000,
        ]);

        $this->actingAs($this->admin)
            ->get(route('analytics-balance-sheet', ['period_id' => $this->period->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Analytics/BalanceSheet')
                ->where('totals.aset.opening', fn ($val) => (float) $val === 125000000.0)
            );
    }

    public function test_summary_dept_cashflow_renders_inertia_page(): void
    {
        $this->actingAs($this->admin)
            ->get(route('analytics-summary-dept-cashflow', ['period_id' => $this->period->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Analytics/SummaryDeptCashflow')
                ->has('departments')
                ->has('reportData')
                ->has('grandTotal')
            );
    }

    public function test_kepala_departemen_receives_restricted_profit_loss_props(): void
    {
        $perm = Permission::firstOrCreate(['name' => 'dashboard.show', 'guard_name' => 'web']);
        $roleKadept = Role::firstOrCreate(['name' => 'kepala_departemen']);
        $roleKadept->givePermissionTo($perm);

        $kadept = User::factory()->create();
        $kadept->assignRole($roleKadept);

        $this->actingAs($kadept)
            ->get(route('analytics-report', ['period_id' => $this->period->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Analytics/ProfitLoss')
                ->where('restricted', true)
                ->where('plGroups', [])
                ->where('plSummary', [])
            );
    }
}

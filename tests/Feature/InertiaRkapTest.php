<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\Bureau;
use App\Models\Coa;
use App\Models\CoaGroup;
use App\Models\Department;
use App\Models\Directorate;
use App\Models\RkapBudgetItem;
use App\Models\RkapPeriod;
use App\Models\RkapSubmission;
use App\Models\RkapWorkPlan;
use App\Models\User;
use App\Models\WorkPlan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class InertiaRkapTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;
    protected User $kabiro;
    protected Bureau $bureau;
    protected Department $department;
    protected Directorate $directorate;
    protected RkapPeriod $openPeriod;
    protected RkapPeriod $finalizedPeriod;

    protected function setUp(): void
    {
        parent::setUp();

        foreach ([
            'rkap.show',
            'rkap.create',
            'rkap.manage.period',
            'rkap.closing.manage',
            'rkap.compilation.dept',
            'rkap.compilation.all',
            'rkap.projection.view',
            'rkap.projection.input',
            'rkap.realization.upload',
            'rkap.transfer.view',
            'rkap.transfer.create',
            'rkap.transfer.review',
            'masterdata.request.approve',
        ] as $perm) {
            Permission::firstOrCreate(['name' => $perm, 'guard_name' => 'web']);
        }

        $roleAdmin = Role::firstOrCreate(['name' => 'admin']);
        $roleAdmin->syncPermissions(Permission::all());

        $roleKabiro = Role::firstOrCreate(['name' => 'kepala_biro']);
        $roleKabiro->syncPermissions([
            'rkap.show',
            'rkap.create',
            'rkap.compilation.dept',
            'rkap.projection.view',
            'rkap.projection.input',
            'rkap.transfer.view',
            'rkap.transfer.create',
            'rkap.transfer.review',
        ]);

        $this->directorate = Directorate::create(['code' => 'DIR1', 'name' => 'Direktorat Operasi']);
        $this->department = Department::create([
            'directorate_id' => $this->directorate->id,
            'code' => 'DEP1',
            'name' => 'Departemen TI',
        ]);
        $this->bureau = Bureau::create([
            'department_id' => $this->department->id,
            'code' => 'BIR1',
            'name' => 'Biro Aplikasi',
        ]);

        $this->admin = User::factory()->create(['must_change_password' => false]);
        $this->admin->assignRole($roleAdmin);

        $this->kabiro = User::factory()->create([
            'directorate_id' => $this->directorate->id,
            'department_id' => $this->department->id,
            'bureau_id' => $this->bureau->id,
            'must_change_password' => false,
        ]);
        $this->kabiro->assignRole($roleKabiro);

        $currentYear = (int) date('Y');
        $this->finalizedPeriod = RkapPeriod::create([
            'year' => $currentYear,
            'title' => "RKAP {$currentYear}",
            'status' => 'finalized',
        ]);
        $this->openPeriod = RkapPeriod::create([
            'year' => $currentYear + 1,
            'title' => 'RKAP ' . ($currentYear + 1),
            'status' => 'open',
        ]);
    }

    public function test_rkap_dashboard_and_periods_and_closing_render_inertia(): void
    {
        $this->actingAs($this->admin)
            ->get(route('rkap-dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Rkap/Dashboard')
                ->has('stats')
                ->where('activePeriod.id', $this->openPeriod->id)
            );

        $this->actingAs($this->admin)
            ->get(route('rkap-periods'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Rkap/Periods')
                ->has('periods', 2)
            );

        $this->actingAs($this->admin)
            ->get(route('rkap-closing-periods'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Rkap/ClosingPeriods')
                ->has('monthData', 12)
            );
    }

    public function test_rkap_submission_lifecycle_via_inertia(): void
    {
        $coaGroup = CoaGroup::create(['code' => '5100', 'name' => 'Biaya Operasional']);
        $coa = Coa::create(['code' => '510101', 'title' => 'Lisensi Software', 'coa_group_id' => $coaGroup->id]);
        $wp = WorkPlan::create(['code' => '10001', 'title' => 'Modernisasi Sistem', 'approval_status' => 'approved']);
        $act = Activity::create(['work_plan_id' => $wp->id, 'code' => '20001', 'title' => 'Lisensi Cloud', 'approval_status' => 'approved']);
        $act->coas()->attach($coa->id);

        // 1. Open SubmissionForm create
        $this->actingAs($this->kabiro)
            ->get(route('rkap-submissions-create', ['periodId' => $this->openPeriod->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Rkap/SubmissionForm'));

        // 2. Save Draft via POST
        $monthly = [];
        for ($m = 1; $m <= 12; $m++) {
            $monthly[$m] = 1000000;
        }

        $res = $this->actingAs($this->kabiro)->post(route('rkap-submissions-save-draft'), [
            'period_id' => $this->openPeriod->id,
            'notes' => 'Draft pertama',
            'workPlans' => [
                [
                    'work_plan_id' => $wp->id,
                    'activities' => [
                        [
                            'activity_id' => $act->id,
                            'quantity' => 1,
                            'unit' => 'Paket',
                            'budget_items' => [
                                [
                                    'coa_id' => $coa->id,
                                    'quantity' => 12,
                                    'unit' => 'Bulan',
                                    'unit_price' => 1000000,
                                    'flow_direction' => 'OUT',
                                    'distribution_months' => range(1, 12),
                                    'monthly_distribution' => $monthly,
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ]);

        $submission = RkapSubmission::firstWhere('rkap_period_id', $this->openPeriod->id);
        $this->assertNotNull($submission);
        $this->assertEquals(12000000.0, (float) $submission->total_budget);
        $res->assertRedirect(route('rkap-submissions-edit', ['id' => $submission->id]));

        // 3. List, Review, Version History, Compilation, Trend, Bulk Upload
        $this->actingAs($this->kabiro)->get(route('rkap-submissions'))->assertOk()
            ->assertInertia(fn (Assert $p) => $p->component('Rkap/SubmissionList'));

        $this->actingAs($this->admin)->get(route('rkap-submissions-review', ['id' => $submission->id]))->assertOk()
            ->assertInertia(fn (Assert $p) => $p->component('Rkap/SubmissionReview'));

        $this->actingAs($this->admin)->get(route('rkap-submissions-approval-review', ['id' => $submission->id]))->assertOk()
            ->assertInertia(fn (Assert $p) => $p->component('Rkap/ApprovalReview'));

        $this->actingAs($this->admin)->get(route('rkap-submissions-versions', ['id' => $submission->id]))->assertOk()
            ->assertInertia(fn (Assert $p) => $p->component('Rkap/VersionHistory'));

        $this->actingAs($this->admin)->get(route('rkap-submissions-compilation'))->assertOk()
            ->assertInertia(fn (Assert $p) => $p->component('Rkap/Compilation'));

        $this->actingAs($this->kabiro)->get(route('rkap-trend'))->assertOk()
            ->assertInertia(fn (Assert $p) => $p->component('Rkap/Trend'));
    }

    public function test_projections_realizations_requests_and_transfers_render_inertia(): void
    {
        $sub = RkapSubmission::create([
            'rkap_period_id' => $this->finalizedPeriod->id,
            'bureau_id' => $this->bureau->id,
            'created_by' => $this->kabiro->id,
            'status' => 'approved',
            'total_budget' => 10000000,
        ]);
        $rWp = RkapWorkPlan::create([
            'rkap_submission_id' => $sub->id,
            'program_code' => 'P1',
            'program_name' => 'Program Test',
        ]);
        $bi = RkapBudgetItem::create([
            'rkap_work_plan_id' => $rWp->id,
            'account_code' => '510101',
            'description' => 'Item Test',
            'quantity' => 1,
            'unit_price' => 10000000,
        ]);

        $this->actingAs($this->admin)->get(route('rkap-projections'))->assertOk()
            ->assertInertia(fn (Assert $p) => $p->component('Rkap/Projections'));

        $this->actingAs($this->admin)->get(route('rkap-projection-history', ['budgetItemId' => $bi->id]))->assertOk()
            ->assertInertia(fn (Assert $p) => $p->component('Rkap/ProjectionHistory'));

        $this->actingAs($this->admin)->get(route('rkap-projection-upload'))->assertOk()
            ->assertInertia(fn (Assert $p) => $p->component('Rkap/ProjectionUpload'));

        $this->actingAs($this->admin)->get(route('rkap-realization-upload'))->assertOk()
            ->assertInertia(fn (Assert $p) => $p->component('Rkap/RealizationUpload'));

        $this->actingAs($this->kabiro)->get(route('rkap-requests'))->assertOk()
            ->assertInertia(fn (Assert $p) => $p->component('Rkap/Requests'));

        $this->actingAs($this->kabiro)->get(route('rkap-budget-transfers'))->assertOk()
            ->assertInertia(fn (Assert $p) => $p->component('Rkap/BudgetTransferList'));

        $this->actingAs($this->kabiro)->get(route('rkap-budget-transfers-create'))->assertOk()
            ->assertInertia(fn (Assert $p) => $p->component('Rkap/BudgetTransferCreate'));
    }
}

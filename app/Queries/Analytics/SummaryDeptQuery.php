<?php

namespace App\Queries\Analytics;

use App\Models\CashflowGroup;
use App\Models\Coa;
use App\Models\Department;
use App\Models\Directorate;
use App\Models\ReportGroup;
use App\Models\RkapPeriod;
use App\Services\AnalyticsCacheService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class SummaryDeptQuery
{
    /**
     * Unified Department Summary: P&L + CAPEX matrix across 3 selectable periods (B/R/P).
     *
     * @return array<string, mixed>
     */
    public function plCapex(
        ?int $budgetPeriodId,
        ?int $realizationPeriodId,
        ?int $projectionPeriodId,
        ?int $selectedDirectorateId
    ): array {
        $finalizedPeriods = RkapPeriod::orderBy('year', 'desc')->orderBy('created_at', 'desc')->get();

        $currentYear = (int) date('Y');
        $defaultPeriod = RkapPeriod::where('year', $currentYear)->first() ?? RkapPeriod::latest()->first();

        $budgetPeriod = ($budgetPeriodId ? RkapPeriod::find($budgetPeriodId) : null) ?? $defaultPeriod;
        $realizationPeriod = ($realizationPeriodId ? RkapPeriod::find($realizationPeriodId) : null) ?? $defaultPeriod;
        $projectionPeriod = ($projectionPeriodId ? RkapPeriod::find($projectionPeriodId) : null) ?? $defaultPeriod;

        $directorates = Directorate::orderBy('code')->get();

        $cacheKey = AnalyticsCacheService::sectionKey('summary-dept-pl-capex', $budgetPeriod?->id ?? 0, null, [
            'b' => $budgetPeriod?->id,
            'r' => $realizationPeriod?->id,
            'p' => $projectionPeriod?->id,
            'dir' => $selectedDirectorateId,
        ]);

        $computed = Cache::remember($cacheKey, AnalyticsCacheService::TTL, function () use (
            $budgetPeriod,
            $realizationPeriod,
            $projectionPeriod,
            $selectedDirectorateId
        ) {
            $departmentsQuery = Department::with('directorate')->orderBy('code');
            if ($selectedDirectorateId) {
                $departmentsQuery->where('directorate_id', $selectedDirectorateId);
            }
            $departments = $departmentsQuery->get();

            $plReportGroups = ReportGroup::where('type', 'PL')->orderBy('code')->get();

            $matrix = [];
            $deptTotals = [];
            $groupTotals = [];
            $grandTotal = ['budget' => 0.0, 'realization' => 0.0, 'projection' => 0.0];

            foreach ($departments as $dept) {
                $deptTotals[$dept->id] = ['budget' => 0.0, 'realization' => 0.0, 'projection' => 0.0];
            }
            foreach ($plReportGroups as $group) {
                $groupTotals[$group->id] = ['budget' => 0.0, 'realization' => 0.0, 'projection' => 0.0];
                $matrix[$group->id] = [];
                foreach ($departments as $dept) {
                    $matrix[$group->id][$dept->id] = ['budget' => 0.0, 'realization' => 0.0, 'projection' => 0.0];
                }
            }

            $forexCond = Coa::forexSqlCondition('rkap_budget_items.account_code');

            if ($departments->isNotEmpty()) {
                $deptIds = $departments->pluck('id')->toArray();

                if ($budgetPeriod) {
                    $includeAllB = $budgetPeriod->status !== 'finalized';
                    $budgetsRaw = DB::table('rkap_budget_items')
                        ->join('rkap_work_plans', 'rkap_budget_items.rkap_work_plan_id', '=', 'rkap_work_plans.id')
                        ->join('rkap_submissions', 'rkap_work_plans.rkap_submission_id', '=', 'rkap_submissions.id')
                        ->join('bureaus', 'rkap_submissions.bureau_id', '=', 'bureaus.id')
                        ->join('coas', 'rkap_budget_items.account_code', '=', 'coas.code')
                        ->join('coa_groups', 'coas.coa_group_id', '=', 'coa_groups.id')
                        ->join('report_groups', 'coa_groups.report_group_id', '=', 'report_groups.id')
                        ->where('rkap_submissions.rkap_period_id', $budgetPeriod->id)
                        ->whereIn('bureaus.department_id', $deptIds)
                        ->where('report_groups.type', 'PL')
                        ->whereNull('coas.deleted_at')
                        ->when(!$includeAllB, fn ($q) => $q->where('rkap_submissions.status', 'approved'))
                        ->selectRaw("bureaus.department_id, report_groups.id as report_group_id, SUM(CASE WHEN {$forexCond} AND rkap_budget_items.is_gain = false THEN rkap_budget_items.total_price WHEN {$forexCond} THEN -rkap_budget_items.total_price ELSE rkap_budget_items.total_price END) as budget")
                        ->groupBy('bureaus.department_id', 'report_groups.id')
                        ->get();

                    foreach ($budgetsRaw as $b) {
                        $matrix[$b->report_group_id][$b->department_id]['budget'] = (float) $b->budget;
                        $deptTotals[$b->department_id]['budget'] += (float) $b->budget;
                        $groupTotals[$b->report_group_id]['budget'] += (float) $b->budget;
                        $grandTotal['budget'] += (float) $b->budget;
                    }
                }

                if ($realizationPeriod) {
                    $includeAllR = $realizationPeriod->status !== 'finalized';
                    $realizationsRaw = DB::table('rkap_budget_item_realizations')
                        ->join('rkap_budget_items', 'rkap_budget_item_realizations.rkap_budget_item_id', '=', 'rkap_budget_items.id')
                        ->join('rkap_work_plans', 'rkap_budget_items.rkap_work_plan_id', '=', 'rkap_work_plans.id')
                        ->join('rkap_submissions', 'rkap_work_plans.rkap_submission_id', '=', 'rkap_submissions.id')
                        ->join('bureaus', 'rkap_submissions.bureau_id', '=', 'bureaus.id')
                        ->join('coas', 'rkap_budget_items.account_code', '=', 'coas.code')
                        ->join('coa_groups', 'coas.coa_group_id', '=', 'coa_groups.id')
                        ->join('report_groups', 'coa_groups.report_group_id', '=', 'report_groups.id')
                        ->where('rkap_budget_item_realizations.rkap_period_id', $realizationPeriod->id)
                        ->whereIn('bureaus.department_id', $deptIds)
                        ->where('report_groups.type', 'PL')
                        ->whereNull('coas.deleted_at')
                        ->when(!$includeAllR, fn ($q) => $q->where('rkap_submissions.status', 'approved'))
                        ->selectRaw("bureaus.department_id, report_groups.id as report_group_id, SUM(CASE WHEN {$forexCond} AND rkap_budget_items.is_gain = false THEN rkap_budget_item_realizations.amount WHEN {$forexCond} THEN -rkap_budget_item_realizations.amount ELSE rkap_budget_item_realizations.amount END) as realization")
                        ->groupBy('bureaus.department_id', 'report_groups.id')
                        ->get();

                    foreach ($realizationsRaw as $r) {
                        $matrix[$r->report_group_id][$r->department_id]['realization'] = (float) $r->realization;
                        $deptTotals[$r->department_id]['realization'] += (float) $r->realization;
                        $groupTotals[$r->report_group_id]['realization'] += (float) $r->realization;
                        $grandTotal['realization'] += (float) $r->realization;
                    }
                }

                if ($projectionPeriod) {
                    $includeAllP = $projectionPeriod->status !== 'finalized';
                    $projectionsRaw = DB::table('rkap_budget_items')
                        ->join('rkap_work_plans', 'rkap_budget_items.rkap_work_plan_id', '=', 'rkap_work_plans.id')
                        ->join('rkap_submissions', 'rkap_work_plans.rkap_submission_id', '=', 'rkap_submissions.id')
                        ->join('bureaus', 'rkap_submissions.bureau_id', '=', 'bureaus.id')
                        ->join('coas', 'rkap_budget_items.account_code', '=', 'coas.code')
                        ->join('coa_groups', 'coas.coa_group_id', '=', 'coa_groups.id')
                        ->join('report_groups', 'coa_groups.report_group_id', '=', 'report_groups.id')
                        ->where('rkap_submissions.rkap_period_id', $projectionPeriod->id)
                        ->whereIn('bureaus.department_id', $deptIds)
                        ->where('report_groups.type', 'PL')
                        ->whereNull('coas.deleted_at')
                        ->when(!$includeAllP, fn ($q) => $q->where('rkap_submissions.status', 'approved'))
                        ->selectRaw("bureaus.department_id, report_groups.id as report_group_id, SUM(CASE WHEN {$forexCond} AND rkap_budget_items.is_gain = false THEN rkap_budget_items.projection WHEN {$forexCond} THEN -rkap_budget_items.projection ELSE rkap_budget_items.projection END) as projection")
                        ->groupBy('bureaus.department_id', 'report_groups.id')
                        ->get();

                    foreach ($projectionsRaw as $p) {
                        $matrix[$p->report_group_id][$p->department_id]['projection'] = (float) $p->projection;
                        $deptTotals[$p->department_id]['projection'] += (float) $p->projection;
                        $groupTotals[$p->report_group_id]['projection'] += (float) $p->projection;
                        $grandTotal['projection'] += (float) $p->projection;
                    }
                }
            }

            // CAPEX Matrix
            $capexCoaCodes = AnalyticsScope::capexCoaCodes();
            $capexMatrix = [];
            $totalStats = ['total_budget' => 0.0, 'total_realization' => 0.0, 'total_projection' => 0.0];

            foreach ($departments as $dept) {
                $capexMatrix[$dept->id] = ['budget' => 0.0, 'realization' => 0.0, 'projection' => 0.0];
            }

            if ($departments->isNotEmpty()) {
                $deptIds = $departments->pluck('id')->toArray();

                $capexBudgetsRaw = $budgetPeriod
                    ? DB::table('rkap_budget_items')
                        ->join('rkap_work_plans', 'rkap_budget_items.rkap_work_plan_id', '=', 'rkap_work_plans.id')
                        ->join('rkap_submissions', 'rkap_work_plans.rkap_submission_id', '=', 'rkap_submissions.id')
                        ->join('bureaus', 'rkap_submissions.bureau_id', '=', 'bureaus.id')
                        ->where('rkap_submissions.rkap_period_id', $budgetPeriod->id)
                        ->whereIn('bureaus.department_id', $deptIds)
                        ->whereIn('rkap_budget_items.account_code', $capexCoaCodes)
                        ->when($budgetPeriod->status === 'finalized', fn ($q) => $q->where('rkap_submissions.status', 'approved'))
                        ->selectRaw('bureaus.department_id, SUM(rkap_budget_items.total_price) as budget')
                        ->groupBy('bureaus.department_id')
                        ->get()
                        ->keyBy('department_id')
                    : collect();

                $capexRealizationsRaw = $realizationPeriod
                    ? DB::table('rkap_budget_item_realizations')
                        ->join('rkap_budget_items', 'rkap_budget_item_realizations.rkap_budget_item_id', '=', 'rkap_budget_items.id')
                        ->join('rkap_work_plans', 'rkap_budget_items.rkap_work_plan_id', '=', 'rkap_work_plans.id')
                        ->join('rkap_submissions', 'rkap_work_plans.rkap_submission_id', '=', 'rkap_submissions.id')
                        ->join('bureaus', 'rkap_submissions.bureau_id', '=', 'bureaus.id')
                        ->where('rkap_budget_item_realizations.rkap_period_id', $realizationPeriod->id)
                        ->whereIn('bureaus.department_id', $deptIds)
                        ->whereIn('rkap_budget_items.account_code', $capexCoaCodes)
                        ->when($realizationPeriod->status === 'finalized', fn ($q) => $q->where('rkap_submissions.status', 'approved'))
                        ->selectRaw('bureaus.department_id, SUM(rkap_budget_item_realizations.amount) as realization')
                        ->groupBy('bureaus.department_id')
                        ->get()
                        ->keyBy('department_id')
                    : collect();

                $capexProjectionsRaw = $projectionPeriod
                    ? DB::table('rkap_budget_items')
                        ->join('rkap_work_plans', 'rkap_budget_items.rkap_work_plan_id', '=', 'rkap_work_plans.id')
                        ->join('rkap_submissions', 'rkap_work_plans.rkap_submission_id', '=', 'rkap_submissions.id')
                        ->join('bureaus', 'rkap_submissions.bureau_id', '=', 'bureaus.id')
                        ->where('rkap_submissions.rkap_period_id', $projectionPeriod->id)
                        ->whereIn('bureaus.department_id', $deptIds)
                        ->whereIn('rkap_budget_items.account_code', $capexCoaCodes)
                        ->when($projectionPeriod->status === 'finalized', fn ($q) => $q->where('rkap_submissions.status', 'approved'))
                        ->selectRaw('bureaus.department_id, SUM(rkap_budget_items.projection) as projection')
                        ->groupBy('bureaus.department_id')
                        ->get()
                        ->keyBy('department_id')
                    : collect();

                foreach ($departments as $dept) {
                    $budget = (float) ($capexBudgetsRaw[$dept->id]->budget ?? 0.0);
                    $realization = (float) ($capexRealizationsRaw[$dept->id]->realization ?? 0.0);
                    $projection = (float) ($capexProjectionsRaw[$dept->id]->projection ?? 0.0);

                    $capexMatrix[$dept->id] = compact('budget', 'realization', 'projection');
                    $totalStats['total_budget'] += $budget;
                    $totalStats['total_realization'] += $realization;
                    $totalStats['total_projection'] += $projection;
                }
            }

            return [
                'departments' => $departments->map(fn ($d) => [
                    'id' => (int) $d->id,
                    'code' => (string) $d->code,
                    'name' => (string) $d->name,
                    'directorate_id' => (int) $d->directorate_id,
                ])->values()->all(),
                'plReportGroups' => $plReportGroups->map(fn ($g) => [
                    'id' => (int) $g->id,
                    'code' => (string) $g->code,
                    'name' => (string) $g->name,
                ])->values()->all(),
                'matrix' => $matrix,
                'deptTotals' => $deptTotals,
                'groupTotals' => $groupTotals,
                'grandTotal' => $grandTotal,
                'capexMatrix' => $capexMatrix,
                'totalStats' => $totalStats,
            ];
        });

        return [
            'budgetPeriod' => AnalyticsScope::serializePeriod($budgetPeriod),
            'realizationPeriod' => AnalyticsScope::serializePeriod($realizationPeriod),
            'projectionPeriod' => AnalyticsScope::serializePeriod($projectionPeriod),
            'finalizedPeriods' => AnalyticsScope::serializePeriods($finalizedPeriods),
            'directorates' => $directorates->map(fn ($d) => [
                'id' => (int) $d->id,
                'code' => (string) $d->code,
                'name' => (string) $d->name,
            ])->values()->all(),
            'selectedDirectorateId' => $selectedDirectorateId,
            ...$computed,
        ];
    }

    /**
     * Department Summary: Cash Flow Matrix & Categorized Report.
     *
     * @return array<string, mixed>
     */
    public function cashflow(?int $selectedPeriodId, ?int $selectedDirectorateId, string $activeTab = 'matrix'): array
    {
        $finalizedPeriods = RkapPeriod::whereIn('status', ['finalized', 'open'])->orderBy('year', 'desc')->get();

        $activePeriod = $selectedPeriodId
            ? RkapPeriod::whereIn('status', ['finalized', 'open'])->find($selectedPeriodId)
            : null;
        if (!$activePeriod) {
            $currentYear = (int) date('Y');
            $activePeriod = RkapPeriod::where('year', $currentYear)->whereIn('status', ['finalized', 'open'])->first()
                ?? RkapPeriod::whereIn('status', ['finalized', 'open'])->latest()->first();
        }

        $directorates = Directorate::orderBy('code')->get();
        $periodId = $activePeriod?->id ?? 0;

        $cacheKey = AnalyticsCacheService::sectionKey('summary-dept-cashflow', $periodId, null, [
            'dir' => $selectedDirectorateId,
        ]);

        $computed = Cache::remember($cacheKey, AnalyticsCacheService::TTL, function () use ($activePeriod, $selectedDirectorateId) {
            $departmentsQuery = Department::with('directorate')->orderBy('code');
            if ($selectedDirectorateId) {
                $departmentsQuery->where('directorate_id', $selectedDirectorateId);
            }
            $departments = $departmentsQuery->get();

            $cashflowGroups = CashflowGroup::with('reportGroup')->orderBy('code')->get();

            $cfTypeMap = DB::table('coas')
                ->whereNotNull('cashflow_group_id')
                ->whereNull('deleted_at')
                ->selectRaw('cashflow_group_id, cf_type, COUNT(*) as cnt')
                ->groupBy('cashflow_group_id', 'cf_type')
                ->get()
                ->groupBy('cashflow_group_id');

            $cgTypeMap = [];
            foreach ($cfTypeMap as $cgId => $rows) {
                $cashIn = $rows->where('cf_type', 'CASH IN')->sum('cnt');
                $cashOut = $rows->where('cf_type', 'CASH OUT')->sum('cnt');
                $cgTypeMap[$cgId] = ($cashIn >= $cashOut) ? 'inflow' : 'outflow';
            }

            $inflowGroups = $cashflowGroups->filter(fn ($g) => ($cgTypeMap[$g->id] ?? 'outflow') === 'inflow');
            $outflowGroups = $cashflowGroups->filter(fn ($g) => ($cgTypeMap[$g->id] ?? 'outflow') === 'outflow');

            $matrix = [];
            $deptTotals = [];
            $groupTotals = [];

            foreach ($departments as $dept) {
                $deptTotals[$dept->id] = [
                    'inflow_budget' => 0.0, 'inflow_realization' => 0.0, 'inflow_projection' => 0.0,
                    'outflow_budget' => 0.0, 'outflow_realization' => 0.0, 'outflow_projection' => 0.0,
                    'net_budget' => 0.0, 'net_realization' => 0.0, 'net_projection' => 0.0,
                ];
            }
            foreach ($cashflowGroups as $group) {
                $groupTotals[$group->id] = ['budget' => 0.0, 'realization' => 0.0, 'projection' => 0.0];
            }

            if ($activePeriod && $departments->isNotEmpty()) {
                $periodId = $activePeriod->id;
                $deptIds = $departments->pluck('id')->toArray();

                $budgetsRaw = DB::table('rkap_budget_items')
                    ->join('rkap_work_plans', 'rkap_budget_items.rkap_work_plan_id', '=', 'rkap_work_plans.id')
                    ->join('rkap_submissions', 'rkap_work_plans.rkap_submission_id', '=', 'rkap_submissions.id')
                    ->join('bureaus', 'rkap_submissions.bureau_id', '=', 'bureaus.id')
                    ->join('coas', 'rkap_budget_items.account_code', '=', 'coas.code')
                    ->join('cashflow_groups', 'coas.cashflow_group_id', '=', 'cashflow_groups.id')
                    ->where('rkap_submissions.rkap_period_id', $periodId)
                    ->whereIn('bureaus.department_id', $deptIds)
                    ->whereNull('coas.deleted_at')
                    ->whereIn('coas.cf_type', ['CASH IN', 'CASH OUT'])
                    ->selectRaw('bureaus.department_id, cashflow_groups.id as cashflow_group_id, coas.cf_type, SUM(rkap_budget_items.total_price) as budget, SUM(rkap_budget_items.projection) as projection')
                    ->groupBy('bureaus.department_id', 'cashflow_groups.id', 'coas.cf_type')
                    ->get();

                $realizationsRaw = DB::table('rkap_budget_item_realizations')
                    ->join('rkap_budget_items', 'rkap_budget_item_realizations.rkap_budget_item_id', '=', 'rkap_budget_items.id')
                    ->join('rkap_work_plans', 'rkap_budget_items.rkap_work_plan_id', '=', 'rkap_work_plans.id')
                    ->join('rkap_submissions', 'rkap_work_plans.rkap_submission_id', '=', 'rkap_submissions.id')
                    ->join('bureaus', 'rkap_submissions.bureau_id', '=', 'bureaus.id')
                    ->join('coas', 'rkap_budget_items.account_code', '=', 'coas.code')
                    ->join('cashflow_groups', 'coas.cashflow_group_id', '=', 'cashflow_groups.id')
                    ->where('rkap_budget_item_realizations.rkap_period_id', $periodId)
                    ->whereIn('bureaus.department_id', $deptIds)
                    ->whereNull('coas.deleted_at')
                    ->whereIn('coas.cf_type', ['CASH IN', 'CASH OUT'])
                    ->selectRaw('bureaus.department_id, cashflow_groups.id as cashflow_group_id, SUM(rkap_budget_item_realizations.amount) as realization')
                    ->groupBy('bureaus.department_id', 'cashflow_groups.id')
                    ->get();

                $realMap = [];
                foreach ($realizationsRaw as $r) {
                    $realMap[$r->department_id . '_' . $r->cashflow_group_id] = (float) $r->realization;
                }

                foreach ($budgetsRaw as $b) {
                    $deptId = $b->department_id;
                    $cgId = $b->cashflow_group_id;
                    $isInflow = $b->cf_type === 'CASH IN';
                    $budget = (float) $b->budget;
                    $projection = (float) $b->projection;
                    $realization = $realMap[$deptId . '_' . $cgId] ?? 0.0;

                    if (!isset($matrix[$cgId][$deptId])) {
                        $matrix[$cgId][$deptId] = ['budget' => 0.0, 'realization' => 0.0, 'projection' => 0.0];
                    }
                    $matrix[$cgId][$deptId]['budget'] += $budget;
                    $matrix[$cgId][$deptId]['realization'] += $realization;
                    $matrix[$cgId][$deptId]['projection'] += $projection;

                    if (isset($groupTotals[$cgId])) {
                        $groupTotals[$cgId]['budget'] += $budget;
                        $groupTotals[$cgId]['realization'] += $realization;
                        $groupTotals[$cgId]['projection'] += $projection;
                    }

                    if (isset($deptTotals[$deptId])) {
                        if ($isInflow) {
                            $deptTotals[$deptId]['inflow_budget'] += $budget;
                            $deptTotals[$deptId]['inflow_realization'] += $realization;
                            $deptTotals[$deptId]['inflow_projection'] += $projection;
                        } else {
                            $deptTotals[$deptId]['outflow_budget'] += $budget;
                            $deptTotals[$deptId]['outflow_realization'] += $realization;
                            $deptTotals[$deptId]['outflow_projection'] += $projection;
                        }

                        $deptTotals[$deptId]['net_budget'] = $deptTotals[$deptId]['inflow_budget'] - $deptTotals[$deptId]['outflow_budget'];
                        $deptTotals[$deptId]['net_realization'] = $deptTotals[$deptId]['inflow_realization'] - $deptTotals[$deptId]['outflow_realization'];
                        $deptTotals[$deptId]['net_projection'] = $deptTotals[$deptId]['inflow_projection'] - $deptTotals[$deptId]['outflow_projection'];
                    }
                }
            }

            $cfReportGroups = ReportGroup::where('type', 'CF')->orderBy('id')->get();
            $reportData = [];
            foreach ($cfReportGroups as $rg) {
                $reportData[$rg->id] = [
                    'id' => (int) $rg->id,
                    'label' => (string) $rg->name,
                    'rows' => [],
                    'subtotal' => ['budget' => 0.0, 'realization' => 0.0, 'projection' => 0.0],
                ];
            }

            foreach ($cashflowGroups as $cg) {
                $rgId = $cg->report_group_id;
                if (!$rgId || !isset($reportData[$rgId])) {
                    continue;
                }
                $gTot = $groupTotals[$cg->id] ?? ['budget' => 0.0, 'realization' => 0.0, 'projection' => 0.0];
                $isInflow = ($cgTypeMap[$cg->id] ?? 'outflow') === 'inflow';
                $sign = $isInflow ? 1 : -1;

                $reportData[$rgId]['rows'][] = [
                    'code' => (string) $cg->code,
                    'name' => (string) $cg->name,
                    'is_inflow' => $isInflow,
                    'budget' => $gTot['budget'],
                    'realization' => $gTot['realization'],
                    'projection' => $gTot['projection'],
                ];

                $reportData[$rgId]['subtotal']['budget'] += $sign * $gTot['budget'];
                $reportData[$rgId]['subtotal']['realization'] += $sign * $gTot['realization'];
                $reportData[$rgId]['subtotal']['projection'] += $sign * $gTot['projection'];
            }

            $grandTotal = ['budget' => 0.0, 'realization' => 0.0, 'projection' => 0.0];
            foreach ($reportData as $section) {
                $grandTotal['budget'] += $section['subtotal']['budget'];
                $grandTotal['realization'] += $section['subtotal']['realization'];
                $grandTotal['projection'] += $section['subtotal']['projection'];
            }

            $serializeCg = fn ($g) => ['id' => (int) $g->id, 'code' => (string) $g->code, 'name' => (string) $g->name];

            return [
                'departments' => $departments->map(fn ($d) => ['id' => (int) $d->id, 'code' => (string) $d->code, 'name' => (string) $d->name])->values()->all(),
                'inflowGroups' => $inflowGroups->map($serializeCg)->values()->all(),
                'outflowGroups' => $outflowGroups->map($serializeCg)->values()->all(),
                'matrix' => $matrix,
                'deptTotals' => $deptTotals,
                'groupTotals' => $groupTotals,
                'reportData' => array_values($reportData),
                'grandTotal' => $grandTotal,
            ];
        });

        return [
            'activePeriod' => AnalyticsScope::serializePeriod($activePeriod),
            'finalizedPeriods' => AnalyticsScope::serializePeriods($finalizedPeriods),
            'directorates' => $directorates->map(fn ($d) => ['id' => (int) $d->id, 'code' => (string) $d->code, 'name' => (string) $d->name])->values()->all(),
            'selectedDirectorateId' => $selectedDirectorateId,
            'activeTab' => in_array($activeTab, ['matrix', 'report'], true) ? $activeTab : 'matrix',
            ...$computed,
        ];
    }
}

<?php

namespace App\Queries\Analytics;

use App\Models\CashflowGroup;
use App\Models\CfCategory;
use App\Models\FinancialVersion;
use App\Models\RkapPeriod;
use App\Models\User;
use App\Services\AnalyticsCacheService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class CashflowAnalyticsQuery
{
    /**
     * Period-based Cashflow report (inflow/outflow + monthly breakdown).
     *
     * @return array<string, mixed>
     */
    public function cashflow(User $user, ?int $selectedPeriodId): array
    {
        $bureauIds = AnalyticsScope::bureauIds($user);

        $finalizedPeriods = RkapPeriod::whereIn('status', ['finalized', 'open'])
            ->orderBy('year', 'desc')
            ->orderBy('created_at', 'desc')
            ->get();

        $activePeriod = null;
        if ($selectedPeriodId) {
            $activePeriod = RkapPeriod::whereIn('status', ['finalized', 'open'])->find($selectedPeriodId);
        }
        if (!$activePeriod) {
            $currentYear = (int) date('Y');
            $activePeriod = RkapPeriod::where('year', $currentYear)->whereIn('status', ['finalized', 'open'])->first()
                ?? RkapPeriod::whereIn('status', ['finalized', 'open'])->latest()->first()
                ?? RkapPeriod::latest()->first();
        }

        $periodId = $activePeriod?->id ?? 0;
        $cacheKey = AnalyticsCacheService::sectionKey('cashflow', $periodId, $bureauIds);

        $computed = Cache::remember($cacheKey, AnalyticsCacheService::TTL, function () use ($activePeriod, $bureauIds) {
            $inflowGroups = [];
            $outflowGroups = [];
            $cfSummary = [
                'inflow' => ['budget' => 0.0, 'realization' => 0.0, 'projection' => 0.0],
                'outflow' => ['budget' => 0.0, 'realization' => 0.0, 'projection' => 0.0],
                'net' => ['budget' => 0.0, 'realization' => 0.0, 'projection' => 0.0],
            ];
            $cfGroupsMonthly = [
                'inflow' => ['items' => [], 'budget_subtotal' => array_fill(1, 12, 0.0), 'realization_subtotal' => array_fill(1, 12, 0.0), 'projection_subtotal' => array_fill(1, 12, 0.0)],
                'outflow' => ['items' => [], 'budget_subtotal' => array_fill(1, 12, 0.0), 'realization_subtotal' => array_fill(1, 12, 0.0), 'projection_subtotal' => array_fill(1, 12, 0.0)],
            ];
            $cfSummaryMonthly = [
                'inflow' => ['budget' => array_fill(1, 12, 0.0), 'realization' => array_fill(1, 12, 0.0), 'projection' => array_fill(1, 12, 0.0)],
                'outflow' => ['budget' => array_fill(1, 12, 0.0), 'realization' => array_fill(1, 12, 0.0), 'projection' => array_fill(1, 12, 0.0)],
                'net' => ['budget' => array_fill(1, 12, 0.0), 'realization' => array_fill(1, 12, 0.0), 'projection' => array_fill(1, 12, 0.0)],
            ];

            if (!$activePeriod) {
                return compact('inflowGroups', 'outflowGroups', 'cfSummary', 'cfGroupsMonthly', 'cfSummaryMonthly');
            }

            $includeAllStatuses = $activePeriod->status !== 'finalized';
            $cashflowGroups = CashflowGroup::orderBy('code')->get();
            $cf0b9GroupId = $cashflowGroups->firstWhere('code', 'CF0B9')?->id;

            $cfBudgetsRaw = DB::table('rkap_budget_items')
                ->join('rkap_work_plans', 'rkap_budget_items.rkap_work_plan_id', '=', 'rkap_work_plans.id')
                ->join('rkap_submissions', 'rkap_work_plans.rkap_submission_id', '=', 'rkap_submissions.id')
                ->join('coas', 'rkap_budget_items.account_code', '=', 'coas.code')
                ->where('rkap_submissions.rkap_period_id', $activePeriod->id)
                ->when(!$includeAllStatuses, fn ($q) => $q->where('rkap_submissions.status', 'approved'))
                ->when($bureauIds !== null, fn ($q) => $q->whereIn('rkap_submissions.bureau_id', $bureauIds))
                ->whereNull('coas.deleted_at')
                ->whereNotNull('coas.cashflow_group_id')
                ->selectRaw(
                    $cf0b9GroupId
                    ? "coas.cashflow_group_id, SUM(CASE WHEN coas.cashflow_group_id = {$cf0b9GroupId} THEN (CASE WHEN rkap_budget_items.flow_direction = 'OUT' THEN -rkap_budget_items.total_price ELSE rkap_budget_items.total_price END) ELSE rkap_budget_items.total_price END) as total"
                    : 'coas.cashflow_group_id, SUM(rkap_budget_items.total_price) as total'
                )
                ->groupBy('coas.cashflow_group_id')
                ->pluck('total', 'cashflow_group_id')
                ->toArray();

            $cfRealizationsRaw = DB::table('rkap_budget_item_realizations')
                ->join('rkap_budget_items', 'rkap_budget_item_realizations.rkap_budget_item_id', '=', 'rkap_budget_items.id')
                ->join('rkap_work_plans', 'rkap_budget_items.rkap_work_plan_id', '=', 'rkap_work_plans.id')
                ->join('rkap_submissions', 'rkap_work_plans.rkap_submission_id', '=', 'rkap_submissions.id')
                ->join('coas', 'rkap_budget_items.account_code', '=', 'coas.code')
                ->where('rkap_budget_item_realizations.rkap_period_id', $activePeriod->id)
                ->when(!$includeAllStatuses, fn ($q) => $q->where('rkap_submissions.status', 'approved'))
                ->when($bureauIds !== null, fn ($q) => $q->whereIn('rkap_submissions.bureau_id', $bureauIds))
                ->whereNull('coas.deleted_at')
                ->whereNotNull('coas.cashflow_group_id')
                ->selectRaw(
                    $cf0b9GroupId
                    ? "coas.cashflow_group_id, SUM(CASE WHEN coas.cashflow_group_id = {$cf0b9GroupId} THEN (CASE WHEN rkap_budget_items.flow_direction = 'OUT' THEN -rkap_budget_item_realizations.amount ELSE rkap_budget_item_realizations.amount END) ELSE rkap_budget_item_realizations.amount END) as total"
                    : 'coas.cashflow_group_id, SUM(rkap_budget_item_realizations.amount) as total'
                )
                ->groupBy('coas.cashflow_group_id')
                ->pluck('total', 'cashflow_group_id')
                ->toArray();

            $cfProjectionsRaw = DB::table('rkap_budget_items')
                ->join('rkap_work_plans', 'rkap_budget_items.rkap_work_plan_id', '=', 'rkap_work_plans.id')
                ->join('rkap_submissions', 'rkap_work_plans.rkap_submission_id', '=', 'rkap_submissions.id')
                ->join('coas', 'rkap_budget_items.account_code', '=', 'coas.code')
                ->where('rkap_submissions.rkap_period_id', $activePeriod->id)
                ->when(!$includeAllStatuses, fn ($q) => $q->where('rkap_submissions.status', 'approved'))
                ->when($bureauIds !== null, fn ($q) => $q->whereIn('rkap_submissions.bureau_id', $bureauIds))
                ->whereNull('coas.deleted_at')
                ->whereNotNull('coas.cashflow_group_id')
                ->selectRaw(
                    $cf0b9GroupId
                    ? "coas.cashflow_group_id, SUM(CASE WHEN coas.cashflow_group_id = {$cf0b9GroupId} THEN (CASE WHEN rkap_budget_items.flow_direction = 'OUT' THEN -rkap_budget_items.projection ELSE rkap_budget_items.projection END) ELSE rkap_budget_items.projection END) as total"
                    : 'coas.cashflow_group_id, SUM(rkap_budget_items.projection) as total'
                )
                ->groupBy('coas.cashflow_group_id')
                ->pluck('total', 'cashflow_group_id')
                ->toArray();

            $inflowBudgetTotal = 0.0;
            $inflowRealTotal = 0.0;
            $inflowProjTotal = 0.0;
            $outflowBudgetTotal = 0.0;
            $outflowRealTotal = 0.0;
            $outflowProjTotal = 0.0;
            $colorPalette = ['primary', 'info', 'success', 'warning', 'danger', 'secondary', 'dark'];

            foreach ($cashflowGroups as $idx => $cg) {
                $budget = (float) ($cfBudgetsRaw[$cg->id] ?? 0.0);
                $realization = (float) ($cfRealizationsRaw[$cg->id] ?? 0.0);
                $projection = (float) ($cfProjectionsRaw[$cg->id] ?? 0.0);

                $item = [
                    'id' => $cg->id,
                    'code' => $cg->code,
                    'name' => $cg->name,
                    'color' => $colorPalette[$idx % count($colorPalette)],
                    'budget' => $budget,
                    'realization' => $realization,
                    'projection' => $projection,
                ];

                $isInflow = str_starts_with($cg->code, 'CF0A') || $cg->code === 'CF0B10';
                if ($isInflow) {
                    $inflowGroups[] = $item;
                    $inflowBudgetTotal += $budget;
                    $inflowRealTotal += $realization;
                    $inflowProjTotal += $projection;
                } else {
                    $outflowGroups[] = $item;
                    if ($cg->code === 'CF0B9') {
                        $outflowBudgetTotal -= $budget;
                        $outflowRealTotal -= $realization;
                        $outflowProjTotal -= $projection;
                    } else {
                        $outflowBudgetTotal += $budget;
                        $outflowRealTotal += $realization;
                        $outflowProjTotal += $projection;
                    }
                }
            }

            $cfSummary = [
                'inflow' => ['budget' => $inflowBudgetTotal, 'realization' => $inflowRealTotal, 'projection' => $inflowProjTotal],
                'outflow' => ['budget' => $outflowBudgetTotal, 'realization' => $outflowRealTotal, 'projection' => $outflowProjTotal],
                'net' => [
                    'budget' => $inflowBudgetTotal - $outflowBudgetTotal,
                    'realization' => $inflowRealTotal - $outflowRealTotal,
                    'projection' => $inflowProjTotal - $outflowProjTotal,
                ],
            ];

            // Monthly CF
            $cfBudgetsMonthlyRaw = DB::table('rkap_budget_item_monthlies')
                ->join('rkap_budget_items', 'rkap_budget_item_monthlies.rkap_budget_item_id', '=', 'rkap_budget_items.id')
                ->join('rkap_work_plans', 'rkap_budget_items.rkap_work_plan_id', '=', 'rkap_work_plans.id')
                ->join('rkap_submissions', 'rkap_work_plans.rkap_submission_id', '=', 'rkap_submissions.id')
                ->join('coas', 'rkap_budget_items.account_code', '=', 'coas.code')
                ->where('rkap_submissions.rkap_period_id', $activePeriod->id)
                ->when(!$includeAllStatuses, fn ($q) => $q->where('rkap_submissions.status', 'approved'))
                ->when($bureauIds !== null, fn ($q) => $q->whereIn('rkap_submissions.bureau_id', $bureauIds))
                ->whereNull('coas.deleted_at')
                ->whereNotNull('coas.cashflow_group_id')
                ->selectRaw(
                    $cf0b9GroupId
                    ? "coas.cashflow_group_id, rkap_budget_item_monthlies.month, SUM(CASE WHEN coas.cashflow_group_id = {$cf0b9GroupId} THEN (CASE WHEN rkap_budget_items.flow_direction = 'OUT' THEN -rkap_budget_item_monthlies.amount ELSE rkap_budget_item_monthlies.amount END) ELSE rkap_budget_item_monthlies.amount END) as total"
                    : 'coas.cashflow_group_id, rkap_budget_item_monthlies.month, SUM(rkap_budget_item_monthlies.amount) as total'
                )
                ->groupBy('coas.cashflow_group_id', 'rkap_budget_item_monthlies.month')
                ->get();

            $cfRealizationsMonthlyRaw = DB::table('rkap_budget_item_realizations')
                ->join('rkap_budget_items', 'rkap_budget_item_realizations.rkap_budget_item_id', '=', 'rkap_budget_items.id')
                ->join('rkap_work_plans', 'rkap_budget_items.rkap_work_plan_id', '=', 'rkap_work_plans.id')
                ->join('rkap_submissions', 'rkap_work_plans.rkap_submission_id', '=', 'rkap_submissions.id')
                ->join('coas', 'rkap_budget_items.account_code', '=', 'coas.code')
                ->where('rkap_budget_item_realizations.rkap_period_id', $activePeriod->id)
                ->when(!$includeAllStatuses, fn ($q) => $q->where('rkap_submissions.status', 'approved'))
                ->when($bureauIds !== null, fn ($q) => $q->whereIn('rkap_submissions.bureau_id', $bureauIds))
                ->whereNull('coas.deleted_at')
                ->whereNotNull('coas.cashflow_group_id')
                ->selectRaw(
                    $cf0b9GroupId
                    ? "coas.cashflow_group_id, rkap_budget_item_realizations.month, SUM(CASE WHEN coas.cashflow_group_id = {$cf0b9GroupId} THEN (CASE WHEN rkap_budget_items.flow_direction = 'OUT' THEN -rkap_budget_item_realizations.amount ELSE rkap_budget_item_realizations.amount END) ELSE rkap_budget_item_realizations.amount END) as total"
                    : 'coas.cashflow_group_id, rkap_budget_item_realizations.month, SUM(rkap_budget_item_realizations.amount) as total'
                )
                ->groupBy('coas.cashflow_group_id', 'rkap_budget_item_realizations.month')
                ->get();

            $cfProjectionsMonthlyRaw = DB::table('rkap_budget_item_projections')
                ->join('rkap_budget_items', 'rkap_budget_item_projections.rkap_budget_item_id', '=', 'rkap_budget_items.id')
                ->join('rkap_work_plans', 'rkap_budget_items.rkap_work_plan_id', '=', 'rkap_work_plans.id')
                ->join('rkap_submissions', 'rkap_work_plans.rkap_submission_id', '=', 'rkap_submissions.id')
                ->join('coas', 'rkap_budget_items.account_code', '=', 'coas.code')
                ->where('rkap_submissions.rkap_period_id', $activePeriod->id)
                ->when(!$includeAllStatuses, fn ($q) => $q->where('rkap_submissions.status', 'approved'))
                ->when($bureauIds !== null, fn ($q) => $q->whereIn('rkap_submissions.bureau_id', $bureauIds))
                ->whereNull('coas.deleted_at')
                ->whereNotNull('coas.cashflow_group_id')
                ->selectRaw(
                    $cf0b9GroupId
                    ? "coas.cashflow_group_id, rkap_budget_item_projections.month, SUM(CASE WHEN coas.cashflow_group_id = {$cf0b9GroupId} THEN (CASE WHEN rkap_budget_items.flow_direction = 'OUT' THEN -rkap_budget_item_projections.amount ELSE rkap_budget_item_projections.amount END) ELSE rkap_budget_item_projections.amount END) as total"
                    : 'coas.cashflow_group_id, rkap_budget_item_projections.month, SUM(rkap_budget_item_projections.amount) as total'
                )
                ->groupBy('coas.cashflow_group_id', 'rkap_budget_item_projections.month')
                ->get();

            $cfBudgetsMonthly = $this->bucketMonthlyRows($cfBudgetsMonthlyRaw);
            $cfRealizationsMonthly = $this->bucketMonthlyRows($cfRealizationsMonthlyRaw);
            $cfProjectionsMonthly = $this->bucketMonthlyRows($cfProjectionsMonthlyRaw);

            $cfYearlyItems = DB::table('rkap_budget_items')
                ->join('rkap_work_plans', 'rkap_budget_items.rkap_work_plan_id', '=', 'rkap_work_plans.id')
                ->join('rkap_submissions', 'rkap_work_plans.rkap_submission_id', '=', 'rkap_submissions.id')
                ->join('coas', 'rkap_budget_items.account_code', '=', 'coas.code')
                ->where('rkap_submissions.rkap_period_id', $activePeriod->id)
                ->when(!$includeAllStatuses, fn ($q) => $q->where('rkap_submissions.status', 'approved'))
                ->when($bureauIds !== null, fn ($q) => $q->whereIn('rkap_submissions.bureau_id', $bureauIds))
                ->whereNull('coas.deleted_at')
                ->whereNotNull('coas.cashflow_group_id')
                ->where('rkap_budget_items.projection', '>', 0)
                ->whereNotExists(function ($query) use ($activePeriod) {
                    $query->select(DB::raw(1))
                        ->from('rkap_budget_item_projections')
                        ->whereRaw('rkap_budget_item_projections.rkap_budget_item_id = rkap_budget_items.id')
                        ->where('rkap_budget_item_projections.rkap_period_id', $activePeriod->id);
                })
                ->select('rkap_budget_items.id', 'rkap_budget_items.projection', 'rkap_budget_items.flow_direction', 'coas.cashflow_group_id')
                ->get();

            $cfYearlyItemIds = $cfYearlyItems->pluck('id')->toArray();
            $cfMonthlyPlans = !empty($cfYearlyItemIds)
                ? DB::table('rkap_budget_item_monthlies')
                    ->whereIn('rkap_budget_item_id', $cfYearlyItemIds)
                    ->select('rkap_budget_item_id', 'month', 'amount')
                    ->get()
                    ->groupBy('rkap_budget_item_id')
                : collect();

            foreach ($cfYearlyItems as $item) {
                $cgId = $item->cashflow_group_id;
                $yearlyProj = (float) $item->projection;
                if ($cf0b9GroupId !== null && (int) $cgId === (int) $cf0b9GroupId && ($item->flow_direction ?? 'OUT') === 'OUT') {
                    $yearlyProj = -$yearlyProj;
                }
                if (!isset($cfProjectionsMonthly[$cgId])) {
                    $cfProjectionsMonthly[$cgId] = array_fill(1, 12, 0.0);
                }
                $plans = $cfMonthlyPlans->get($item->id, collect());
                $planTotal = $plans->sum('amount');
                if ($planTotal > 0) {
                    foreach ($plans as $plan) {
                        $cfProjectionsMonthly[$cgId][(int) $plan->month] += $yearlyProj * ((float) $plan->amount / $planTotal);
                    }
                } else {
                    $share = $yearlyProj / 12.0;
                    for ($m = 1; $m <= 12; $m++) {
                        $cfProjectionsMonthly[$cgId][$m] += $share;
                    }
                }
            }

            foreach ($cashflowGroups as $idx => $cg) {
                $budget = $cfBudgetsMonthly[$cg->id] ?? array_fill(1, 12, 0.0);
                $realization = $cfRealizationsMonthly[$cg->id] ?? array_fill(1, 12, 0.0);
                $projection = $cfProjectionsMonthly[$cg->id] ?? array_fill(1, 12, 0.0);

                $isInflow = str_starts_with($cg->code, 'CF0A') || $cg->code === 'CF0B10';
                $side = $isInflow ? 'inflow' : 'outflow';

                $cfGroupsMonthly[$side]['items'][] = [
                    'id' => $cg->id,
                    'code' => $cg->code,
                    'name' => $cg->name,
                    'color' => $colorPalette[$idx % count($colorPalette)],
                    'budget' => $budget,
                    'realization' => $realization,
                    'projection' => $projection,
                ];

                for ($m = 1; $m <= 12; $m++) {
                    if ($cg->code === 'CF0B9') {
                        $cfGroupsMonthly[$side]['budget_subtotal'][$m] -= $budget[$m];
                        $cfGroupsMonthly[$side]['realization_subtotal'][$m] -= $realization[$m];
                        $cfGroupsMonthly[$side]['projection_subtotal'][$m] -= $projection[$m];
                    } else {
                        $cfGroupsMonthly[$side]['budget_subtotal'][$m] += $budget[$m];
                        $cfGroupsMonthly[$side]['realization_subtotal'][$m] += $realization[$m];
                        $cfGroupsMonthly[$side]['projection_subtotal'][$m] += $projection[$m];
                    }
                }
            }

            $cfSummaryMonthly = [
                'inflow' => [
                    'budget' => $cfGroupsMonthly['inflow']['budget_subtotal'],
                    'realization' => $cfGroupsMonthly['inflow']['realization_subtotal'],
                    'projection' => $cfGroupsMonthly['inflow']['projection_subtotal'],
                ],
                'outflow' => [
                    'budget' => $cfGroupsMonthly['outflow']['budget_subtotal'],
                    'realization' => $cfGroupsMonthly['outflow']['realization_subtotal'],
                    'projection' => $cfGroupsMonthly['outflow']['projection_subtotal'],
                ],
                'net' => ['budget' => array_fill(1, 12, 0.0), 'realization' => array_fill(1, 12, 0.0), 'projection' => array_fill(1, 12, 0.0)],
            ];

            for ($m = 1; $m <= 12; $m++) {
                $cfSummaryMonthly['net']['budget'][$m] = $cfGroupsMonthly['inflow']['budget_subtotal'][$m] - $cfGroupsMonthly['outflow']['budget_subtotal'][$m];
                $cfSummaryMonthly['net']['realization'][$m] = $cfGroupsMonthly['inflow']['realization_subtotal'][$m] - $cfGroupsMonthly['outflow']['realization_subtotal'][$m];
                $cfSummaryMonthly['net']['projection'][$m] = $cfGroupsMonthly['inflow']['projection_subtotal'][$m] - $cfGroupsMonthly['outflow']['projection_subtotal'][$m];
            }

            return compact('inflowGroups', 'outflowGroups', 'cfSummary', 'cfGroupsMonthly', 'cfSummaryMonthly');
        });

        return [
            'activePeriod' => AnalyticsScope::serializePeriod($activePeriod),
            'finalizedPeriods' => AnalyticsScope::serializePeriods($finalizedPeriods),
            ...$computed,
        ];
    }

    /**
     * Multi-version Cash Flow Matrix.
     *
     * @return array<string, mixed>
     */
    public function cashflowMatrix(): array
    {
        $cacheKey = AnalyticsCacheService::globalKey('cashflow_matrix_v2');

        return Cache::remember($cacheKey, AnalyticsCacheService::TTL, function () {
            $versions = FinancialVersion::orderBy('version_id')->get();
            $rkapPeriods = RkapPeriod::orderByDesc('year')->orderByDesc('id')->get();
            $categories = CfCategory::with(['lineItems.facts'])->orderBy('category_id')->get();

            $matrix = [];
            foreach ($categories as $category) {
                foreach ($category->lineItems as $item) {
                    $matrix[$item->item_code] = [];
                    foreach ($versions as $version) {
                        $matrix[$item->item_code][$version->version_id] = 0.0;
                    }
                    foreach ($item->facts as $fact) {
                        $matrix[$item->item_code][$fact->version_id] = (float) $fact->amount;
                    }
                }
            }

            $categorySubtotals = [];
            foreach ($categories as $category) {
                $categorySubtotals[$category->category_id] = [];
                foreach ($versions as $version) {
                    $subtotal = 0.0;
                    if ($category->category_id <= 3) {
                        foreach ($category->lineItems as $item) {
                            $subtotal += $matrix[$item->item_code][$version->version_id] ?? 0.0;
                        }
                    }
                    $categorySubtotals[$category->category_id][$version->version_id] = $subtotal;
                }
            }

            $netCashFlows = [];
            foreach ($versions as $version) {
                $netCashFlows[$version->version_id] =
                    ($categorySubtotals[1][$version->version_id] ?? 0.0) +
                    ($categorySubtotals[2][$version->version_id] ?? 0.0) +
                    ($categorySubtotals[3][$version->version_id] ?? 0.0);
            }

            $endingBalances = [];
            foreach ($versions as $version) {
                $netCf = $netCashFlows[$version->version_id];
                $selisihKurs = $matrix['CF0D1'][$version->version_id] ?? 0.0;
                $saldoAwal = $matrix['CF_BEGINNING'][$version->version_id] ?? 0.0;
                $endingBalances[$version->version_id] = $netCf + $selisihKurs + $saldoAwal;
            }

            return [
                'versions' => $versions->map(fn ($v) => [
                    'version_id' => (int) $v->version_id,
                    'name' => (string) $v->name,
                    'year' => (int) $v->year,
                ])->values()->all(),
                'categories' => $categories->map(fn ($cat) => [
                    'category_id' => (int) $cat->category_id,
                    'name' => (string) $cat->name,
                    'line_items' => $cat->lineItems->map(fn ($item) => [
                        'item_code' => (string) $item->item_code,
                        'description' => (string) $item->description,
                    ])->values()->all(),
                ])->values()->all(),
                'matrix' => $matrix,
                'categorySubtotals' => $categorySubtotals,
                'netCashFlows' => $netCashFlows,
                'endingBalances' => $endingBalances,
                'rkapPeriods' => AnalyticsScope::serializePeriods($rkapPeriods),
            ];
        });
    }

    /**
     * @param iterable<int, object> $rows
     * @return array<int, array<int, float>>
     */
    private function bucketMonthlyRows(iterable $rows): array
    {
        $out = [];
        foreach ($rows as $row) {
            $cgId = $row->cashflow_group_id;
            $month = (int) $row->month;
            if (!isset($out[$cgId])) {
                $out[$cgId] = array_fill(1, 12, 0.0);
            }
            $out[$cgId][$month] += (float) $row->total;
        }

        return $out;
    }
}

<?php

namespace App\Queries\Analytics;

use App\Models\CdsGroup;
use App\Models\Coa;
use App\Models\RkapPeriod;
use App\Services\AnalyticsCacheService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class CdsReportQuery
{
    /**
     * @return array<string, mixed>
     */
    public function execute(?int $selectedPeriodId, ?int $selectedMonth): array
    {
        $periods = RkapPeriod::orderBy('year', 'desc')->get();

        $activePeriod = $selectedPeriodId
            ? RkapPeriod::find($selectedPeriodId)
            : (RkapPeriod::where('status', 'finalized')->latest('year')->first() ?? RkapPeriod::latest()->first());

        $periodId = $activePeriod?->id ?? 0;
        $cacheKey = AnalyticsCacheService::sectionKey('cds-report', $periodId, null, ['month' => $selectedMonth]);

        $computed = Cache::remember($cacheKey, AnalyticsCacheService::TTL, function () use ($activePeriod, $selectedMonth) {
            $cdsGroups = CdsGroup::with(['coaGroups', 'cashflowGroups'])->orderBy('code')->get();
            $reportData = [];
            $grandTotalBudget = 0.0;
            $grandTotalRealization = 0.0;
            $grandTotalProjection = 0.0;

            if ($activePeriod) {
                $periodId = $activePeriod->id;

                foreach ($cdsGroups as $group) {
                    $coaGroupIds = $group->coaGroups->pluck('id')->toArray();
                    $cashflowGroupIds = $group->cashflowGroups->pluck('id')->toArray();

                    $coaCodes = [];
                    if (!empty($coaGroupIds) || !empty($cashflowGroupIds)) {
                        $coaCodes = DB::table('coas')
                            ->whereNull('deleted_at')
                            ->where(function ($q) use ($coaGroupIds, $cashflowGroupIds) {
                                if (!empty($coaGroupIds)) {
                                    $q->whereIn('coa_group_id', $coaGroupIds);
                                }
                                if (!empty($cashflowGroupIds)) {
                                    $q->orWhereIn('cashflow_group_id', $cashflowGroupIds);
                                }
                            })
                            ->pluck('code')
                            ->toArray();
                    }

                    $budget = 0.0;
                    $realization = 0.0;
                    $projection = 0.0;
                    $detailCoaGroups = [];

                    if (!empty($coaCodes)) {
                        $budget = $this->calculateCashFlowBudget($coaCodes, $periodId, $selectedMonth, $group->code);
                        $realization = $this->calculateRealization($coaCodes, $periodId, $selectedMonth, $group->code);
                        $projection = $this->calculateProjection($coaCodes, $periodId, $selectedMonth, $group->code);
                    }

                    foreach ($group->coaGroups as $cg) {
                        $cgCoaCodes = DB::table('coas')->where('coa_group_id', $cg->id)->whereNull('deleted_at')->pluck('code')->toArray();
                        $detailCoaGroups[] = [
                            'type' => 'COA Group',
                            'code' => (string) $cg->code,
                            'name' => (string) $cg->name,
                            'budget' => $this->calculateCashFlowBudget($cgCoaCodes, $periodId, $selectedMonth, $group->code),
                        ];
                    }

                    foreach ($group->cashflowGroups as $cfg) {
                        $cfgCoaCodes = DB::table('coas')->where('cashflow_group_id', $cfg->id)->whereNull('deleted_at')->pluck('code')->toArray();
                        $detailCoaGroups[] = [
                            'type' => 'Cash Flow Group',
                            'code' => (string) $cfg->code,
                            'name' => (string) $cfg->name,
                            'budget' => $this->calculateCashFlowBudget($cfgCoaCodes, $periodId, $selectedMonth, $group->code),
                        ];
                    }

                    $absorptionRate = $budget != 0.0 ? round(($realization / $budget) * 100, 1) : 0.0;
                    $outlookRate = $budget != 0.0 ? round(($projection / $budget) * 100, 1) : 0.0;

                    $reportData[] = [
                        'group' => [
                            'id' => (int) $group->id,
                            'code' => (string) $group->code,
                            'name' => (string) $group->name,
                        ],
                        'budget' => $budget,
                        'realization' => $realization,
                        'projection' => $projection,
                        'absorption_rate' => $absorptionRate,
                        'outlook_rate' => $outlookRate,
                        'details' => $detailCoaGroups,
                    ];

                    $grandTotalBudget += $budget;
                    $grandTotalRealization += $realization;
                    $grandTotalProjection += $projection;
                }
            }

            $grandAbsorption = $grandTotalBudget != 0.0 ? round(($grandTotalRealization / $grandTotalBudget) * 100, 1) : 0.0;

            return compact('reportData', 'grandTotalBudget', 'grandTotalRealization', 'grandTotalProjection', 'grandAbsorption');
        });

        return [
            'periods' => AnalyticsScope::serializePeriods($periods),
            'selectedPeriodId' => $activePeriod?->id,
            'selectedMonth' => $selectedMonth,
            ...$computed,
        ];
    }

    private function getDirectionMultiplierSql(?string $cdsGroupCode = null): string
    {
        if ($cdsGroupCode) {
            $code = strtoupper(trim($cdsGroupCode));
            if (in_array($code, ['CDS001', 'CDS002', 'CDS003'], true)) {
                return '1';
            }
            if (in_array($code, ['CDS004', 'CDS005', 'CDS006', 'CDS007', 'CDS008', 'CDS009'], true)) {
                return '-1';
            }
        }

        $forexCond = Coa::forexSqlCondition('rkap_budget_items.account_code');
        return "(CASE WHEN {$forexCond} AND rkap_budget_items.is_gain = false THEN -1 WHEN rkap_budget_items.flow_direction = 'IN' THEN 1 WHEN rkap_budget_items.flow_direction = 'OUT' THEN -1 WHEN coa_categories.group = 'Revenue' OR coa_categories.key = 'non_operating_revenue' OR coas.code LIKE '4%' OR coas.code LIKE '71%' THEN 1 ELSE -1 END)";
    }

    /**
     * @param array<string> $coaCodes
     */
    private function calculateCashFlowBudget(array $coaCodes, int $periodId, ?int $monthFilter = null, ?string $cdsGroupCode = null): float
    {
        if (empty($coaCodes)) {
            return 0.0;
        }

        $multiplier = $this->getDirectionMultiplierSql($cdsGroupCode);

        $baseQuery = DB::table('rkap_budget_items')
            ->join('rkap_work_plans', 'rkap_budget_items.rkap_work_plan_id', '=', 'rkap_work_plans.id')
            ->join('rkap_submissions', 'rkap_work_plans.rkap_submission_id', '=', 'rkap_submissions.id')
            ->leftJoin('coas', function ($join) {
                $join->on('rkap_budget_items.account_code', '=', 'coas.code')
                    ->whereNull('coas.deleted_at');
            })
            ->leftJoin('coa_categories', 'coas.coa_category_id', '=', 'coa_categories.id')
            ->where('rkap_submissions.rkap_period_id', $periodId)
            ->whereIn('rkap_budget_items.account_code', $coaCodes);

        if ($monthFilter) {
            return (float) $baseQuery
                ->leftJoin('rkap_budget_item_cash_outs', function ($join) use ($monthFilter) {
                    $join->on('rkap_budget_items.id', '=', 'rkap_budget_item_cash_outs.rkap_budget_item_id')
                        ->where('rkap_budget_item_cash_outs.month', '=', $monthFilter);
                })
                ->leftJoin('rkap_budget_item_monthlies', function ($join) use ($monthFilter) {
                    $join->on('rkap_budget_items.id', '=', 'rkap_budget_item_monthlies.rkap_budget_item_id')
                        ->where('rkap_budget_item_monthlies.month', '=', $monthFilter);
                })
                ->selectRaw("SUM(COALESCE(rkap_budget_item_cash_outs.amount, rkap_budget_item_monthlies.amount, rkap_budget_items.total_price / 12.0) * {$multiplier}) as total")
                ->value('total');
        }

        return (float) $baseQuery
            ->leftJoin(
                DB::raw('(SELECT rkap_budget_item_id, SUM(amount) as cash_out_total FROM rkap_budget_item_cash_outs GROUP BY rkap_budget_item_id) as co'),
                'co.rkap_budget_item_id',
                '=',
                'rkap_budget_items.id'
            )
            ->selectRaw("SUM(COALESCE(co.cash_out_total, rkap_budget_items.total_price) * {$multiplier}) as total")
            ->value('total');
    }

    /**
     * @param array<string> $coaCodes
     */
    private function calculateRealization(array $coaCodes, int $periodId, ?int $monthFilter = null, ?string $cdsGroupCode = null): float
    {
        if (empty($coaCodes)) {
            return 0.0;
        }

        $multiplier = $this->getDirectionMultiplierSql($cdsGroupCode);

        $query = DB::table('rkap_budget_item_realizations')
            ->join('rkap_budget_items', 'rkap_budget_item_realizations.rkap_budget_item_id', '=', 'rkap_budget_items.id')
            ->join('rkap_work_plans', 'rkap_budget_items.rkap_work_plan_id', '=', 'rkap_work_plans.id')
            ->join('rkap_submissions', 'rkap_work_plans.rkap_submission_id', '=', 'rkap_submissions.id')
            ->leftJoin('coas', function ($join) {
                $join->on('rkap_budget_items.account_code', '=', 'coas.code')
                    ->whereNull('coas.deleted_at');
            })
            ->leftJoin('coa_categories', 'coas.coa_category_id', '=', 'coa_categories.id')
            ->where('rkap_budget_item_realizations.rkap_period_id', $periodId)
            ->whereIn('rkap_budget_items.account_code', $coaCodes);

        if ($monthFilter) {
            $query->where('rkap_budget_item_realizations.month', $monthFilter);
        }

        return (float) $query->selectRaw("SUM(rkap_budget_item_realizations.amount * {$multiplier}) as total")->value('total');
    }

    /**
     * @param array<string> $coaCodes
     */
    private function calculateProjection(array $coaCodes, int $periodId, ?int $monthFilter = null, ?string $cdsGroupCode = null): float
    {
        if (empty($coaCodes)) {
            return 0.0;
        }

        $multiplier = $this->getDirectionMultiplierSql($cdsGroupCode);

        $baseQuery = DB::table('rkap_budget_items')
            ->join('rkap_work_plans', 'rkap_budget_items.rkap_work_plan_id', '=', 'rkap_work_plans.id')
            ->join('rkap_submissions', 'rkap_work_plans.rkap_submission_id', '=', 'rkap_submissions.id')
            ->leftJoin('coas', function ($join) {
                $join->on('rkap_budget_items.account_code', '=', 'coas.code')
                    ->whereNull('coas.deleted_at');
            })
            ->leftJoin('coa_categories', 'coas.coa_category_id', '=', 'coa_categories.id')
            ->where('rkap_submissions.rkap_period_id', $periodId)
            ->whereIn('rkap_budget_items.account_code', $coaCodes);

        if ($monthFilter) {
            return (float) $baseQuery
                ->leftJoin('rkap_budget_item_projections', function ($join) use ($monthFilter) {
                    $join->on('rkap_budget_items.id', '=', 'rkap_budget_item_projections.rkap_budget_item_id')
                        ->where('rkap_budget_item_projections.month', '=', $monthFilter);
                })
                ->selectRaw("SUM(COALESCE(rkap_budget_item_projections.amount, rkap_budget_items.projection / 12.0) * {$multiplier}) as total")
                ->value('total');
        }

        return (float) $baseQuery->selectRaw("SUM(rkap_budget_items.projection * {$multiplier}) as total")->value('total');
    }
}

<?php

namespace App\Queries\Analytics;

use App\Models\Coa;
use App\Models\RkapPeriod;
use App\Models\User;
use App\Services\AnalyticsCacheService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class AnalyticsDrilldownQuery
{
    /**
     * @return Collection<int, object>
     */
    public function coaGroupDetail(User $user, array $coaGroupIds, int $periodId): Collection
    {
        if (empty($coaGroupIds) || !$periodId) {
            return collect();
        }

        $bureauIds = AnalyticsScope::bureauIds($user);
        $period = RkapPeriod::find($periodId);
        $includeAllStatuses = $period && $period->status !== 'finalized';

        $cacheKey = AnalyticsCacheService::detailKey('coa-group', $periodId, implode('-', $coaGroupIds), $bureauIds);

        return Cache::remember($cacheKey, AnalyticsCacheService::DETAIL_TTL, function () use ($periodId, $coaGroupIds, $bureauIds, $includeAllStatuses) {
            $forexCond = Coa::forexSqlCondition('rkap_budget_items.account_code');

            return DB::table('rkap_budget_items')
                ->join('rkap_work_plans', 'rkap_budget_items.rkap_work_plan_id', '=', 'rkap_work_plans.id')
                ->join('rkap_submissions', 'rkap_work_plans.rkap_submission_id', '=', 'rkap_submissions.id')
                ->join('coas', 'rkap_budget_items.account_code', '=', 'coas.code')
                ->join('coa_groups', 'coas.coa_group_id', '=', 'coa_groups.id')
                ->join('bureaus', 'rkap_submissions.bureau_id', '=', 'bureaus.id')
                ->join('departments', 'bureaus.department_id', '=', 'departments.id')
                ->join('directorates', 'departments.directorate_id', '=', 'directorates.id')
                ->leftJoin('activities', 'rkap_work_plans.activity_id', '=', 'activities.id')
                ->leftJoin('work_plans', 'rkap_work_plans.work_plan_id', '=', 'work_plans.id')
                ->leftJoin(DB::raw('(SELECT rkap_budget_item_id, SUM(amount) as realization_total FROM rkap_budget_item_realizations WHERE rkap_period_id = ' . $periodId . ' GROUP BY rkap_budget_item_id) as rl'), 'rl.rkap_budget_item_id', '=', 'rkap_budget_items.id')
                ->whereIn('coa_groups.id', $coaGroupIds)
                ->where('rkap_submissions.rkap_period_id', $periodId)
                ->when(!$includeAllStatuses, fn ($q) => $q->where('rkap_submissions.status', 'approved'))
                ->when($bureauIds !== null, fn ($q) => $q->whereIn('rkap_submissions.bureau_id', $bureauIds))
                ->whereNull('coas.deleted_at')
                ->selectRaw("
                    rkap_submissions.id as submission_id,
                    rkap_work_plans.id as rkap_work_plan_id,
                    rkap_work_plans.work_plan_id,
                    rkap_work_plans.activity_id,
                    coas.code as coa_code,
                    coas.title as coa_title,
                    COALESCE(work_plans.code, rkap_work_plans.program_code) as program_code,
                    COALESCE(work_plans.title, rkap_work_plans.program_name) as program_name,
                    COALESCE(activities.code, rkap_work_plans.program_code) as activity_code,
                    COALESCE(activities.title, rkap_work_plans.program_name) as activity_title,
                    directorates.code as directorate_code,
                    departments.code as department_code,
                    bureaus.code as bureau_code,
                    SUM(CASE WHEN {$forexCond} AND rkap_budget_items.is_gain = false THEN -rkap_budget_items.total_price ELSE rkap_budget_items.total_price END) as budget,
                    SUM(CASE WHEN {$forexCond} AND rkap_budget_items.is_gain = false THEN -COALESCE(rl.realization_total, 0) ELSE COALESCE(rl.realization_total, 0) END) as realization,
                    SUM(CASE WHEN {$forexCond} AND rkap_budget_items.is_gain = false THEN -rkap_budget_items.projection ELSE rkap_budget_items.projection END) as projection
                ")
                ->groupBy(
                    'rkap_submissions.id',
                    'rkap_work_plans.id',
                    'rkap_work_plans.work_plan_id',
                    'rkap_work_plans.activity_id',
                    'coas.code',
                    'coas.title',
                    'work_plans.code',
                    'work_plans.title',
                    'rkap_work_plans.program_code',
                    'rkap_work_plans.program_name',
                    'activities.code',
                    'activities.title',
                    'directorates.code',
                    'departments.code',
                    'bureaus.code'
                )
                ->orderBy('coas.code')
                ->orderBy('rkap_work_plans.id')
                ->get();
        });
    }

    /**
     * @return Collection<int, object>
     */
    public function cashflowGroupDetail(User $user, int $cashflowGroupId, int $periodId): Collection
    {
        if (!$cashflowGroupId || !$periodId) {
            return collect();
        }

        $bureauIds = AnalyticsScope::bureauIds($user);
        $cacheKey = AnalyticsCacheService::detailKey('cashflow-group', $periodId, $cashflowGroupId, $bureauIds);

        return Cache::remember($cacheKey, AnalyticsCacheService::DETAIL_TTL, function () use ($periodId, $cashflowGroupId, $bureauIds) {
            return DB::table('rkap_budget_items')
                ->join('rkap_work_plans', 'rkap_budget_items.rkap_work_plan_id', '=', 'rkap_work_plans.id')
                ->join('rkap_submissions', 'rkap_work_plans.rkap_submission_id', '=', 'rkap_submissions.id')
                ->join('coas', 'rkap_budget_items.account_code', '=', 'coas.code')
                ->join('bureaus', 'rkap_submissions.bureau_id', '=', 'bureaus.id')
                ->join('departments', 'bureaus.department_id', '=', 'departments.id')
                ->join('directorates', 'departments.directorate_id', '=', 'directorates.id')
                ->leftJoin(DB::raw('(SELECT rkap_budget_item_id, SUM(amount) as realization_total FROM rkap_budget_item_realizations WHERE rkap_period_id = ' . $periodId . ' GROUP BY rkap_budget_item_id) as rl'), 'rl.rkap_budget_item_id', '=', 'rkap_budget_items.id')
                ->where('coas.cashflow_group_id', $cashflowGroupId)
                ->where('rkap_submissions.rkap_period_id', $periodId)
                ->where('rkap_submissions.status', 'approved')
                ->when($bureauIds !== null, fn ($q) => $q->whereIn('rkap_submissions.bureau_id', $bureauIds))
                ->whereNull('coas.deleted_at')
                ->selectRaw('
                    coas.code as coa_code,
                    coas.title as coa_title,
                    rkap_work_plans.program_code,
                    rkap_work_plans.program_name,
                    directorates.code as directorate_code,
                    departments.code as department_code,
                    bureaus.code as bureau_code,
                    SUM(rkap_budget_items.total_price) as budget,
                    SUM(COALESCE(rl.realization_total, 0)) as realization,
                    SUM(rkap_budget_items.projection) as projection
                ')
                ->groupBy('coas.code', 'coas.title', 'rkap_work_plans.program_code', 'rkap_work_plans.program_name', 'directorates.code', 'departments.code', 'bureaus.code')
                ->orderBy('coas.code')
                ->orderBy('rkap_work_plans.program_code')
                ->get();
        });
    }

    /**
     * @return Collection<int, object>
     */
    public function differenceGroupDetail(User $user, int $differenceGroupId, int $periodId): Collection
    {
        if (!$differenceGroupId || !$periodId) {
            return collect();
        }

        $bureauIds = AnalyticsScope::bureauIds($user);
        $cacheKey = AnalyticsCacheService::detailKey('difference-group', $periodId, $differenceGroupId, $bureauIds);

        return Cache::remember($cacheKey, AnalyticsCacheService::DETAIL_TTL, function () use ($periodId, $differenceGroupId, $bureauIds) {
            return DB::table('rkap_budget_items')
                ->join('rkap_work_plans', 'rkap_budget_items.rkap_work_plan_id', '=', 'rkap_work_plans.id')
                ->join('rkap_submissions', 'rkap_work_plans.rkap_submission_id', '=', 'rkap_submissions.id')
                ->join('coas', 'rkap_budget_items.account_code', '=', 'coas.code')
                ->leftJoin('difference_group_coa', function ($join) {
                    $join->on('coas.id', '=', 'difference_group_coa.coa_id')
                        ->whereNull('rkap_budget_items.difference_group_id');
                })
                ->join('bureaus', 'rkap_submissions.bureau_id', '=', 'bureaus.id')
                ->join('departments', 'bureaus.department_id', '=', 'departments.id')
                ->join('directorates', 'departments.directorate_id', '=', 'directorates.id')
                ->leftJoin(DB::raw('(SELECT rkap_budget_item_id, SUM(amount) as realization_total FROM rkap_budget_item_realizations WHERE rkap_period_id = ' . $periodId . ' GROUP BY rkap_budget_item_id) as rl'), 'rl.rkap_budget_item_id', '=', 'rkap_budget_items.id')
                ->where(DB::raw('COALESCE(rkap_budget_items.difference_group_id, difference_group_coa.difference_group_id)'), $differenceGroupId)
                ->where('rkap_submissions.rkap_period_id', $periodId)
                ->where('rkap_submissions.status', 'approved')
                ->when($bureauIds !== null, fn ($q) => $q->whereIn('rkap_submissions.bureau_id', $bureauIds))
                ->whereNull('coas.deleted_at')
                ->selectRaw('
                    coas.code as coa_code,
                    coas.title as coa_title,
                    rkap_work_plans.program_code,
                    rkap_work_plans.program_name,
                    directorates.code as directorate_code,
                    departments.code as department_code,
                    bureaus.code as bureau_code,
                    SUM(rkap_budget_items.total_price) as budget,
                    SUM(COALESCE(rl.realization_total, 0)) as realization,
                    SUM(rkap_budget_items.projection) as projection
                ')
                ->groupBy('coas.code', 'coas.title', 'rkap_work_plans.program_code', 'rkap_work_plans.program_name', 'directorates.code', 'departments.code', 'bureaus.code')
                ->orderBy('coas.code')
                ->orderBy('rkap_work_plans.program_code')
                ->get();
        });
    }

    /**
     * @return Collection<int, object>
     */
    public function coaDetail(User $user, string $coaCode, int $periodId): Collection
    {
        if ($coaCode === '' || !$periodId) {
            return collect();
        }

        $bureauIds = AnalyticsScope::bureauIds($user);
        $period = RkapPeriod::find($periodId);
        $includeAllStatuses = $period && $period->status !== 'finalized';

        $sanitizedCoa = (int) filter_var($coaCode, FILTER_SANITIZE_NUMBER_INT);
        $cacheKey = AnalyticsCacheService::detailKey('coa-code-detail', $periodId, $sanitizedCoa, $bureauIds);

        return Cache::remember($cacheKey, AnalyticsCacheService::DETAIL_TTL, function () use ($periodId, $coaCode, $bureauIds, $includeAllStatuses) {
            $forexCond = Coa::forexSqlCondition('rkap_budget_items.account_code');

            return DB::table('rkap_budget_items')
                ->join('rkap_work_plans', 'rkap_budget_items.rkap_work_plan_id', '=', 'rkap_work_plans.id')
                ->join('rkap_submissions', 'rkap_work_plans.rkap_submission_id', '=', 'rkap_submissions.id')
                ->join('coas', 'rkap_budget_items.account_code', '=', 'coas.code')
                ->join('bureaus', 'rkap_submissions.bureau_id', '=', 'bureaus.id')
                ->join('departments', 'bureaus.department_id', '=', 'departments.id')
                ->join('directorates', 'departments.directorate_id', '=', 'directorates.id')
                ->leftJoin(DB::raw('(SELECT rkap_budget_item_id, SUM(amount) as realization_total FROM rkap_budget_item_realizations WHERE rkap_period_id = ' . $periodId . ' GROUP BY rkap_budget_item_id) as rl'), 'rl.rkap_budget_item_id', '=', 'rkap_budget_items.id')
                ->where('coas.code', $coaCode)
                ->where('rkap_submissions.rkap_period_id', $periodId)
                ->when(!$includeAllStatuses, fn ($q) => $q->where('rkap_submissions.status', 'approved'))
                ->when($bureauIds !== null, fn ($q) => $q->whereIn('rkap_submissions.bureau_id', $bureauIds))
                ->whereNull('coas.deleted_at')
                ->selectRaw("
                    coas.code as coa_code,
                    coas.title as coa_title,
                    rkap_work_plans.program_code,
                    rkap_work_plans.program_name,
                    directorates.code as directorate_code,
                    departments.code as department_code,
                    bureaus.code as bureau_code,
                    SUM(CASE WHEN {$forexCond} AND rkap_budget_items.is_gain = false THEN -rkap_budget_items.total_price ELSE rkap_budget_items.total_price END) as budget,
                    SUM(CASE WHEN {$forexCond} AND rkap_budget_items.is_gain = false THEN -COALESCE(rl.realization_total, 0) ELSE COALESCE(rl.realization_total, 0) END) as realization,
                    SUM(CASE WHEN {$forexCond} AND rkap_budget_items.is_gain = false THEN -rkap_budget_items.projection ELSE rkap_budget_items.projection END) as projection
                ")
                ->groupBy('coas.code', 'coas.title', 'rkap_work_plans.program_code', 'rkap_work_plans.program_name', 'directorates.code', 'departments.code', 'bureaus.code')
                ->orderBy('rkap_work_plans.program_code')
                ->get();
        });
    }

    /**
     * @return Collection<int, object>
     */
    public function summaryDeptDetail(int $periodId, int $deptId, string|int|null $reportGroupId): Collection
    {
        if (!$periodId || !$deptId) {
            return collect();
        }

        $period = RkapPeriod::find($periodId);
        $includeAllStatuses = $period && $period->status !== 'finalized';
        $isCapex = $reportGroupId === 'capex';
        $forexCond = Coa::forexSqlCondition('rkap_budget_items.account_code');

        $query = DB::table('rkap_budget_items')
            ->join('rkap_work_plans', 'rkap_budget_items.rkap_work_plan_id', '=', 'rkap_work_plans.id')
            ->join('rkap_submissions', 'rkap_work_plans.rkap_submission_id', '=', 'rkap_submissions.id')
            ->join('coas', 'rkap_budget_items.account_code', '=', 'coas.code')
            ->join('bureaus', 'rkap_submissions.bureau_id', '=', 'bureaus.id')
            ->join('departments', 'bureaus.department_id', '=', 'departments.id')
            ->join('directorates', 'departments.directorate_id', '=', 'directorates.id')
            ->leftJoin(DB::raw('(SELECT rkap_budget_item_id, SUM(amount) as realization_total FROM rkap_budget_item_realizations WHERE rkap_period_id = ' . $periodId . ' GROUP BY rkap_budget_item_id) as rl'), 'rl.rkap_budget_item_id', '=', 'rkap_budget_items.id')
            ->where('rkap_submissions.rkap_period_id', $periodId)
            ->where('bureaus.department_id', $deptId)
            ->whereNull('coas.deleted_at')
            ->when(!$includeAllStatuses, fn ($q) => $q->where('rkap_submissions.status', 'approved'));

        if ($isCapex) {
            $query->whereIn('rkap_budget_items.account_code', AnalyticsScope::capexCoaCodes());
        } else {
            $query->join('coa_groups', 'coas.coa_group_id', '=', 'coa_groups.id')
                ->join('report_groups', 'coa_groups.report_group_id', '=', 'report_groups.id')
                ->where('report_groups.type', 'PL')
                ->where('report_groups.id', (int) $reportGroupId);
        }

        return $query->selectRaw("
                coas.code as coa_code,
                coas.title as coa_title,
                rkap_work_plans.program_code,
                rkap_work_plans.program_name,
                directorates.code as directorate_code,
                departments.code as department_code,
                bureaus.code as bureau_code,
                SUM(CASE WHEN {$forexCond} AND rkap_budget_items.is_gain = false THEN -rkap_budget_items.total_price ELSE rkap_budget_items.total_price END) as budget,
                SUM(CASE WHEN {$forexCond} AND rkap_budget_items.is_gain = false THEN -COALESCE(rl.realization_total, 0) ELSE COALESCE(rl.realization_total, 0) END) as realization,
                SUM(CASE WHEN {$forexCond} AND rkap_budget_items.is_gain = false THEN -rkap_budget_items.projection ELSE rkap_budget_items.projection END) as projection
            ")
            ->groupBy('coas.code', 'coas.title', 'rkap_work_plans.program_code', 'rkap_work_plans.program_name', 'directorates.code', 'departments.code', 'bureaus.code')
            ->orderBy('coas.code')
            ->orderBy('rkap_work_plans.program_code')
            ->get();
    }
}

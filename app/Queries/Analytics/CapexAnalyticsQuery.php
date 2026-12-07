<?php

namespace App\Queries\Analytics;

use App\Models\RkapPeriod;
use App\Models\User;
use App\Services\AnalyticsCacheService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class CapexAnalyticsQuery
{
    /**
     * @return array<string, mixed>
     */
    public function execute(User $user, ?int $selectedPeriodId): array
    {
        $currentYear = (int) date('Y');
        $bureauIds = AnalyticsScope::bureauIds($user);

        $finalizedPeriods = RkapPeriod::orderBy('year', 'desc')
            ->orderBy('created_at', 'desc')
            ->get();

        $activePeriod = $selectedPeriodId ? RkapPeriod::find($selectedPeriodId) : null;
        if (!$activePeriod) {
            $activePeriod = RkapPeriod::where('year', $currentYear)->first()
                ?? RkapPeriod::latest()->first();
        }

        $stats = [
            'total_budget' => 0.0,
            'total_realization' => 0.0,
            'total_projection' => 0.0,
            'absorption_rate' => 0.0,
            'outlook_rate' => 0.0,
            'variance' => 0.0,
        ];
        $coaGroupSummary = [];
        $detailedCoas = [];

        if ($activePeriod) {
            $periodId = $activePeriod->id;
            $includeAllStatuses = $activePeriod->status !== 'finalized';
            $cacheKey = AnalyticsCacheService::detailKey('capex-dashboard', $periodId, 0, $bureauIds);

            $cachedData = Cache::remember($cacheKey, AnalyticsCacheService::TTL, function () use ($periodId, $bureauIds, $includeAllStatuses) {
                $capexCoaCodes = AnalyticsScope::capexCoaCodes();

                $total_budget = (float) DB::table('rkap_budget_items')
                    ->join('rkap_work_plans', 'rkap_budget_items.rkap_work_plan_id', '=', 'rkap_work_plans.id')
                    ->join('rkap_submissions', 'rkap_work_plans.rkap_submission_id', '=', 'rkap_submissions.id')
                    ->join('coas', 'rkap_budget_items.account_code', '=', 'coas.code')
                    ->where('rkap_submissions.rkap_period_id', $periodId)
                    ->when(!$includeAllStatuses, fn ($q) => $q->where('rkap_submissions.status', 'approved'))
                    ->when($bureauIds !== null, fn ($q) => $q->whereIn('rkap_submissions.bureau_id', $bureauIds))
                    ->whereNull('coas.deleted_at')
                    ->whereIn('coas.code', $capexCoaCodes)
                    ->sum('rkap_budget_items.total_price');

                $total_realization = (float) DB::table('rkap_budget_item_realizations')
                    ->join('rkap_budget_items', 'rkap_budget_item_realizations.rkap_budget_item_id', '=', 'rkap_budget_items.id')
                    ->join('rkap_work_plans', 'rkap_budget_items.rkap_work_plan_id', '=', 'rkap_work_plans.id')
                    ->join('rkap_submissions', 'rkap_work_plans.rkap_submission_id', '=', 'rkap_submissions.id')
                    ->join('coas', 'rkap_budget_items.account_code', '=', 'coas.code')
                    ->where('rkap_budget_item_realizations.rkap_period_id', $periodId)
                    ->when(!$includeAllStatuses, fn ($q) => $q->where('rkap_submissions.status', 'approved'))
                    ->when($bureauIds !== null, fn ($q) => $q->whereIn('rkap_submissions.bureau_id', $bureauIds))
                    ->whereNull('coas.deleted_at')
                    ->whereIn('coas.code', $capexCoaCodes)
                    ->sum('rkap_budget_item_realizations.amount');

                $total_projection = (float) DB::table('rkap_budget_items')
                    ->join('rkap_work_plans', 'rkap_budget_items.rkap_work_plan_id', '=', 'rkap_work_plans.id')
                    ->join('rkap_submissions', 'rkap_work_plans.rkap_submission_id', '=', 'rkap_submissions.id')
                    ->join('coas', 'rkap_budget_items.account_code', '=', 'coas.code')
                    ->where('rkap_submissions.rkap_period_id', $periodId)
                    ->when(!$includeAllStatuses, fn ($q) => $q->where('rkap_submissions.status', 'approved'))
                    ->when($bureauIds !== null, fn ($q) => $q->whereIn('rkap_submissions.bureau_id', $bureauIds))
                    ->whereNull('coas.deleted_at')
                    ->whereIn('coas.code', $capexCoaCodes)
                    ->sum('rkap_budget_items.projection');

                $absorption_rate = $total_budget > 0 ? round(($total_realization / $total_budget) * 100, 1) : 0.0;
                $outlook_rate = $total_budget > 0 ? round(($total_projection / $total_budget) * 100, 1) : 0.0;
                $variance = $total_budget - $total_projection;

                $coaGroupDataRaw = DB::table('rkap_budget_items')
                    ->join('rkap_work_plans', 'rkap_budget_items.rkap_work_plan_id', '=', 'rkap_work_plans.id')
                    ->join('rkap_submissions', 'rkap_work_plans.rkap_submission_id', '=', 'rkap_submissions.id')
                    ->join('coas', 'rkap_budget_items.account_code', '=', 'coas.code')
                    ->join('coa_groups', 'coas.coa_group_id', '=', 'coa_groups.id')
                    ->where('rkap_submissions.rkap_period_id', $periodId)
                    ->when(!$includeAllStatuses, fn ($q) => $q->where('rkap_submissions.status', 'approved'))
                    ->when($bureauIds !== null, fn ($q) => $q->whereIn('rkap_submissions.bureau_id', $bureauIds))
                    ->whereNull('coas.deleted_at')
                    ->whereIn('coas.code', $capexCoaCodes)
                    ->selectRaw('coa_groups.id as id, coa_groups.code as code, coa_groups.name as name, SUM(rkap_budget_items.total_price) as budget, SUM(rkap_budget_items.projection) as projection')
                    ->groupBy('coa_groups.id', 'coa_groups.code', 'coa_groups.name')
                    ->get()
                    ->keyBy('id')
                    ->toArray();

                $coaGroupRealizationsRaw = DB::table('rkap_budget_item_realizations')
                    ->join('rkap_budget_items', 'rkap_budget_item_realizations.rkap_budget_item_id', '=', 'rkap_budget_items.id')
                    ->join('rkap_work_plans', 'rkap_budget_items.rkap_work_plan_id', '=', 'rkap_work_plans.id')
                    ->join('rkap_submissions', 'rkap_work_plans.rkap_submission_id', '=', 'rkap_submissions.id')
                    ->join('coas', 'rkap_budget_items.account_code', '=', 'coas.code')
                    ->join('coa_groups', 'coas.coa_group_id', '=', 'coa_groups.id')
                    ->where('rkap_budget_item_realizations.rkap_period_id', $periodId)
                    ->when(!$includeAllStatuses, fn ($q) => $q->where('rkap_submissions.status', 'approved'))
                    ->when($bureauIds !== null, fn ($q) => $q->whereIn('rkap_submissions.bureau_id', $bureauIds))
                    ->whereNull('coas.deleted_at')
                    ->whereIn('coas.code', $capexCoaCodes)
                    ->selectRaw('coa_groups.id as id, SUM(rkap_budget_item_realizations.amount) as total')
                    ->groupBy('coa_groups.id')
                    ->pluck('total', 'id')
                    ->toArray();

                $allCoaGroups = DB::table('coas')
                    ->join('coa_groups', 'coas.coa_group_id', '=', 'coa_groups.id')
                    ->whereIn('coas.code', $capexCoaCodes)
                    ->select('coa_groups.id', 'coa_groups.code', 'coa_groups.name')
                    ->distinct()
                    ->get();

                $coaGroupSummary = [];
                foreach ($allCoaGroups as $cg) {
                    $cgBudget = (float) ($coaGroupDataRaw[$cg->id]->budget ?? 0.0);
                    $cgProjection = (float) ($coaGroupDataRaw[$cg->id]->projection ?? 0.0);
                    $cgRealization = (float) ($coaGroupRealizationsRaw[$cg->id] ?? 0.0);

                    $coaGroupSummary[] = [
                        'id' => (int) $cg->id,
                        'code' => (string) $cg->code,
                        'name' => (string) $cg->name,
                        'budget' => $cgBudget,
                        'realization' => $cgRealization,
                        'projection' => $cgProjection,
                        'variance' => $cgBudget - $cgProjection,
                        'absorption_rate' => $cgBudget > 0 ? round(($cgRealization / $cgBudget) * 100, 1) : 0.0,
                    ];
                }

                $coaList = DB::table('coas')
                    ->join('coa_groups', 'coas.coa_group_id', '=', 'coa_groups.id')
                    ->whereIn('coas.code', $capexCoaCodes)
                    ->whereNull('coas.deleted_at')
                    ->select('coas.code', 'coas.title', 'coa_groups.name as group_name', 'coa_groups.id as group_id')
                    ->get()
                    ->keyBy('code');

                $coaDataRaw = DB::table('rkap_budget_items')
                    ->join('rkap_work_plans', 'rkap_budget_items.rkap_work_plan_id', '=', 'rkap_work_plans.id')
                    ->join('rkap_submissions', 'rkap_work_plans.rkap_submission_id', '=', 'rkap_submissions.id')
                    ->where('rkap_submissions.rkap_period_id', $periodId)
                    ->when(!$includeAllStatuses, fn ($q) => $q->where('rkap_submissions.status', 'approved'))
                    ->when($bureauIds !== null, fn ($q) => $q->whereIn('rkap_submissions.bureau_id', $bureauIds))
                    ->whereIn('rkap_budget_items.account_code', $capexCoaCodes)
                    ->selectRaw('rkap_budget_items.account_code as code, SUM(rkap_budget_items.total_price) as budget, SUM(rkap_budget_items.projection) as projection')
                    ->groupBy('rkap_budget_items.account_code')
                    ->get()
                    ->keyBy('code')
                    ->toArray();

                $coaRealizationsRaw = DB::table('rkap_budget_item_realizations')
                    ->join('rkap_budget_items', 'rkap_budget_item_realizations.rkap_budget_item_id', '=', 'rkap_budget_items.id')
                    ->join('rkap_work_plans', 'rkap_budget_items.rkap_work_plan_id', '=', 'rkap_work_plans.id')
                    ->join('rkap_submissions', 'rkap_work_plans.rkap_submission_id', '=', 'rkap_submissions.id')
                    ->where('rkap_budget_item_realizations.rkap_period_id', $periodId)
                    ->when(!$includeAllStatuses, fn ($q) => $q->where('rkap_submissions.status', 'approved'))
                    ->when($bureauIds !== null, fn ($q) => $q->whereIn('rkap_submissions.bureau_id', $bureauIds))
                    ->whereIn('rkap_budget_items.account_code', $capexCoaCodes)
                    ->selectRaw('rkap_budget_items.account_code as code, SUM(rkap_budget_item_realizations.amount) as total')
                    ->groupBy('rkap_budget_items.account_code')
                    ->pluck('total', 'code')
                    ->toArray();

                $detailedCoas = [];
                foreach ($coaList as $code => $coa) {
                    $coaBudget = (float) ($coaDataRaw[$code]->budget ?? 0.0);
                    $coaProjection = (float) ($coaDataRaw[$code]->projection ?? 0.0);
                    $coaRealization = (float) ($coaRealizationsRaw[$code] ?? 0.0);

                    $detailedCoas[] = [
                        'code' => (string) $code,
                        'title' => (string) $coa->title,
                        'group_name' => (string) $coa->group_name,
                        'group_id' => (int) $coa->group_id,
                        'budget' => $coaBudget,
                        'realization' => $coaRealization,
                        'projection' => $coaProjection,
                        'variance' => $coaBudget - $coaProjection,
                        'absorption_rate' => $coaBudget > 0 ? round(($coaRealization / $coaBudget) * 100, 1) : 0.0,
                    ];
                }

                usort($detailedCoas, fn ($a, $b) => strcmp($a['code'], $b['code']));

                return [
                    'stats' => compact('total_budget', 'total_realization', 'total_projection', 'absorption_rate', 'outlook_rate', 'variance'),
                    'coaGroupSummary' => $coaGroupSummary,
                    'detailedCoas' => $detailedCoas,
                ];
            });

            $stats = $cachedData['stats'];
            $coaGroupSummary = $cachedData['coaGroupSummary'];
            $detailedCoas = $cachedData['detailedCoas'];
        }

        return [
            'activePeriod' => AnalyticsScope::serializePeriod($activePeriod),
            'finalizedPeriods' => AnalyticsScope::serializePeriods($finalizedPeriods),
            'stats' => $stats,
            'coaGroupSummary' => $coaGroupSummary,
            'detailedCoas' => $detailedCoas,
        ];
    }
}

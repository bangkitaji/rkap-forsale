<?php

namespace App\Queries\Analytics;

use App\Models\User;
use App\Services\AnalyticsCacheService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class ReconciliationAnalyticsQuery
{
    public function __construct(private readonly ProfitLossAnalyticsQuery $plQuery) {}

    /**
     * @return array<string, mixed>
     */
    public function execute(User $user, ?int $selectedPeriodId): array
    {
        $plData = $this->plQuery->execute($user, $selectedPeriodId, false);
        $activePeriod = $plData['activePeriod'];
        $finalizedPeriods = $plData['finalizedPeriods'];
        $plSummary = $plData['plSummary'];

        $bureauIds = AnalyticsScope::bureauIds($user);
        $reconciliationItems = [];

        if ($activePeriod) {
            $periodId = (int) $activePeriod['id'];
            $cacheKey = AnalyticsCacheService::sectionKey('reconciliation', $periodId, $bureauIds);

            $reconciliationItems = Cache::remember($cacheKey, AnalyticsCacheService::TTL, function () use ($periodId, $bureauIds) {
                $items = [];

                $diffGroupsRaw = DB::table('rkap_budget_items')
                    ->join('rkap_work_plans', 'rkap_budget_items.rkap_work_plan_id', '=', 'rkap_work_plans.id')
                    ->join('rkap_submissions', 'rkap_work_plans.rkap_submission_id', '=', 'rkap_submissions.id')
                    ->join('coas', 'rkap_budget_items.account_code', '=', 'coas.code')
                    ->leftJoin('difference_group_coa', function ($join) {
                        $join->on('coas.id', '=', 'difference_group_coa.coa_id')
                            ->whereNull('rkap_budget_items.difference_group_id');
                    })
                    ->join('difference_groups', function ($join) {
                        $join->on('difference_groups.id', '=', DB::raw('COALESCE(rkap_budget_items.difference_group_id, difference_group_coa.difference_group_id)'));
                    })
                    ->where('rkap_submissions.rkap_period_id', $periodId)
                    ->where('rkap_submissions.status', 'approved')
                    ->when($bureauIds !== null, fn ($q) => $q->whereIn('rkap_submissions.bureau_id', $bureauIds))
                    ->whereNull('coas.deleted_at')
                    ->selectRaw('difference_groups.id, difference_groups.code, difference_groups.name, SUM(rkap_budget_items.total_price) as budget, SUM(rkap_budget_items.projection) as projection')
                    ->groupBy('difference_groups.id', 'difference_groups.code', 'difference_groups.name')
                    ->get();

                $diffRealizationsRaw = DB::table('rkap_budget_item_realizations')
                    ->join('rkap_budget_items', 'rkap_budget_item_realizations.rkap_budget_item_id', '=', 'rkap_budget_items.id')
                    ->join('rkap_work_plans', 'rkap_budget_items.rkap_work_plan_id', '=', 'rkap_work_plans.id')
                    ->join('rkap_submissions', 'rkap_work_plans.rkap_submission_id', '=', 'rkap_submissions.id')
                    ->join('coas', 'rkap_budget_items.account_code', '=', 'coas.code')
                    ->leftJoin('difference_group_coa', function ($join) {
                        $join->on('coas.id', '=', 'difference_group_coa.coa_id')
                            ->whereNull('rkap_budget_items.difference_group_id');
                    })
                    ->where('rkap_budget_item_realizations.rkap_period_id', $periodId)
                    ->where('rkap_submissions.status', 'approved')
                    ->when($bureauIds !== null, fn ($q) => $q->whereIn('rkap_submissions.bureau_id', $bureauIds))
                    ->whereNull('coas.deleted_at')
                    ->selectRaw('COALESCE(rkap_budget_items.difference_group_id, difference_group_coa.difference_group_id) as difference_group_id, SUM(rkap_budget_item_realizations.amount) as total')
                    ->groupBy(DB::raw('COALESCE(rkap_budget_items.difference_group_id, difference_group_coa.difference_group_id)'))
                    ->pluck('total', 'difference_group_id')
                    ->toArray();

                foreach ($diffGroupsRaw as $dg) {
                    $items[] = [
                        'id' => (int) $dg->id,
                        'code' => (string) $dg->code,
                        'name' => (string) $dg->name,
                        'budget' => (float) $dg->budget,
                        'realization' => (float) ($diffRealizationsRaw[$dg->id] ?? 0.0),
                        'projection' => (float) $dg->projection,
                    ];
                }

                return $items;
            });
        }

        return [
            'activePeriod' => $activePeriod,
            'finalizedPeriods' => $finalizedPeriods,
            'plSummary' => $plSummary,
            'reconciliationItems' => $reconciliationItems,
        ];
    }
}

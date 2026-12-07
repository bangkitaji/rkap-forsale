<?php

namespace App\Queries\Analytics;

use App\Models\Coa;
use App\Models\ReportGroup;
use App\Models\RkapPeriod;
use App\Models\User;
use App\Services\AnalyticsCacheService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class ProfitLossAnalyticsQuery
{
    /**
     * Fetch cached Analytics Dashboard & P&L Report payload for the requested period and user scope.
     *
     * @return array<string, mixed>
     */
    public function execute(User $user, ?int $selectedPeriodId, bool $isReport): array
    {
        $cacheKey = AnalyticsCacheService::key((int) ($selectedPeriodId ?: 0), $user->id, $isReport);

        return Cache::remember($cacheKey, AnalyticsCacheService::TTL, function () use ($user, $selectedPeriodId, $isReport) {
            return $this->compute($user, $selectedPeriodId, $isReport);
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function compute(User $user, ?int $selectedPeriodId, bool $isReport): array
    {
        $plReportGroups = ReportGroup::where('type', 'PL')
            ->orderBy('code')
            ->with(['coaGroups' => fn ($q) => $q->orderBy('code')])
            ->get();
        $plReportGroupIds = $plReportGroups->pluck('id')->toArray();

        $currentYear = (int) date('Y');
        $bureauIds = AnalyticsScope::bureauIds($user);

        $finalizedPeriods = $isReport
            ? RkapPeriod::orderBy('year', 'desc')->orderBy('created_at', 'desc')->get()
            : RkapPeriod::whereIn('status', ['finalized', 'open'])->orderBy('year', 'desc')->orderBy('created_at', 'desc')->get();

        $activePeriod = null;
        if ($selectedPeriodId) {
            $activePeriod = $isReport
                ? RkapPeriod::find($selectedPeriodId)
                : RkapPeriod::whereIn('status', ['finalized', 'open'])->find($selectedPeriodId);
        }

        if (!$activePeriod) {
            if ($isReport) {
                $activePeriod = RkapPeriod::where('year', $currentYear)->first()
                    ?? RkapPeriod::latest()->first();
            } else {
                $activePeriod = RkapPeriod::where('year', $currentYear)->whereIn('status', ['finalized', 'open'])->first()
                    ?? RkapPeriod::whereIn('status', ['finalized', 'open'])->latest()->first()
                    ?? RkapPeriod::latest()->first();
            }
        }

        $includeAllStatuses = $isReport || ($activePeriod && $activePeriod->status !== 'finalized');

        $stats = [
            'total_budget' => 0.0,
            'total_realization' => 0.0,
            'total_projection' => 0.0,
            'absorption_rate' => 0.0,
            'outlook_rate' => 0.0,
        ];

        $income_stats = $stats;
        $expense_stats = $stats;

        $defaultSummaryItem = [
            'label' => '',
            'budget' => 0.0,
            'realization' => 0.0,
            'projection' => 0.0,
        ];

        $plSummary = [
            'revenue' => array_merge($defaultSummaryItem, ['label' => __('Total Pendapatan')]),
            'direct_cost' => array_merge($defaultSummaryItem, ['label' => __('Total Beban Langsung')]),
            'gross_profit' => array_merge($defaultSummaryItem, ['label' => __('Laba Kotor (Gross Profit)')]),
            'indirect_cost' => array_merge($defaultSummaryItem, ['label' => __('Total Beban Tidak Langsung')]),
            'operating_profit' => array_merge($defaultSummaryItem, ['label' => __('Laba (Rugi) Usaha')]),
            'other_income' => array_merge($defaultSummaryItem, ['label' => __('Pendapatan Lain-lain (Other Income)')]),
            'other_expense' => array_merge($defaultSummaryItem, ['label' => __('Beban Lain-lain (Other Expense)')]),
            'net_profit' => array_merge($defaultSummaryItem, ['label' => __('Laba Bersih (Net Profit)')]),
            'ebitda' => array_merge($defaultSummaryItem, ['label' => __('EBITDA')]),
        ];

        $plGroups = [];
        $plGroupsMonthly = [];
        $plSummaryMonthly = [];
        $monthlyBudgetData = array_fill(1, 12, 0.0);
        $monthlyRealizationData = array_fill(1, 12, 0.0);
        $monthlyProjectionData = array_fill(1, 12, 0.0);
        $directorateData = [];
        $departmentData = [];
        $bureauData = [];
        $coaData = [];

        if ($activePeriod) {
            $periodId = $activePeriod->id;
            $scope = AnalyticsScope::directorateScope($user);
            $userDirectorateId = $scope['userDirectorateId'];
            $deptFilterField = $scope['deptFilterField'];
            $deptFilterVal = $scope['deptFilterVal'];

            // 1. High-level stats
            $stats['total_budget'] = (float) DB::table('rkap_budget_items')
                ->join('rkap_work_plans', 'rkap_budget_items.rkap_work_plan_id', '=', 'rkap_work_plans.id')
                ->join('rkap_submissions', 'rkap_work_plans.rkap_submission_id', '=', 'rkap_submissions.id')
                ->join('coas', 'rkap_budget_items.account_code', '=', 'coas.code')
                ->join('coa_groups', 'coas.coa_group_id', '=', 'coa_groups.id')
                ->where('rkap_submissions.rkap_period_id', $periodId)
                ->when(!$includeAllStatuses, fn ($q) => $q->where('rkap_submissions.status', 'approved'))
                ->when($bureauIds !== null, fn ($q) => $q->whereIn('rkap_submissions.bureau_id', $bureauIds))
                ->whereNull('coas.deleted_at')
                ->whereIn('coa_groups.report_group_id', $plReportGroupIds)
                ->sum('rkap_budget_items.total_price');

            $stats['total_realization'] = (float) DB::table('rkap_budget_item_realizations')
                ->join('rkap_budget_items', 'rkap_budget_item_realizations.rkap_budget_item_id', '=', 'rkap_budget_items.id')
                ->join('rkap_work_plans', 'rkap_budget_items.rkap_work_plan_id', '=', 'rkap_work_plans.id')
                ->join('rkap_submissions', 'rkap_work_plans.rkap_submission_id', '=', 'rkap_submissions.id')
                ->join('coas', 'rkap_budget_items.account_code', '=', 'coas.code')
                ->join('coa_groups', 'coas.coa_group_id', '=', 'coa_groups.id')
                ->where('rkap_budget_item_realizations.rkap_period_id', $periodId)
                ->when(!$includeAllStatuses, fn ($q) => $q->where('rkap_submissions.status', 'approved'))
                ->when($bureauIds !== null, fn ($q) => $q->whereIn('rkap_submissions.bureau_id', $bureauIds))
                ->whereNull('coas.deleted_at')
                ->whereIn('coa_groups.report_group_id', $plReportGroupIds)
                ->sum('rkap_budget_item_realizations.amount');

            $stats['total_projection'] = (float) DB::table('rkap_budget_items')
                ->join('rkap_work_plans', 'rkap_budget_items.rkap_work_plan_id', '=', 'rkap_work_plans.id')
                ->join('rkap_submissions', 'rkap_work_plans.rkap_submission_id', '=', 'rkap_submissions.id')
                ->join('coas', 'rkap_budget_items.account_code', '=', 'coas.code')
                ->join('coa_groups', 'coas.coa_group_id', '=', 'coa_groups.id')
                ->where('rkap_submissions.rkap_period_id', $periodId)
                ->when(!$includeAllStatuses, fn ($q) => $q->where('rkap_submissions.status', 'approved'))
                ->when($bureauIds !== null, fn ($q) => $q->whereIn('rkap_submissions.bureau_id', $bureauIds))
                ->whereNull('coas.deleted_at')
                ->whereIn('coa_groups.report_group_id', $plReportGroupIds)
                ->sum('rkap_budget_items.projection');

            $stats['absorption_rate'] = $stats['total_budget'] > 0
                ? round(($stats['total_realization'] / $stats['total_budget']) * 100, 1)
                : 0.0;
            $stats['outlook_rate'] = $stats['total_budget'] > 0
                ? round(($stats['total_projection'] / $stats['total_budget']) * 100, 1)
                : 0.0;

            // 2. Income vs Expense stats
            $activePeriodItems = DB::table('rkap_budget_items')
                ->join('rkap_work_plans', 'rkap_budget_items.rkap_work_plan_id', '=', 'rkap_work_plans.id')
                ->join('rkap_submissions', 'rkap_work_plans.rkap_submission_id', '=', 'rkap_submissions.id')
                ->join('coas', 'rkap_budget_items.account_code', '=', 'coas.code')
                ->join('coa_groups', 'coas.coa_group_id', '=', 'coa_groups.id')
                ->join('report_groups', 'coa_groups.report_group_id', '=', 'report_groups.id')
                ->where('rkap_submissions.rkap_period_id', $periodId)
                ->when(!$includeAllStatuses, fn ($q) => $q->where('rkap_submissions.status', 'approved'))
                ->when($bureauIds !== null, fn ($q) => $q->whereIn('rkap_submissions.bureau_id', $bureauIds))
                ->whereNull('coas.deleted_at')
                ->whereIn('coa_groups.report_group_id', $plReportGroupIds)
                ->select(
                    'rkap_budget_items.id',
                    'rkap_budget_items.total_price',
                    'rkap_budget_items.projection',
                    'rkap_budget_items.is_gain',
                    'coas.code as coa_code',
                    'coa_groups.code as coa_group_code',
                    'report_groups.code as report_group_code'
                )
                ->get();

            $activePeriodRealizationSums = DB::table('rkap_budget_item_realizations')
                ->where('rkap_period_id', $periodId)
                ->groupBy('rkap_budget_item_id')
                ->select('rkap_budget_item_id', DB::raw('SUM(amount) as total_amount'))
                ->pluck('total_amount', 'rkap_budget_item_id')
                ->toArray();

            foreach ($activePeriodItems as $item) {
                $amountBudget = (float) $item->total_price;
                $amountReal = (float) ($activePeriodRealizationSums[$item->id] ?? 0.0);
                $amountProj = (float) $item->projection;

                if (Coa::isForexAccount($item->coa_code) && isset($item->is_gain) && (bool) $item->is_gain) {
                    $amountBudget = -$amountBudget;
                    $amountReal = -$amountReal;
                    $amountProj = -$amountProj;
                }

                $isExpense = $this->isExpenseBucket($item->report_group_code, $item->coa_group_code, $item->coa_code);

                if ($isExpense) {
                    $expense_stats['total_budget'] += $amountBudget;
                    $expense_stats['total_realization'] += $amountReal;
                    $expense_stats['total_projection'] += $amountProj;
                } else {
                    $income_stats['total_budget'] += $amountBudget;
                    $income_stats['total_realization'] += $amountReal;
                    $income_stats['total_projection'] += $amountProj;
                }
            }

            $income_stats['absorption_rate'] = $income_stats['total_budget'] > 0
                ? round(($income_stats['total_realization'] / $income_stats['total_budget']) * 100, 1)
                : 0.0;
            $income_stats['outlook_rate'] = $income_stats['total_budget'] > 0
                ? round(($income_stats['total_projection'] / $income_stats['total_budget']) * 100, 1)
                : 0.0;

            $expense_stats['absorption_rate'] = $expense_stats['total_budget'] > 0
                ? round(($expense_stats['total_realization'] / $expense_stats['total_budget']) * 100, 1)
                : 0.0;
            $expense_stats['outlook_rate'] = $expense_stats['total_budget'] > 0
                ? round(($expense_stats['total_projection'] / $expense_stats['total_budget']) * 100, 1)
                : 0.0;

            // 3. Monthly allocations, realizations, projections
            $budgets = DB::table('rkap_budget_item_monthlies')
                ->join('rkap_budget_items', 'rkap_budget_item_monthlies.rkap_budget_item_id', '=', 'rkap_budget_items.id')
                ->join('rkap_work_plans', 'rkap_budget_items.rkap_work_plan_id', '=', 'rkap_work_plans.id')
                ->join('rkap_submissions', 'rkap_work_plans.rkap_submission_id', '=', 'rkap_submissions.id')
                ->join('coas', 'rkap_budget_items.account_code', '=', 'coas.code')
                ->join('coa_groups', 'coas.coa_group_id', '=', 'coa_groups.id')
                ->where('rkap_submissions.rkap_period_id', $periodId)
                ->when(!$includeAllStatuses, fn ($q) => $q->where('rkap_submissions.status', 'approved'))
                ->when($bureauIds !== null, fn ($q) => $q->whereIn('rkap_submissions.bureau_id', $bureauIds))
                ->whereNull('coas.deleted_at')
                ->whereIn('coa_groups.report_group_id', $plReportGroupIds)
                ->selectRaw('month, SUM(rkap_budget_item_monthlies.amount) as total')
                ->groupBy('month')
                ->pluck('total', 'month')
                ->toArray();

            foreach ($budgets as $m => $val) {
                $monthlyBudgetData[(int) $m] = (float) $val;
            }

            $realizations = DB::table('rkap_budget_item_realizations')
                ->join('rkap_budget_items', 'rkap_budget_item_realizations.rkap_budget_item_id', '=', 'rkap_budget_items.id')
                ->join('rkap_work_plans', 'rkap_budget_items.rkap_work_plan_id', '=', 'rkap_work_plans.id')
                ->join('rkap_submissions', 'rkap_work_plans.rkap_submission_id', '=', 'rkap_submissions.id')
                ->join('coas', 'rkap_budget_items.account_code', '=', 'coas.code')
                ->join('coa_groups', 'coas.coa_group_id', '=', 'coa_groups.id')
                ->where('rkap_budget_item_realizations.rkap_period_id', $periodId)
                ->when(!$includeAllStatuses, fn ($q) => $q->where('rkap_submissions.status', 'approved'))
                ->when($bureauIds !== null, fn ($q) => $q->whereIn('rkap_submissions.bureau_id', $bureauIds))
                ->whereNull('coas.deleted_at')
                ->whereIn('coa_groups.report_group_id', $plReportGroupIds)
                ->selectRaw('month, SUM(rkap_budget_item_realizations.amount) as total')
                ->groupBy('month')
                ->pluck('total', 'month')
                ->toArray();

            foreach ($realizations as $m => $val) {
                $monthlyRealizationData[(int) $m] = (float) $val;
            }

            $monthlyProjSums = DB::table('rkap_budget_item_projections')
                ->join('rkap_budget_items', 'rkap_budget_item_projections.rkap_budget_item_id', '=', 'rkap_budget_items.id')
                ->join('rkap_work_plans', 'rkap_budget_items.rkap_work_plan_id', '=', 'rkap_work_plans.id')
                ->join('rkap_submissions', 'rkap_work_plans.rkap_submission_id', '=', 'rkap_submissions.id')
                ->join('coas', 'rkap_budget_items.account_code', '=', 'coas.code')
                ->join('coa_groups', 'coas.coa_group_id', '=', 'coa_groups.id')
                ->where('rkap_submissions.rkap_period_id', $periodId)
                ->when(!$includeAllStatuses, fn ($q) => $q->where('rkap_submissions.status', 'approved'))
                ->when($bureauIds !== null, fn ($q) => $q->whereIn('rkap_submissions.bureau_id', $bureauIds))
                ->whereNull('coas.deleted_at')
                ->whereIn('coa_groups.report_group_id', $plReportGroupIds)
                ->selectRaw('month, SUM(rkap_budget_item_projections.amount) as total')
                ->groupBy('month')
                ->pluck('total', 'month')
                ->toArray();

            foreach ($monthlyProjSums as $m => $val) {
                $monthlyProjectionData[(int) $m] += (float) $val;
            }

            $yearlyItems = DB::table('rkap_budget_items')
                ->join('rkap_work_plans', 'rkap_budget_items.rkap_work_plan_id', '=', 'rkap_work_plans.id')
                ->join('rkap_submissions', 'rkap_work_plans.rkap_submission_id', '=', 'rkap_submissions.id')
                ->join('coas', 'rkap_budget_items.account_code', '=', 'coas.code')
                ->join('coa_groups', 'coas.coa_group_id', '=', 'coa_groups.id')
                ->where('rkap_submissions.rkap_period_id', $periodId)
                ->when(!$includeAllStatuses, fn ($q) => $q->where('rkap_submissions.status', 'approved'))
                ->when($bureauIds !== null, fn ($q) => $q->whereIn('rkap_submissions.bureau_id', $bureauIds))
                ->whereNull('coas.deleted_at')
                ->whereIn('coa_groups.report_group_id', $plReportGroupIds)
                ->where('rkap_budget_items.projection', '>', 0)
                ->whereNotExists(function ($query) {
                    $query->select(DB::raw(1))
                        ->from('rkap_budget_item_projections')
                        ->whereRaw('rkap_budget_item_projections.rkap_budget_item_id = rkap_budget_items.id');
                })
                ->select('rkap_budget_items.id', 'rkap_budget_items.projection')
                ->get();

            $yearlyItemIds = $yearlyItems->pluck('id')->toArray();
            $monthlyPlans = !empty($yearlyItemIds)
                ? DB::table('rkap_budget_item_monthlies')
                    ->whereIn('rkap_budget_item_id', $yearlyItemIds)
                    ->select('rkap_budget_item_id', 'month', 'amount')
                    ->get()
                    ->groupBy('rkap_budget_item_id')
                : collect();

            foreach ($yearlyItems as $item) {
                $projectionAmount = (float) $item->projection;
                $itemPlans = $monthlyPlans->get($item->id, collect());
                $totalPlanAmount = $itemPlans->sum('amount');

                if ($totalPlanAmount > 0) {
                    foreach ($itemPlans as $plan) {
                        $m = (int) $plan->month;
                        $monthlyProjectionData[$m] += $projectionAmount * ((float) $plan->amount / $totalPlanAmount);
                    }
                } else {
                    for ($m = 1; $m <= 12; $m++) {
                        $monthlyProjectionData[$m] += $projectionAmount / 12;
                    }
                }
            }

            // 4. Org breakdown (Directorate, Department, Bureau)
            $directorateData = $this->buildOrgComparison(
                $periodId,
                $includeAllStatuses,
                $plReportGroupIds,
                'directorates.name',
                null,
                $userDirectorateId ? ['departments.directorate_id', $userDirectorateId] : null
            );

            $departmentData = $this->buildOrgComparison(
                $periodId,
                $includeAllStatuses,
                $plReportGroupIds,
                'departments.name',
                null,
                $deptFilterField ? [$deptFilterField, $deptFilterVal] : null
            );
            usort($departmentData, fn ($a, $b) => $b['budget'] <=> $a['budget']);

            if ($user->isKepalaDepartemen()) {
                $bureauData = $this->buildOrgComparison(
                    $periodId,
                    $includeAllStatuses,
                    $plReportGroupIds,
                    'bureaus.name',
                    $bureauIds,
                    null
                );
                usort($bureauData, fn ($a, $b) => $b['budget'] <=> $a['budget']);
            }

            // 5. COA Prefix summary
            $items = DB::table('rkap_budget_items')
                ->join('rkap_work_plans', 'rkap_budget_items.rkap_work_plan_id', '=', 'rkap_work_plans.id')
                ->join('rkap_submissions', 'rkap_work_plans.rkap_submission_id', '=', 'rkap_submissions.id')
                ->join('coas', 'rkap_budget_items.account_code', '=', 'coas.code')
                ->join('coa_groups', 'coas.coa_group_id', '=', 'coa_groups.id')
                ->where('rkap_submissions.rkap_period_id', $periodId)
                ->when(!$includeAllStatuses, fn ($q) => $q->where('rkap_submissions.status', 'approved'))
                ->when($bureauIds !== null, fn ($q) => $q->whereIn('rkap_submissions.bureau_id', $bureauIds))
                ->whereNull('coas.deleted_at')
                ->whereIn('coa_groups.report_group_id', $plReportGroupIds)
                ->selectRaw('rkap_budget_items.account_code, SUM(rkap_budget_items.total_price) as total')
                ->groupBy('rkap_budget_items.account_code')
                ->get();

            $coaGroupsMap = [];
            foreach ($items as $item) {
                $prefix = substr((string) $item->account_code, 0, 3) ?: 'Others';
                $coaGroupsMap[$prefix] = ($coaGroupsMap[$prefix] ?? 0.0) + (float) $item->total;
            }

            $coaLabelMap = [
                '521' => 'Belanja Pegawai',
                '522' => 'Belanja Barang',
                '523' => 'Belanja Jasa',
                '524' => 'Belanja Pemeliharaan',
                '525' => 'Belanja Perjalanan Dinas',
                '531' => 'Investasi Gedung',
                '532' => 'Investasi Peralatan/Mesin',
            ];

            arsort($coaGroupsMap);
            $count = 0;
            $otherTotal = 0.0;
            foreach ($coaGroupsMap as $prefix => $total) {
                if ($count < 5) {
                    $coa = Coa::where('code', 'like', $prefix . '%')->orderBy('code')->first();
                    $coaData[] = [
                        'label' => $coa ? $coa->title : ($coaLabelMap[$prefix] ?? $prefix),
                        'total' => $total,
                    ];
                    $count++;
                } else {
                    $otherTotal += $total;
                }
            }
            if ($otherTotal > 0) {
                $coaData[] = ['label' => 'Belanja Lainnya', 'total' => $otherTotal];
            }

            // 6. P&L Report Groups + Monthly P&L Breakdown
            [$plGroups, $plSummary, $plGroupsMonthly, $plSummaryMonthly] = $this->buildProfitLossStatements(
                $periodId,
                $includeAllStatuses,
                $bureauIds,
                $plReportGroups,
                $plReportGroupIds
            );
        }

        // Cumulative Burn-Up arrays
        $cumulativeBudget = [];
        $cumulativeRealization = [];
        $cumulativeProjection = [];
        $sumBudget = 0.0;
        $sumReal = 0.0;
        $sumProj = 0.0;
        $currentMonth = (int) date('n');
        $isPastPeriod = $activePeriod && ($activePeriod->year < $currentYear);

        for ($i = 1; $i <= 12; $i++) {
            $sumBudget += $monthlyBudgetData[$i];
            $cumulativeBudget[] = $sumBudget;

            if ($isPastPeriod || $i <= $currentMonth) {
                $sumReal += $monthlyRealizationData[$i];
                $cumulativeRealization[] = $sumReal;
            } else {
                $cumulativeRealization[] = null;
            }

            $sumProj += $monthlyProjectionData[$i];
            $cumulativeProjection[] = $sumProj;
        }

        // Annual comparison (last year, current year, next year)
        $comparisonData = $this->buildAnnualComparison($currentYear, $bureauIds, $plReportGroupIds);

        return [
            'activePeriod' => AnalyticsScope::serializePeriod($activePeriod),
            'finalizedPeriods' => AnalyticsScope::serializePeriods($finalizedPeriods),
            'stats' => $stats,
            'income_stats' => $income_stats,
            'expense_stats' => $expense_stats,
            'monthlyBudgetData' => array_values($monthlyBudgetData),
            'monthlyRealizationData' => array_values($monthlyRealizationData),
            'monthlyProjectionData' => array_values($monthlyProjectionData),
            'cumulativeBudget' => $cumulativeBudget,
            'cumulativeRealization' => $cumulativeRealization,
            'cumulativeProjection' => $cumulativeProjection,
            'directorateData' => $directorateData,
            'departmentData' => $departmentData,
            'bureauData' => $bureauData,
            'coaData' => $coaData,
            'plGroups' => $plGroups,
            'plSummary' => $plSummary,
            'plGroupsMonthly' => $plGroupsMonthly,
            'plSummaryMonthly' => $plSummaryMonthly,
            'comparisonData' => $comparisonData,
        ];
    }

    private function isExpenseBucket(string $rgCode, ?string $cgCode, string $coaCode): bool
    {
        if ($rgCode === 'PL0001') {
            return false;
        }
        if (in_array($rgCode, ['PL0002', 'PL0003', 'PL0005'], true)) {
            return true;
        }
        if ($rgCode === 'PL0004') {
            if (in_array($cgCode, ['7000', '7001', '7001A', '7002', '7002A', '7004'], true)) {
                return true;
            }
            if ($cgCode === '7005') {
                return str_starts_with($coaCode, '76') || str_starts_with($coaCode, '79');
            }
        }

        return false;
    }

    /**
     * @param array<int> $plReportGroupIds
     * @param array<int>|null $bureauIds
     * @param array{0: string, 1: mixed}|null $extraFilter
     * @return list<array<string, mixed>>
     */
    private function buildOrgComparison(
        int $periodId,
        bool $includeAllStatuses,
        array $plReportGroupIds,
        string $groupByColumn,
        ?array $bureauIds,
        ?array $extraFilter
    ): array {
        $budgets = DB::table('rkap_budget_items')
            ->join('rkap_work_plans', 'rkap_budget_items.rkap_work_plan_id', '=', 'rkap_work_plans.id')
            ->join('rkap_submissions', 'rkap_work_plans.rkap_submission_id', '=', 'rkap_submissions.id')
            ->join('bureaus', 'rkap_submissions.bureau_id', '=', 'bureaus.id')
            ->join('departments', 'bureaus.department_id', '=', 'departments.id')
            ->join('directorates', 'departments.directorate_id', '=', 'directorates.id')
            ->join('coas', 'rkap_budget_items.account_code', '=', 'coas.code')
            ->join('coa_groups', 'coas.coa_group_id', '=', 'coa_groups.id')
            ->where('rkap_submissions.rkap_period_id', $periodId)
            ->when(!$includeAllStatuses, fn ($q) => $q->where('rkap_submissions.status', 'approved'))
            ->when($bureauIds !== null, fn ($q) => $q->whereIn('rkap_submissions.bureau_id', $bureauIds))
            ->when($extraFilter !== null, fn ($q) => $q->where($extraFilter[0], $extraFilter[1]))
            ->whereNull('coas.deleted_at')
            ->whereIn('coa_groups.report_group_id', $plReportGroupIds)
            ->selectRaw("{$groupByColumn} as label, SUM(rkap_budget_items.total_price) as budget")
            ->groupBy($groupByColumn)
            ->get()
            ->keyBy('label')
            ->all();

        $realizations = DB::table('rkap_budget_item_realizations')
            ->join('rkap_budget_items', 'rkap_budget_item_realizations.rkap_budget_item_id', '=', 'rkap_budget_items.id')
            ->join('rkap_work_plans', 'rkap_budget_items.rkap_work_plan_id', '=', 'rkap_work_plans.id')
            ->join('rkap_submissions', 'rkap_work_plans.rkap_submission_id', '=', 'rkap_submissions.id')
            ->join('bureaus', 'rkap_submissions.bureau_id', '=', 'bureaus.id')
            ->join('departments', 'bureaus.department_id', '=', 'departments.id')
            ->join('directorates', 'departments.directorate_id', '=', 'directorates.id')
            ->join('coas', 'rkap_budget_items.account_code', '=', 'coas.code')
            ->join('coa_groups', 'coas.coa_group_id', '=', 'coa_groups.id')
            ->where('rkap_budget_item_realizations.rkap_period_id', $periodId)
            ->when(!$includeAllStatuses, fn ($q) => $q->where('rkap_submissions.status', 'approved'))
            ->when($bureauIds !== null, fn ($q) => $q->whereIn('rkap_submissions.bureau_id', $bureauIds))
            ->when($extraFilter !== null, fn ($q) => $q->where($extraFilter[0], $extraFilter[1]))
            ->whereNull('coas.deleted_at')
            ->whereIn('coa_groups.report_group_id', $plReportGroupIds)
            ->selectRaw("{$groupByColumn} as label, SUM(rkap_budget_item_realizations.amount) as amount")
            ->groupBy($groupByColumn)
            ->get()
            ->keyBy('label')
            ->all();

        $projections = DB::table('rkap_budget_items')
            ->join('rkap_work_plans', 'rkap_budget_items.rkap_work_plan_id', '=', 'rkap_work_plans.id')
            ->join('rkap_submissions', 'rkap_work_plans.rkap_submission_id', '=', 'rkap_submissions.id')
            ->join('bureaus', 'rkap_submissions.bureau_id', '=', 'bureaus.id')
            ->join('departments', 'bureaus.department_id', '=', 'departments.id')
            ->join('directorates', 'departments.directorate_id', '=', 'directorates.id')
            ->join('coas', 'rkap_budget_items.account_code', '=', 'coas.code')
            ->join('coa_groups', 'coas.coa_group_id', '=', 'coa_groups.id')
            ->where('rkap_submissions.rkap_period_id', $periodId)
            ->when(!$includeAllStatuses, fn ($q) => $q->where('rkap_submissions.status', 'approved'))
            ->when($bureauIds !== null, fn ($q) => $q->whereIn('rkap_submissions.bureau_id', $bureauIds))
            ->when($extraFilter !== null, fn ($q) => $q->where($extraFilter[0], $extraFilter[1]))
            ->whereNull('coas.deleted_at')
            ->whereIn('coa_groups.report_group_id', $plReportGroupIds)
            ->selectRaw("{$groupByColumn} as label, SUM(rkap_budget_items.projection) as amount")
            ->groupBy($groupByColumn)
            ->get()
            ->keyBy('label')
            ->all();

        $allLabels = array_unique(array_merge(
            array_keys($budgets),
            array_keys($realizations),
            array_keys($projections)
        ));

        $result = [];
        foreach ($allLabels as $lbl) {
            $result[] = [
                'label' => $lbl,
                'budget' => isset($budgets[$lbl]) ? (float) $budgets[$lbl]->budget : 0.0,
                'realization' => isset($realizations[$lbl]) ? (float) $realizations[$lbl]->amount : 0.0,
                'projection' => isset($projections[$lbl]) ? (float) $projections[$lbl]->amount : 0.0,
            ];
        }

        return $result;
    }

    /**
     * @param array<int>|null $bureauIds
     * @param \Illuminate\Support\Collection<int, ReportGroup> $plReportGroups
     * @param array<int> $plReportGroupIds
     * @return array{0: array<string, mixed>, 1: array<string, mixed>, 2: array<string, mixed>, 3: array<string, mixed>}
     */
    private function buildProfitLossStatements(
        int $periodId,
        bool $includeAllStatuses,
        ?array $bureauIds,
        $plReportGroups,
        array $plReportGroupIds
    ): array {
        $forexCond = Coa::forexSqlCondition('rkap_budget_items.account_code');

        $cgBudgetsRaw = DB::table('rkap_budget_items')
            ->join('rkap_work_plans', 'rkap_budget_items.rkap_work_plan_id', '=', 'rkap_work_plans.id')
            ->join('rkap_submissions', 'rkap_work_plans.rkap_submission_id', '=', 'rkap_submissions.id')
            ->join('coas', 'rkap_budget_items.account_code', '=', 'coas.code')
            ->join('coa_groups', 'coas.coa_group_id', '=', 'coa_groups.id')
            ->where('rkap_submissions.rkap_period_id', $periodId)
            ->when(!$includeAllStatuses, fn ($q) => $q->where('rkap_submissions.status', 'approved'))
            ->when($bureauIds !== null, fn ($q) => $q->whereIn('rkap_submissions.bureau_id', $bureauIds))
            ->whereNull('coas.deleted_at')
            ->whereIn('coa_groups.report_group_id', $plReportGroupIds)
            ->selectRaw("coa_groups.id as coa_group_id, coa_groups.code as coa_group_code, coas.code as coa_code, SUM(CASE WHEN {$forexCond} AND rkap_budget_items.is_gain = false THEN rkap_budget_items.total_price WHEN {$forexCond} THEN -rkap_budget_items.total_price ELSE rkap_budget_items.total_price END) as total")
            ->groupBy('coa_groups.id', 'coa_groups.code', 'coas.code')
            ->get();

        $cgRealizationsRaw = DB::table('rkap_budget_item_realizations')
            ->join('rkap_budget_items', 'rkap_budget_item_realizations.rkap_budget_item_id', '=', 'rkap_budget_items.id')
            ->join('rkap_work_plans', 'rkap_budget_items.rkap_work_plan_id', '=', 'rkap_work_plans.id')
            ->join('rkap_submissions', 'rkap_work_plans.rkap_submission_id', '=', 'rkap_submissions.id')
            ->join('coas', 'rkap_budget_items.account_code', '=', 'coas.code')
            ->join('coa_groups', 'coas.coa_group_id', '=', 'coa_groups.id')
            ->where('rkap_budget_item_realizations.rkap_period_id', $periodId)
            ->when(!$includeAllStatuses, fn ($q) => $q->where('rkap_submissions.status', 'approved'))
            ->when($bureauIds !== null, fn ($q) => $q->whereIn('rkap_submissions.bureau_id', $bureauIds))
            ->whereNull('coas.deleted_at')
            ->whereIn('coa_groups.report_group_id', $plReportGroupIds)
            ->selectRaw("coa_groups.id as coa_group_id, coa_groups.code as coa_group_code, coas.code as coa_code, SUM(CASE WHEN {$forexCond} AND rkap_budget_items.is_gain = false THEN rkap_budget_item_realizations.amount WHEN {$forexCond} THEN -rkap_budget_item_realizations.amount ELSE rkap_budget_item_realizations.amount END) as total")
            ->groupBy('coa_groups.id', 'coa_groups.code', 'coas.code')
            ->get();

        $cgProjectionsRaw = DB::table('rkap_budget_items')
            ->join('rkap_work_plans', 'rkap_budget_items.rkap_work_plan_id', '=', 'rkap_work_plans.id')
            ->join('rkap_submissions', 'rkap_work_plans.rkap_submission_id', '=', 'rkap_submissions.id')
            ->join('coas', 'rkap_budget_items.account_code', '=', 'coas.code')
            ->join('coa_groups', 'coas.coa_group_id', '=', 'coa_groups.id')
            ->where('rkap_submissions.rkap_period_id', $periodId)
            ->when(!$includeAllStatuses, fn ($q) => $q->where('rkap_submissions.status', 'approved'))
            ->when($bureauIds !== null, fn ($q) => $q->whereIn('rkap_submissions.bureau_id', $bureauIds))
            ->whereNull('coas.deleted_at')
            ->whereIn('coa_groups.report_group_id', $plReportGroupIds)
            ->selectRaw("coa_groups.id as coa_group_id, coa_groups.code as coa_group_code, coas.code as coa_code, SUM(CASE WHEN {$forexCond} AND rkap_budget_items.is_gain = false THEN rkap_budget_items.projection WHEN {$forexCond} THEN -rkap_budget_items.projection ELSE rkap_budget_items.projection END) as total")
            ->groupBy('coa_groups.id', 'coa_groups.code', 'coas.code')
            ->get();

        $aggregateCgData = function ($rawItems) {
            $aggregated = [];
            foreach ($rawItems as $item) {
                $cgId = $item->coa_group_id;
                $cgCode = $item->coa_group_code;
                $coaCode = $item->coa_code;
                $amount = (float) $item->total;

                if (!isset($aggregated[$cgId])) {
                    $aggregated[$cgId] = 0.0;
                }

                if ($cgCode === '7005') {
                    if (str_starts_with($coaCode, '71')) {
                        $aggregated[$cgId] -= $amount;
                    } elseif (str_starts_with($coaCode, '76') || str_starts_with($coaCode, '79')) {
                        $aggregated[$cgId] += $amount;
                    }
                } else {
                    $aggregated[$cgId] += $amount;
                }
            }

            return $aggregated;
        };

        $cgBudgets = $aggregateCgData($cgBudgetsRaw);
        $cgRealizations = $aggregateCgData($cgRealizationsRaw);
        $cgProjections = $aggregateCgData($cgProjectionsRaw);

        // Monthly Calculations
        $cgBudgetsMonthlyRaw = DB::table('rkap_budget_item_monthlies')
            ->join('rkap_budget_items', 'rkap_budget_item_monthlies.rkap_budget_item_id', '=', 'rkap_budget_items.id')
            ->join('rkap_work_plans', 'rkap_budget_items.rkap_work_plan_id', '=', 'rkap_work_plans.id')
            ->join('rkap_submissions', 'rkap_work_plans.rkap_submission_id', '=', 'rkap_submissions.id')
            ->join('coas', 'rkap_budget_items.account_code', '=', 'coas.code')
            ->join('coa_groups', 'coas.coa_group_id', '=', 'coa_groups.id')
            ->where('rkap_submissions.rkap_period_id', $periodId)
            ->when(!$includeAllStatuses, fn ($q) => $q->where('rkap_submissions.status', 'approved'))
            ->when($bureauIds !== null, fn ($q) => $q->whereIn('rkap_submissions.bureau_id', $bureauIds))
            ->whereNull('coas.deleted_at')
            ->whereIn('coa_groups.report_group_id', $plReportGroupIds)
            ->selectRaw("coa_groups.id as coa_group_id, coa_groups.code as coa_group_code, coas.code as coa_code, rkap_budget_item_monthlies.month, SUM(CASE WHEN {$forexCond} AND rkap_budget_items.is_gain = false THEN rkap_budget_item_monthlies.amount WHEN {$forexCond} THEN -rkap_budget_item_monthlies.amount ELSE rkap_budget_item_monthlies.amount END) as total")
            ->groupBy('coa_groups.id', 'coa_groups.code', 'coas.code', 'rkap_budget_item_monthlies.month')
            ->get();

        $cgRealizationsMonthlyRaw = DB::table('rkap_budget_item_realizations')
            ->join('rkap_budget_items', 'rkap_budget_item_realizations.rkap_budget_item_id', '=', 'rkap_budget_items.id')
            ->join('rkap_work_plans', 'rkap_budget_items.rkap_work_plan_id', '=', 'rkap_work_plans.id')
            ->join('rkap_submissions', 'rkap_work_plans.rkap_submission_id', '=', 'rkap_submissions.id')
            ->join('coas', 'rkap_budget_items.account_code', '=', 'coas.code')
            ->join('coa_groups', 'coas.coa_group_id', '=', 'coa_groups.id')
            ->where('rkap_budget_item_realizations.rkap_period_id', $periodId)
            ->when(!$includeAllStatuses, fn ($q) => $q->where('rkap_submissions.status', 'approved'))
            ->when($bureauIds !== null, fn ($q) => $q->whereIn('rkap_submissions.bureau_id', $bureauIds))
            ->whereNull('coas.deleted_at')
            ->whereIn('coa_groups.report_group_id', $plReportGroupIds)
            ->selectRaw("coa_groups.id as coa_group_id, coa_groups.code as coa_group_code, coas.code as coa_code, rkap_budget_item_realizations.month, SUM(CASE WHEN {$forexCond} AND rkap_budget_items.is_gain = false THEN rkap_budget_item_realizations.amount WHEN {$forexCond} THEN -rkap_budget_item_realizations.amount ELSE rkap_budget_item_realizations.amount END) as total")
            ->groupBy('coa_groups.id', 'coa_groups.code', 'coas.code', 'rkap_budget_item_realizations.month')
            ->get();

        $cgProjectionsMonthlyRaw = DB::table('rkap_budget_item_projections')
            ->join('rkap_budget_items', 'rkap_budget_item_projections.rkap_budget_item_id', '=', 'rkap_budget_items.id')
            ->join('rkap_work_plans', 'rkap_budget_items.rkap_work_plan_id', '=', 'rkap_work_plans.id')
            ->join('rkap_submissions', 'rkap_work_plans.rkap_submission_id', '=', 'rkap_submissions.id')
            ->join('coas', 'rkap_budget_items.account_code', '=', 'coas.code')
            ->join('coa_groups', 'coas.coa_group_id', '=', 'coa_groups.id')
            ->where('rkap_submissions.rkap_period_id', $periodId)
            ->when(!$includeAllStatuses, fn ($q) => $q->where('rkap_submissions.status', 'approved'))
            ->when($bureauIds !== null, fn ($q) => $q->whereIn('rkap_submissions.bureau_id', $bureauIds))
            ->whereNull('coas.deleted_at')
            ->whereIn('coa_groups.report_group_id', $plReportGroupIds)
            ->selectRaw("coa_groups.id as coa_group_id, coa_groups.code as coa_group_code, coas.code as coa_code, rkap_budget_item_projections.month, SUM(CASE WHEN {$forexCond} AND rkap_budget_items.is_gain = false THEN rkap_budget_item_projections.amount WHEN {$forexCond} THEN -rkap_budget_item_projections.amount ELSE rkap_budget_item_projections.amount END) as total")
            ->groupBy('coa_groups.id', 'coa_groups.code', 'coas.code', 'rkap_budget_item_projections.month')
            ->get();

        $aggregateMonthlyCgData = function ($rawItems) {
            $aggregated = [];
            foreach ($rawItems as $item) {
                $cgId = $item->coa_group_id;
                $cgCode = $item->coa_group_code;
                $coaCode = $item->coa_code;
                $month = (int) $item->month;
                $amount = (float) $item->total;

                if (!isset($aggregated[$cgId])) {
                    $aggregated[$cgId] = array_fill(1, 12, 0.0);
                }

                if ($cgCode === '7005') {
                    if (str_starts_with($coaCode, '71')) {
                        $aggregated[$cgId][$month] -= $amount;
                    } elseif (str_starts_with($coaCode, '76') || str_starts_with($coaCode, '79')) {
                        $aggregated[$cgId][$month] += $amount;
                    }
                } else {
                    $aggregated[$cgId][$month] += $amount;
                }
            }

            return $aggregated;
        };

        $cgBudgetsMonthly = $aggregateMonthlyCgData($cgBudgetsMonthlyRaw);
        $cgRealizationsMonthly = $aggregateMonthlyCgData($cgRealizationsMonthlyRaw);
        $cgProjectionsMonthly = $aggregateMonthlyCgData($cgProjectionsMonthlyRaw);

        $yearlyItemsMonthly = DB::table('rkap_budget_items')
            ->join('rkap_work_plans', 'rkap_budget_items.rkap_work_plan_id', '=', 'rkap_work_plans.id')
            ->join('rkap_submissions', 'rkap_work_plans.rkap_submission_id', '=', 'rkap_submissions.id')
            ->join('coas', 'rkap_budget_items.account_code', '=', 'coas.code')
            ->join('coa_groups', 'coas.coa_group_id', '=', 'coa_groups.id')
            ->where('rkap_submissions.rkap_period_id', $periodId)
            ->when(!$includeAllStatuses, fn ($q) => $q->where('rkap_submissions.status', 'approved'))
            ->when($bureauIds !== null, fn ($q) => $q->whereIn('rkap_submissions.bureau_id', $bureauIds))
            ->whereNull('coas.deleted_at')
            ->whereIn('coa_groups.report_group_id', $plReportGroupIds)
            ->where('rkap_budget_items.projection', '>', 0)
            ->whereNotExists(function ($query) {
                $query->select(DB::raw(1))
                    ->from('rkap_budget_item_projections')
                    ->whereRaw('rkap_budget_item_projections.rkap_budget_item_id = rkap_budget_items.id');
            })
            ->select(
                'rkap_budget_items.id',
                'rkap_budget_items.projection',
                'coa_groups.id as coa_group_id',
                'coa_groups.code as coa_group_code',
                'coas.code as coa_code'
            )
            ->get();

        $yearlyItemIdsMonthly = $yearlyItemsMonthly->pluck('id')->toArray();
        $monthlyPlans = !empty($yearlyItemIdsMonthly)
            ? DB::table('rkap_budget_item_monthlies')
                ->whereIn('rkap_budget_item_id', $yearlyItemIdsMonthly)
                ->select('rkap_budget_item_id', 'month', 'amount')
                ->get()
                ->groupBy('rkap_budget_item_id')
            : collect();

        foreach ($yearlyItemsMonthly as $item) {
            $cgId = $item->coa_group_id;
            $coaCode = $item->coa_code;
            $projectionAmount = (float) $item->projection;
            $itemPlans = $monthlyPlans->get($item->id, collect());
            $totalPlanAmount = $itemPlans->sum('amount');

            if (!isset($cgProjectionsMonthly[$cgId])) {
                $cgProjectionsMonthly[$cgId] = array_fill(1, 12, 0.0);
            }

            $is7005 = ($item->coa_group_code === '7005');

            if ($totalPlanAmount > 0) {
                foreach ($itemPlans as $plan) {
                    $m = (int) $plan->month;
                    $alloc = $projectionAmount * ((float) $plan->amount / $totalPlanAmount);
                    if ($is7005) {
                        if (str_starts_with($coaCode, '71')) {
                            $cgProjectionsMonthly[$cgId][$m] -= $alloc;
                        } elseif (str_starts_with($coaCode, '76') || str_starts_with($coaCode, '79')) {
                            $cgProjectionsMonthly[$cgId][$m] += $alloc;
                        }
                    } else {
                        $cgProjectionsMonthly[$cgId][$m] += $alloc;
                    }
                }
            } else {
                for ($m = 1; $m <= 12; $m++) {
                    $alloc = $projectionAmount / 12;
                    if ($is7005) {
                        if (str_starts_with($coaCode, '71')) {
                            $cgProjectionsMonthly[$cgId][$m] -= $alloc;
                        } elseif (str_starts_with($coaCode, '76') || str_starts_with($coaCode, '79')) {
                            $cgProjectionsMonthly[$cgId][$m] += $alloc;
                        }
                    } else {
                        $cgProjectionsMonthly[$cgId][$m] += $alloc;
                    }
                }
            }
        }

        $colorPalette = ['primary', 'info', 'success', 'warning', 'danger', 'secondary', 'dark'];
        $deprAmortCodes = ['5006', '6005'];
        $rentCode = '6001';
        $rentNetFactor = 0.180398820557498;

        // Build Monthly PL Groups
        $plGroupsMonthly = [];
        foreach ($plReportGroups as $rg) {
            $itemsMonthly = [];
            $budgetSubtotalMonthly = array_fill(1, 12, 0.0);
            $realizationSubtotalMonthly = array_fill(1, 12, 0.0);
            $projectionSubtotalMonthly = array_fill(1, 12, 0.0);

            $hasFareboxMerged = false;
            $fareboxCg = $rg->coaGroups->first(fn ($c) => $c->code === '5007' || strcasecmp($c->name, 'Kom Farebox') === 0);
            $nonFareboxCg = $rg->coaGroups->first(fn ($c) => $c->code === '5008' || strcasecmp(str_replace(' ', '', $c->name), 'KomNonFarebox') === 0);

            foreach ($rg->coaGroups as $idx => $cg) {
                $budget = $cgBudgetsMonthly[$cg->id] ?? array_fill(1, 12, 0.0);
                $realization = $cgRealizationsMonthly[$cg->id] ?? array_fill(1, 12, 0.0);
                $projection = $cgProjectionsMonthly[$cg->id] ?? array_fill(1, 12, 0.0);

                for ($m = 1; $m <= 12; $m++) {
                    if ($rg->code === 'PL0004') {
                        $isExpenseGroup = in_array($cg->code, ['7000', '7001', '7001A', '7002', '7002A', '7004'], true);
                        $budgetSubtotalMonthly[$m] += $isExpenseGroup ? -$budget[$m] : $budget[$m];
                        $realizationSubtotalMonthly[$m] += $isExpenseGroup ? -$realization[$m] : $realization[$m];
                        $projectionSubtotalMonthly[$m] += $isExpenseGroup ? -$projection[$m] : $projection[$m];
                    } else {
                        $budgetSubtotalMonthly[$m] += $budget[$m];
                        $realizationSubtotalMonthly[$m] += $realization[$m];
                        $projectionSubtotalMonthly[$m] += $projection[$m];
                    }
                }

                $isFareboxItem = ($cg->code === '5007' || strcasecmp($cg->name, 'Kom Farebox') === 0);
                $isNonFareboxItem = ($cg->code === '5008' || strcasecmp(str_replace(' ', '', $cg->name), 'KomNonFarebox') === 0);

                if ($rg->code === 'PL0002' || strcasecmp($rg->name, 'Direct Cost') === 0) {
                    if ($isFareboxItem || $isNonFareboxItem) {
                        if ($hasFareboxMerged) {
                            continue;
                        }
                        $hasFareboxMerged = true;

                        $mergedBudget = array_fill(1, 12, 0.0);
                        $mergedRealization = array_fill(1, 12, 0.0);
                        $mergedProjection = array_fill(1, 12, 0.0);
                        $mergedIds = [];

                        foreach ([$fareboxCg, $nonFareboxCg] as $targetCg) {
                            if (!$targetCg) {
                                continue;
                            }
                            $mergedIds[] = $targetCg->id;
                            $tb = $cgBudgetsMonthly[$targetCg->id] ?? [];
                            $tr = $cgRealizationsMonthly[$targetCg->id] ?? [];
                            $tp = $cgProjectionsMonthly[$targetCg->id] ?? [];
                            for ($m = 1; $m <= 12; $m++) {
                                $mergedBudget[$m] += ($tb[$m] ?? 0.0);
                                $mergedRealization[$m] += ($tr[$m] ?? 0.0);
                                $mergedProjection[$m] += ($tp[$m] ?? 0.0);
                            }
                        }

                        $itemsMonthly[] = [
                            'id' => implode(',', $mergedIds),
                            'key' => '5007_5008',
                            'label' => 'Komersial',
                            'color' => $colorPalette[$idx % count($colorPalette)],
                            'budget' => $mergedBudget,
                            'realization' => $mergedRealization,
                            'projection' => $mergedProjection,
                        ];
                        continue;
                    }
                }

                $itemsMonthly[] = [
                    'id' => $cg->id,
                    'key' => $cg->code,
                    'label' => $cg->name,
                    'color' => $colorPalette[$idx % count($colorPalette)],
                    'budget' => $budget,
                    'realization' => $realization,
                    'projection' => $projection,
                ];
            }

            $plGroupsMonthly[$rg->name] = [
                'label' => $rg->name,
                'items' => $itemsMonthly,
                'budget_subtotal' => $budgetSubtotalMonthly,
                'realization_subtotal' => $realizationSubtotalMonthly,
                'projection_subtotal' => $projectionSubtotalMonthly,
            ];
        }

        $revenueBudgetMonthly = $plGroupsMonthly['Revenue']['budget_subtotal'] ?? array_fill(1, 12, 0.0);
        $revenueRealMonthly = $plGroupsMonthly['Revenue']['realization_subtotal'] ?? array_fill(1, 12, 0.0);
        $revenueProjMonthly = $plGroupsMonthly['Revenue']['projection_subtotal'] ?? array_fill(1, 12, 0.0);

        $directCostBudgetMonthly = $plGroupsMonthly['Direct Cost']['budget_subtotal'] ?? array_fill(1, 12, 0.0);
        $directCostRealMonthly = $plGroupsMonthly['Direct Cost']['realization_subtotal'] ?? array_fill(1, 12, 0.0);
        $directCostProjMonthly = $plGroupsMonthly['Direct Cost']['projection_subtotal'] ?? array_fill(1, 12, 0.0);

        $indirectCostBudgetMonthly = $plGroupsMonthly['Indirect Cost']['budget_subtotal'] ?? array_fill(1, 12, 0.0);
        $indirectCostRealMonthly = $plGroupsMonthly['Indirect Cost']['realization_subtotal'] ?? array_fill(1, 12, 0.0);
        $indirectCostProjMonthly = $plGroupsMonthly['Indirect Cost']['projection_subtotal'] ?? array_fill(1, 12, 0.0);

        $otherBudgetMonthly = $plGroupsMonthly['Other Income']['budget_subtotal'] ?? array_fill(1, 12, 0.0);
        $otherBudgetExpensesMonthly = $plGroupsMonthly['Other Expense']['budget_subtotal'] ?? array_fill(1, 12, 0.0);
        $otherRealMonthly = $plGroupsMonthly['Other Income']['realization_subtotal'] ?? array_fill(1, 12, 0.0);
        $otherRealExpensesMonthly = $plGroupsMonthly['Other Expense']['realization_subtotal'] ?? array_fill(1, 12, 0.0);
        $otherProjMonthly = $plGroupsMonthly['Other Income']['projection_subtotal'] ?? array_fill(1, 12, 0.0);
        $otherProjExpensesMonthly = $plGroupsMonthly['Other Expense']['projection_subtotal'] ?? array_fill(1, 12, 0.0);

        $deprAmortBudgetMonthly = array_fill(1, 12, 0.0);
        $deprAmortRealMonthly = array_fill(1, 12, 0.0);
        $deprAmortProjMonthly = array_fill(1, 12, 0.0);
        $rentBudgetMonthly = array_fill(1, 12, 0.0);
        $rentRealMonthly = array_fill(1, 12, 0.0);
        $rentProjMonthly = array_fill(1, 12, 0.0);

        foreach (['Direct Cost', 'Indirect Cost'] as $groupName) {
            if (isset($plGroupsMonthly[$groupName]['items'])) {
                foreach ($plGroupsMonthly[$groupName]['items'] as $item) {
                    if (in_array($item['key'], $deprAmortCodes, true)) {
                        for ($m = 1; $m <= 12; $m++) {
                            $deprAmortBudgetMonthly[$m] += $item['budget'][$m];
                            $deprAmortRealMonthly[$m] += $item['realization'][$m];
                            $deprAmortProjMonthly[$m] += $item['projection'][$m];
                        }
                    }
                    if ($item['key'] === $rentCode) {
                        for ($m = 1; $m <= 12; $m++) {
                            $rentBudgetMonthly[$m] += $item['budget'][$m];
                            $rentRealMonthly[$m] += $item['realization'][$m];
                            $rentProjMonthly[$m] += $item['projection'][$m];
                        }
                    }
                }
            }
        }

        $grossProfitBudgetMonthly = array_fill(1, 12, 0.0);
        $grossProfitRealMonthly = array_fill(1, 12, 0.0);
        $grossProfitProjMonthly = array_fill(1, 12, 0.0);
        $operatingProfitBudgetMonthly = array_fill(1, 12, 0.0);
        $operatingProfitRealMonthly = array_fill(1, 12, 0.0);
        $operatingProfitProjMonthly = array_fill(1, 12, 0.0);
        $netProfitBudgetMonthly = array_fill(1, 12, 0.0);
        $netProfitRealMonthly = array_fill(1, 12, 0.0);
        $netProfitProjMonthly = array_fill(1, 12, 0.0);
        $ebitdaBudgetMonthly = array_fill(1, 12, 0.0);
        $ebitdaRealMonthly = array_fill(1, 12, 0.0);
        $ebitdaProjMonthly = array_fill(1, 12, 0.0);

        for ($m = 1; $m <= 12; $m++) {
            $grossProfitBudgetMonthly[$m] = $revenueBudgetMonthly[$m] - $directCostBudgetMonthly[$m];
            $grossProfitRealMonthly[$m] = $revenueRealMonthly[$m] - $directCostRealMonthly[$m];
            $grossProfitProjMonthly[$m] = $revenueProjMonthly[$m] - $directCostProjMonthly[$m];

            $operatingProfitBudgetMonthly[$m] = $grossProfitBudgetMonthly[$m] - $indirectCostBudgetMonthly[$m];
            $operatingProfitRealMonthly[$m] = $grossProfitRealMonthly[$m] - $indirectCostRealMonthly[$m];
            $operatingProfitProjMonthly[$m] = $grossProfitProjMonthly[$m] - $indirectCostProjMonthly[$m];

            $ebitdaBudgetMonthly[$m] = $operatingProfitBudgetMonthly[$m] + $deprAmortBudgetMonthly[$m] + ($rentBudgetMonthly[$m] - ($rentBudgetMonthly[$m] * $rentNetFactor));
            $ebitdaRealMonthly[$m] = $operatingProfitRealMonthly[$m] + $deprAmortRealMonthly[$m] + ($rentRealMonthly[$m] * $rentNetFactor);
            $ebitdaProjMonthly[$m] = $operatingProfitProjMonthly[$m] + $deprAmortProjMonthly[$m] + ($rentProjMonthly[$m] * $rentNetFactor);

            $netProfitBudgetMonthly[$m] = $operatingProfitBudgetMonthly[$m] + $otherBudgetMonthly[$m] - $otherBudgetExpensesMonthly[$m];
            $netProfitRealMonthly[$m] = $operatingProfitRealMonthly[$m] + $otherRealMonthly[$m] - $otherRealExpensesMonthly[$m];
            $netProfitProjMonthly[$m] = $operatingProfitProjMonthly[$m] + $otherProjMonthly[$m] - $otherProjExpensesMonthly[$m];
        }

        $plSummaryMonthly = [
            'revenue' => ['label' => __('Total Pendapatan'), 'budget' => $revenueBudgetMonthly, 'realization' => $revenueRealMonthly, 'projection' => $revenueProjMonthly],
            'direct_cost' => ['label' => __('Total Beban Langsung'), 'budget' => $directCostBudgetMonthly, 'realization' => $directCostRealMonthly, 'projection' => $directCostProjMonthly],
            'gross_profit' => ['label' => __('Laba Kotor (Gross Profit)'), 'budget' => $grossProfitBudgetMonthly, 'realization' => $grossProfitRealMonthly, 'projection' => $grossProfitProjMonthly],
            'indirect_cost' => ['label' => __('Total Beban Tidak Langsung'), 'budget' => $indirectCostBudgetMonthly, 'realization' => $indirectCostRealMonthly, 'projection' => $indirectCostProjMonthly],
            'operating_profit' => ['label' => __('Laba (Rugi) Usaha'), 'budget' => $operatingProfitBudgetMonthly, 'realization' => $operatingProfitRealMonthly, 'projection' => $operatingProfitProjMonthly],
            'other_income' => ['label' => __('Pendapatan Lain-lain (Other Income)'), 'budget' => $otherBudgetMonthly, 'realization' => $otherRealMonthly, 'projection' => $otherProjMonthly],
            'other_expense' => ['label' => __('Beban Lain-lain (Other Expense)'), 'budget' => $otherBudgetExpensesMonthly, 'realization' => $otherRealExpensesMonthly, 'projection' => $otherProjExpensesMonthly],
            'net_profit' => ['label' => __('Laba Bersih (Net Profit)'), 'budget' => $netProfitBudgetMonthly, 'realization' => $netProfitRealMonthly, 'projection' => $netProfitProjMonthly],
            'ebitda' => ['label' => __('EBITDA'), 'budget' => $ebitdaBudgetMonthly, 'realization' => $ebitdaRealMonthly, 'projection' => $ebitdaProjMonthly],
        ];

        // Build Cumulative PL Groups
        $plGroups = [];
        foreach ($plReportGroups as $rg) {
            $items = [];
            $budgetSubtotal = 0.0;
            $realizationSubtotal = 0.0;
            $projectionSubtotal = 0.0;

            $hasFareboxMerged = false;
            $fareboxCg = $rg->coaGroups->first(fn ($c) => $c->code === '5007' || strcasecmp($c->name, 'Kom Farebox') === 0);
            $nonFareboxCg = $rg->coaGroups->first(fn ($c) => $c->code === '5008' || strcasecmp(str_replace(' ', '', $c->name), 'KomNonFarebox') === 0);

            foreach ($rg->coaGroups as $idx => $cg) {
                $budget = (float) ($cgBudgets[$cg->id] ?? 0.0);
                $realization = (float) ($cgRealizations[$cg->id] ?? 0.0);
                $projection = (float) ($cgProjections[$cg->id] ?? 0.0);

                if ($rg->code === 'PL0004') {
                    $isExpenseGroup = in_array($cg->code, ['7000', '7001', '7001A', '7002', '7002A', '7004'], true);
                    $budgetSubtotal += $isExpenseGroup ? -$budget : $budget;
                    $realizationSubtotal += $isExpenseGroup ? -$realization : $realization;
                    $projectionSubtotal += $isExpenseGroup ? -$projection : $projection;
                } else {
                    $budgetSubtotal += $budget;
                    $realizationSubtotal += $realization;
                    $projectionSubtotal += $projection;
                }

                $isFareboxItem = ($cg->code === '5007' || strcasecmp($cg->name, 'Kom Farebox') === 0);
                $isNonFareboxItem = ($cg->code === '5008' || strcasecmp(str_replace(' ', '', $cg->name), 'KomNonFarebox') === 0);

                if ($rg->code === 'PL0002' || strcasecmp($rg->name, 'Direct Cost') === 0) {
                    if ($isFareboxItem || $isNonFareboxItem) {
                        if ($hasFareboxMerged) {
                            continue;
                        }
                        $hasFareboxMerged = true;

                        $mergedBudget = 0.0;
                        $mergedRealization = 0.0;
                        $mergedProjection = 0.0;
                        $mergedIds = [];

                        foreach ([$fareboxCg, $nonFareboxCg] as $targetCg) {
                            if (!$targetCg) {
                                continue;
                            }
                            $mergedIds[] = $targetCg->id;
                            $mergedBudget += (float) ($cgBudgets[$targetCg->id] ?? 0.0);
                            $mergedRealization += (float) ($cgRealizations[$targetCg->id] ?? 0.0);
                            $mergedProjection += (float) ($cgProjections[$targetCg->id] ?? 0.0);
                        }

                        $items[] = [
                            'id' => implode(',', $mergedIds),
                            'key' => '5007_5008',
                            'label' => 'Komersial',
                            'color' => $colorPalette[$idx % count($colorPalette)],
                            'budget' => $mergedBudget,
                            'realization' => $mergedRealization,
                            'projection' => $mergedProjection,
                        ];
                        continue;
                    }
                }

                $items[] = [
                    'id' => $cg->id,
                    'key' => $cg->code,
                    'label' => $cg->name,
                    'color' => $colorPalette[$idx % count($colorPalette)],
                    'budget' => $budget,
                    'realization' => $realization,
                    'projection' => $projection,
                ];
            }

            $plGroups[$rg->name] = [
                'label' => $rg->name,
                'items' => $items,
                'budget_subtotal' => $budgetSubtotal,
                'realization_subtotal' => $realizationSubtotal,
                'projection_subtotal' => $projectionSubtotal,
            ];
        }

        $revenueBudget = $plGroups['Revenue']['budget_subtotal'] ?? 0.0;
        $revenueReal = $plGroups['Revenue']['realization_subtotal'] ?? 0.0;
        $revenueProj = $plGroups['Revenue']['projection_subtotal'] ?? 0.0;

        $directCostBudget = $plGroups['Direct Cost']['budget_subtotal'] ?? 0.0;
        $directCostReal = $plGroups['Direct Cost']['realization_subtotal'] ?? 0.0;
        $directCostProj = $plGroups['Direct Cost']['projection_subtotal'] ?? 0.0;

        $indirectCostBudget = $plGroups['Indirect Cost']['budget_subtotal'] ?? 0.0;
        $indirectCostReal = $plGroups['Indirect Cost']['realization_subtotal'] ?? 0.0;
        $indirectCostProj = $plGroups['Indirect Cost']['projection_subtotal'] ?? 0.0;

        $otherBudget = $plGroups['Other Income']['budget_subtotal'] ?? 0.0;
        $otherBudgetExpenses = $plGroups['Other Expense']['budget_subtotal'] ?? 0.0;
        $otherReal = $plGroups['Other Income']['realization_subtotal'] ?? 0.0;
        $otherRealExpenses = $plGroups['Other Expense']['realization_subtotal'] ?? 0.0;
        $otherProj = $plGroups['Other Income']['projection_subtotal'] ?? 0.0;
        $otherProjExpenses = $plGroups['Other Expense']['projection_subtotal'] ?? 0.0;

        $grossProfitBudget = $revenueBudget - $directCostBudget;
        $grossProfitReal = $revenueReal - $directCostReal;
        $grossProfitProj = $revenueProj - $directCostProj;

        $operatingProfitBudget = $grossProfitBudget - $indirectCostBudget;
        $operatingProfitReal = $grossProfitReal - $indirectCostReal;
        $operatingProfitProj = $grossProfitProj - $indirectCostProj;

        $deprAmortBudget = 0.0;
        $deprAmortReal = 0.0;
        $deprAmortProj = 0.0;
        $rentBudget = 0.0;
        $rentReal = 0.0;
        $rentProj = 0.0;

        foreach (['Direct Cost', 'Indirect Cost'] as $groupName) {
            if (isset($plGroups[$groupName]['items'])) {
                foreach ($plGroups[$groupName]['items'] as $item) {
                    if (in_array($item['key'], $deprAmortCodes, true)) {
                        $deprAmortBudget += $item['budget'];
                        $deprAmortReal += $item['realization'];
                        $deprAmortProj += $item['projection'];
                    }
                    if ($item['key'] === $rentCode) {
                        $rentBudget += $item['budget'];
                        $rentReal += $item['realization'];
                        $rentProj += $item['projection'];
                    }
                }
            }
        }

        $ebitdaBudget = $operatingProfitBudget + $deprAmortBudget + ($rentBudget - ($rentBudget * $rentNetFactor));
        $ebitdaReal = $operatingProfitReal + $deprAmortReal + ($rentReal * $rentNetFactor);
        $ebitdaProj = $operatingProfitProj + $deprAmortProj + ($rentProj * $rentNetFactor);

        $netProfitBudget = $operatingProfitBudget + $otherBudget - $otherBudgetExpenses;
        $netProfitReal = $operatingProfitReal + $otherReal - $otherRealExpenses;
        $netProfitProj = $operatingProfitProj + $otherProj - $otherProjExpenses;

        $plSummary = [
            'revenue' => ['label' => __('Total Pendapatan'), 'budget' => $revenueBudget, 'realization' => $revenueReal, 'projection' => $revenueProj],
            'direct_cost' => ['label' => __('Total Beban Langsung'), 'budget' => $directCostBudget, 'realization' => $directCostReal, 'projection' => $directCostProj],
            'gross_profit' => ['label' => __('Laba Kotor (Gross Profit)'), 'budget' => $grossProfitBudget, 'realization' => $grossProfitReal, 'projection' => $grossProfitProj],
            'indirect_cost' => ['label' => __('Total Beban Tidak Langsung'), 'budget' => $indirectCostBudget, 'realization' => $indirectCostReal, 'projection' => $indirectCostProj],
            'operating_profit' => ['label' => __('Laba (Rugi) Usaha'), 'budget' => $operatingProfitBudget, 'realization' => $operatingProfitReal, 'projection' => $operatingProfitProj],
            'other_income' => ['label' => __('Pendapatan Lain-lain (Other Income)'), 'budget' => $otherBudget, 'realization' => $otherReal, 'projection' => $otherProj],
            'other_expense' => ['label' => __('Beban Lain-lain (Other Expense)'), 'budget' => $otherBudgetExpenses, 'realization' => $otherRealExpenses, 'projection' => $otherProjExpenses],
            'net_profit' => ['label' => __('Laba Bersih (Net Profit)'), 'budget' => $netProfitBudget, 'realization' => $netProfitReal, 'projection' => $netProfitProj],
            'ebitda' => ['label' => __('EBITDA'), 'budget' => $ebitdaBudget, 'realization' => $ebitdaReal, 'projection' => $ebitdaProj],
        ];

        return [$plGroups, $plSummary, $plGroupsMonthly, $plSummaryMonthly];
    }

    /**
     * @param array<int>|null $bureauIds
     * @param array<int> $plReportGroupIds
     * @return list<array<string, mixed>>
     */
    private function buildAnnualComparison(int $currentYear, ?array $bureauIds, array $plReportGroupIds): array
    {
        $yearsToCompare = [$currentYear - 1, $currentYear, $currentYear + 1];
        $comparisonData = [];

        foreach ($yearsToCompare as $yr) {
            $period = RkapPeriod::where('year', $yr)->first();
            $incomeBudget = 0.0;
            $incomeReal = 0.0;
            $incomeProj = 0.0;
            $expenseBudget = 0.0;
            $expenseReal = 0.0;
            $expenseProj = 0.0;

            if ($period) {
                $isNextYear = ($yr === $currentYear + 1);

                $budgetItems = DB::table('rkap_budget_items')
                    ->join('rkap_work_plans', 'rkap_budget_items.rkap_work_plan_id', '=', 'rkap_work_plans.id')
                    ->join('rkap_submissions', 'rkap_work_plans.rkap_submission_id', '=', 'rkap_submissions.id')
                    ->join('coas', 'rkap_budget_items.account_code', '=', 'coas.code')
                    ->join('coa_groups', 'coas.coa_group_id', '=', 'coa_groups.id')
                    ->join('report_groups', 'coa_groups.report_group_id', '=', 'report_groups.id')
                    ->where('rkap_submissions.rkap_period_id', $period->id)
                    ->unless($isNextYear, fn ($q) => $q->where('rkap_submissions.status', 'approved'))
                    ->when($bureauIds !== null, fn ($q) => $q->whereIn('rkap_submissions.bureau_id', $bureauIds))
                    ->whereNull('coas.deleted_at')
                    ->whereIn('coa_groups.report_group_id', $plReportGroupIds)
                    ->select(
                        'rkap_budget_items.id',
                        'rkap_budget_items.total_price',
                        'rkap_budget_items.projection',
                        'rkap_budget_items.is_gain',
                        'coas.code as coa_code',
                        'coa_groups.code as coa_group_code',
                        'report_groups.code as report_group_code'
                    )
                    ->get();

                $realizationSums = DB::table('rkap_budget_item_realizations')
                    ->where('rkap_period_id', $period->id)
                    ->groupBy('rkap_budget_item_id')
                    ->select('rkap_budget_item_id', DB::raw('SUM(amount) as total_amount'))
                    ->pluck('total_amount', 'rkap_budget_item_id')
                    ->toArray();

                foreach ($budgetItems as $item) {
                    $amountBudget = (float) $item->total_price;
                    $amountReal = (float) ($realizationSums[$item->id] ?? 0.0);
                    $amountProj = (float) $item->projection;

                    if (Coa::isForexAccount($item->coa_code) && isset($item->is_gain) && (bool) $item->is_gain) {
                        $amountBudget = -$amountBudget;
                        $amountReal = -$amountReal;
                        $amountProj = -$amountProj;
                    }

                    $isExpense = $this->isExpenseBucket($item->report_group_code, $item->coa_group_code, $item->coa_code);

                    if ($isExpense) {
                        $expenseBudget += $amountBudget;
                        $expenseReal += $amountReal;
                        $expenseProj += $amountProj;
                    } else {
                        $incomeBudget += $amountBudget;
                        $incomeReal += $amountReal;
                        $incomeProj += $amountProj;
                    }
                }
            }

            $label = match (true) {
                $yr === $currentYear - 1 => $yr . ' (Tahun Lalu)',
                $yr === $currentYear => $yr . ' (Tahun Berjalan)',
                default => $yr . ' (Tahun Depan)',
            };

            $comparisonData[] = [
                'year' => $yr,
                'label' => $label,
                'income_budget' => $incomeBudget,
                'income_realization' => $incomeReal,
                'income_projection' => $incomeProj,
                'expense_budget' => $expenseBudget,
                'expense_realization' => $expenseReal,
                'expense_projection' => $expenseProj,
            ];
        }

        return $comparisonData;
    }
}

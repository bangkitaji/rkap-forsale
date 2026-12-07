<?php

namespace App\Queries\Analytics;

use App\Models\BalanceSheetOpeningBalance;
use App\Models\ReportGroup;
use App\Models\RkapPeriod;
use App\Services\AnalyticsCacheService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class BalanceSheetQuery
{
    /**
     * @return array<string, mixed>
     */
    public function execute(?int $selectedPeriodId): array
    {
        $availablePeriods = RkapPeriod::orderBy('year', 'desc')->get();

        $activePeriod = $selectedPeriodId
            ? RkapPeriod::find($selectedPeriodId)
            : (RkapPeriod::where('status', 'finalized')->latest('year')->first()
                ?? RkapPeriod::where('year', (int) date('Y'))->first()
                ?? $availablePeriods->first());

        $periodId = $activePeriod?->id ?? 0;
        $cacheKey = AnalyticsCacheService::sectionKey('balance-sheet', $periodId);

        $computed = Cache::remember($cacheKey, AnalyticsCacheService::TTL, function () use ($periodId) {
            return $this->computeBalanceSheet($periodId);
        });

        return [
            'periodId' => $activePeriod?->id,
            'availablePeriods' => AnalyticsScope::serializePeriods($availablePeriods),
            ...$computed,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function openingBalanceData(?int $selectedPeriodId): array
    {
        $availablePeriods = RkapPeriod::orderBy('year', 'desc')->get();

        $activePeriod = $selectedPeriodId
            ? RkapPeriod::find($selectedPeriodId)
            : (RkapPeriod::where('status', 'finalized')->latest('year')->first()
                ?? RkapPeriod::where('year', (int) date('Y'))->first()
                ?? $availablePeriods->first());

        $bsReportGroups = ReportGroup::where('type', 'BS')
            ->orderBy('code')
            ->with(['coaGroups' => function ($q) {
                $q->orderBy('code')->with(['coas' => function ($q2) {
                    $q2->orderBy('code');
                }]);
            }])
            ->get()
            ->map(fn (ReportGroup $rg) => [
                'id' => (int) $rg->id,
                'code' => (string) $rg->code,
                'name' => (string) $rg->name,
                'coa_groups' => $rg->coaGroups->map(fn ($cg) => [
                    'id' => (int) $cg->id,
                    'code' => (string) $cg->code,
                    'name' => (string) $cg->name,
                    'coas' => $cg->coas->map(fn ($coa) => [
                        'id' => (int) $coa->id,
                        'code' => (string) $coa->code,
                        'title' => (string) $coa->title,
                    ])->values()->all(),
                ])->values()->all(),
            ])->values()->all();

        $openingBalances = [];
        if ($activePeriod) {
            $openingBalances = BalanceSheetOpeningBalance::where('rkap_period_id', $activePeriod->id)
                ->pluck('amount', 'coa_id')
                ->map(fn ($v) => (float) $v)
                ->toArray();
        }

        return [
            'periodId' => $activePeriod?->id,
            'availablePeriods' => AnalyticsScope::serializePeriods($availablePeriods),
            'bsReportGroups' => $bsReportGroups,
            'openingBalances' => $openingBalances,
        ];
    }

    /**
     * @return array{bsData: list<array<string, mixed>>, totals: array<string, array<string, float>>}
     */
    private function computeBalanceSheet(int $periodId): array
    {
        $bsData = [];
        $totals = [
            'aset' => ['opening' => 0.0, 'budget' => 0.0, 'realization' => 0.0, 'projection' => 0.0],
            'liabilitas_ekuitas' => ['opening' => 0.0, 'budget' => 0.0, 'realization' => 0.0, 'projection' => 0.0],
        ];

        if (!$periodId) {
            return compact('bsData', 'totals');
        }

        $bsReportGroups = ReportGroup::where('type', 'BS')
            ->orderBy('code')
            ->with(['coaGroups' => function ($q) {
                $q->orderBy('code')->with(['coas' => function ($q2) {
                    $q2->orderBy('code');
                }]);
            }])
            ->get();

        $openingBalances = BalanceSheetOpeningBalance::where('rkap_period_id', $periodId)
            ->pluck('amount', 'coa_id')
            ->toArray();

        $budgets = DB::table('rkap_budget_items')
            ->join('rkap_work_plans', 'rkap_budget_items.rkap_work_plan_id', '=', 'rkap_work_plans.id')
            ->join('rkap_submissions', 'rkap_work_plans.rkap_submission_id', '=', 'rkap_submissions.id')
            ->join('coas', 'rkap_budget_items.account_code', '=', 'coas.code')
            ->where('rkap_submissions.rkap_period_id', $periodId)
            ->select('coas.id as coa_id', DB::raw('SUM(rkap_budget_items.total_price) as total'))
            ->groupBy('coas.id')
            ->pluck('total', 'coa_id')
            ->toArray();

        $realizations = DB::table('rkap_budget_item_realizations')
            ->join('rkap_budget_items', 'rkap_budget_item_realizations.rkap_budget_item_id', '=', 'rkap_budget_items.id')
            ->join('rkap_work_plans', 'rkap_budget_items.rkap_work_plan_id', '=', 'rkap_work_plans.id')
            ->join('rkap_submissions', 'rkap_work_plans.rkap_submission_id', '=', 'rkap_submissions.id')
            ->join('coas', 'rkap_budget_items.account_code', '=', 'coas.code')
            ->where('rkap_budget_item_realizations.rkap_period_id', $periodId)
            ->select('coas.id as coa_id', DB::raw('SUM(rkap_budget_item_realizations.amount) as total'))
            ->groupBy('coas.id')
            ->pluck('total', 'coa_id')
            ->toArray();

        $projections = DB::table('rkap_budget_items')
            ->join('rkap_work_plans', 'rkap_budget_items.rkap_work_plan_id', '=', 'rkap_work_plans.id')
            ->join('rkap_submissions', 'rkap_work_plans.rkap_submission_id', '=', 'rkap_submissions.id')
            ->join('coas', 'rkap_budget_items.account_code', '=', 'coas.code')
            ->leftJoin(
                DB::raw('(SELECT rkap_budget_item_id, SUM(amount) as proj_total FROM rkap_budget_item_projections GROUP BY rkap_budget_item_id) as p'),
                'p.rkap_budget_item_id',
                '=',
                'rkap_budget_items.id'
            )
            ->where('rkap_submissions.rkap_period_id', $periodId)
            ->select('coas.id as coa_id', DB::raw('SUM(COALESCE(p.proj_total, rkap_budget_items.projection, rkap_budget_items.total_price)) as total'))
            ->groupBy('coas.id')
            ->pluck('total', 'coa_id')
            ->toArray();

        $netProfit = $this->calculateNetProfit($periodId);

        $cashCoaId = null;
        $cyeCoaId = null;

        foreach ($bsReportGroups as $rg) {
            foreach ($rg->coaGroups as $cg) {
                foreach ($cg->coas as $coa) {
                    if (!$cashCoaId && $rg->code === 'BS0001') {
                        if ($coa->code === '110201' || str_starts_with($coa->code, '1102') || str_starts_with($coa->code, '1101')) {
                            $cashCoaId = $coa->id;
                        }
                    }
                    if (!$cyeCoaId && $rg->code === 'BS0005') {
                        if ($coa->code === '322101' || str_contains(strtolower($coa->title), 'tahun berjalan')) {
                            $cyeCoaId = $coa->id;
                        }
                    }
                }
            }
        }

        if (!$cashCoaId && $bsReportGroups->isNotEmpty()) {
            $firstRg = $bsReportGroups->firstWhere('code', 'BS0001');
            if ($firstRg && $firstRg->coaGroups->isNotEmpty()) {
                $firstCg = $firstRg->coaGroups->first();
                if ($firstCg && $firstCg->coas->isNotEmpty()) {
                    $cashCoaId = $firstCg->coas->first()->id;
                }
            }
        }

        $nonCashAssetMut = ['budget' => 0.0, 'realization' => 0.0, 'projection' => 0.0];
        $liabilityMut = ['budget' => 0.0, 'realization' => 0.0, 'projection' => 0.0];
        $otherEquityMut = ['budget' => 0.0, 'realization' => 0.0, 'projection' => 0.0];

        foreach ($bsReportGroups as $rg) {
            foreach ($rg->coaGroups as $cg) {
                foreach ($cg->coas as $coa) {
                    if ($coa->id === $cashCoaId || $coa->id === $cyeCoaId) {
                        continue;
                    }

                    $b = (float) ($budgets[$coa->id] ?? 0);
                    $r = (float) ($realizations[$coa->id] ?? 0);
                    $p = (float) ($projections[$coa->id] ?? 0);

                    if (in_array($rg->code, ['BS0001', 'BS0002'], true)) {
                        $nonCashAssetMut['budget'] += $b;
                        $nonCashAssetMut['realization'] += $r;
                        $nonCashAssetMut['projection'] += $p;
                    } elseif (in_array($rg->code, ['BS0003', 'BS0004'], true)) {
                        $liabilityMut['budget'] += $b;
                        $liabilityMut['realization'] += $r;
                        $liabilityMut['projection'] += $p;
                    } elseif ($rg->code === 'BS0005') {
                        $otherEquityMut['budget'] += $b;
                        $otherEquityMut['realization'] += $r;
                        $otherEquityMut['projection'] += $p;
                    }
                }
            }
        }

        $cashMut = [
            'budget' => $netProfit['budget'] + $liabilityMut['budget'] + $otherEquityMut['budget'] - $nonCashAssetMut['budget'],
            'realization' => $netProfit['realization'] + $liabilityMut['realization'] + $otherEquityMut['realization'] - $nonCashAssetMut['realization'],
            'projection' => $netProfit['projection'] + $liabilityMut['projection'] + $otherEquityMut['projection'] - $nonCashAssetMut['projection'],
        ];

        $cyeProcessed = false;

        foreach ($bsReportGroups as $rg) {
            $rgType = in_array($rg->code, ['BS0001', 'BS0002'], true) ? 'aset' : 'liabilitas_ekuitas';

            $rgData = [
                'id' => (int) $rg->id,
                'code' => (string) $rg->code,
                'name' => (string) $rg->name,
                'type' => $rgType,
                'opening' => 0.0,
                'budget' => 0.0,
                'realization' => 0.0,
                'projection' => 0.0,
                'groups' => [],
            ];

            foreach ($rg->coaGroups as $cg) {
                $cgData = [
                    'id' => (int) $cg->id,
                    'code' => (string) $cg->code,
                    'name' => (string) $cg->name,
                    'opening' => 0.0,
                    'budget' => 0.0,
                    'realization' => 0.0,
                    'projection' => 0.0,
                    'coas' => [],
                ];

                foreach ($cg->coas as $coa) {
                    $opening = (float) ($openingBalances[$coa->id] ?? 0);

                    if ($coa->id === $cashCoaId) {
                        $budgetMut = $cashMut['budget'];
                        $realMut = $cashMut['realization'];
                        $projMut = $cashMut['projection'];
                    } elseif ($coa->id === $cyeCoaId) {
                        $budgetMut = $netProfit['budget'];
                        $realMut = $netProfit['realization'];
                        $projMut = $netProfit['projection'];
                        $cyeProcessed = true;
                    } else {
                        $budgetMut = (float) ($budgets[$coa->id] ?? 0);
                        $realMut = (float) ($realizations[$coa->id] ?? 0);
                        $projMut = (float) ($projections[$coa->id] ?? 0);
                    }

                    $budget = $opening + $budgetMut;
                    $realization = $opening + $realMut;
                    $projection = $opening + $projMut;

                    $cgData['coas'][] = [
                        'id' => (int) $coa->id,
                        'code' => (string) $coa->code,
                        'name' => (string) $coa->title,
                        'opening' => $opening,
                        'budget' => $budget,
                        'realization' => $realization,
                        'projection' => $projection,
                    ];

                    $cgData['opening'] += $opening;
                    $cgData['budget'] += $budget;
                    $cgData['realization'] += $realization;
                    $cgData['projection'] += $projection;
                }

                $rgData['groups'][] = $cgData;
                $rgData['opening'] += $cgData['opening'];
                $rgData['budget'] += $cgData['budget'];
                $rgData['realization'] += $cgData['realization'];
                $rgData['projection'] += $cgData['projection'];
            }

            if ($rg->code === 'BS0005' && !$cyeProcessed) {
                $rgData['groups'][] = [
                    'id' => 'cye',
                    'code' => 'CYE',
                    'name' => 'Laba / (Rugi) Tahun Berjalan',
                    'opening' => 0.0,
                    'budget' => $netProfit['budget'],
                    'realization' => $netProfit['realization'],
                    'projection' => $netProfit['projection'],
                    'coas' => [],
                ];

                $rgData['budget'] += $netProfit['budget'];
                $rgData['realization'] += $netProfit['realization'];
                $rgData['projection'] += $netProfit['projection'];
            }

            $bsData[] = $rgData;
            $totals[$rgType]['opening'] += $rgData['opening'];
            $totals[$rgType]['budget'] += $rgData['budget'];
            $totals[$rgType]['realization'] += $rgData['realization'];
            $totals[$rgType]['projection'] += $rgData['projection'];
        }

        return compact('bsData', 'totals');
    }

    /**
     * @return array{budget: float, realization: float, projection: float}
     */
    private function calculateNetProfit(int $periodId): array
    {
        $plGroups = ReportGroup::where('type', 'PL')->with('coaGroups.coas')->get();
        $plCoaIds = [];
        $revCoaIds = [];
        $expCoaIds = [];

        foreach ($plGroups as $rg) {
            foreach ($rg->coaGroups as $cg) {
                foreach ($cg->coas as $coa) {
                    $plCoaIds[] = $coa->id;
                    if (in_array($rg->code, ['PL0001', 'PL0004'], true)) {
                        $revCoaIds[] = $coa->id;
                    } else {
                        $expCoaIds[] = $coa->id;
                    }
                }
            }
        }

        if (empty($plCoaIds)) {
            return ['budget' => 0.0, 'realization' => 0.0, 'projection' => 0.0];
        }

        $budgets = DB::table('rkap_budget_items')
            ->join('rkap_work_plans', 'rkap_budget_items.rkap_work_plan_id', '=', 'rkap_work_plans.id')
            ->join('rkap_submissions', 'rkap_work_plans.rkap_submission_id', '=', 'rkap_submissions.id')
            ->join('coas', 'rkap_budget_items.account_code', '=', 'coas.code')
            ->where('rkap_submissions.rkap_period_id', $periodId)
            ->whereIn('coas.id', $plCoaIds)
            ->select('coas.id as coa_id', DB::raw('SUM(rkap_budget_items.total_price) as total'))
            ->groupBy('coas.id')
            ->pluck('total', 'coa_id')
            ->toArray();

        $realizations = DB::table('rkap_budget_item_realizations')
            ->join('rkap_budget_items', 'rkap_budget_item_realizations.rkap_budget_item_id', '=', 'rkap_budget_items.id')
            ->join('rkap_work_plans', 'rkap_budget_items.rkap_work_plan_id', '=', 'rkap_work_plans.id')
            ->join('rkap_submissions', 'rkap_work_plans.rkap_submission_id', '=', 'rkap_submissions.id')
            ->join('coas', 'rkap_budget_items.account_code', '=', 'coas.code')
            ->where('rkap_budget_item_realizations.rkap_period_id', $periodId)
            ->whereIn('coas.id', $plCoaIds)
            ->select('coas.id as coa_id', DB::raw('SUM(rkap_budget_item_realizations.amount) as total'))
            ->groupBy('coas.id')
            ->pluck('total', 'coa_id')
            ->toArray();

        $projections = DB::table('rkap_budget_items')
            ->join('rkap_work_plans', 'rkap_budget_items.rkap_work_plan_id', '=', 'rkap_work_plans.id')
            ->join('rkap_submissions', 'rkap_work_plans.rkap_submission_id', '=', 'rkap_submissions.id')
            ->join('coas', 'rkap_budget_items.account_code', '=', 'coas.code')
            ->leftJoin(
                DB::raw('(SELECT rkap_budget_item_id, SUM(amount) as proj_total FROM rkap_budget_item_projections GROUP BY rkap_budget_item_id) as p'),
                'p.rkap_budget_item_id',
                '=',
                'rkap_budget_items.id'
            )
            ->where('rkap_submissions.rkap_period_id', $periodId)
            ->whereIn('coas.id', $plCoaIds)
            ->select('coas.id as coa_id', DB::raw('SUM(COALESCE(p.proj_total, rkap_budget_items.projection, rkap_budget_items.total_price)) as total'))
            ->groupBy('coas.id')
            ->pluck('total', 'coa_id')
            ->toArray();

        $np = ['budget' => 0.0, 'realization' => 0.0, 'projection' => 0.0];

        foreach ($revCoaIds as $id) {
            $np['budget'] += (float) ($budgets[$id] ?? 0);
            $np['realization'] += (float) ($realizations[$id] ?? 0);
            $np['projection'] += (float) ($projections[$id] ?? 0);
        }

        foreach ($expCoaIds as $id) {
            $np['budget'] -= (float) ($budgets[$id] ?? 0);
            $np['realization'] -= (float) ($realizations[$id] ?? 0);
            $np['projection'] -= (float) ($projections[$id] ?? 0);
        }

        return $np;
    }
}

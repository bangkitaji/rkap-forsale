<?php

namespace App\Queries\Rkap;

use App\Models\OrganizationUnit;
use App\Models\RkapBudgetItem;
use App\Models\RkapPeriod;
use App\Models\RkapProjectionLog;
use App\Models\RkapSubmission;
use App\Models\Setting;
use App\Models\User;

class RkapProjectionQuery
{
    /**
     * @param array<string, mixed> $filters
     * @return array<string, mixed>
     */
    public function indexData(User $user, array $filters): array
    {
        $activeTab = in_array($filters['activeTab'] ?? 'input', ['input', 'summary'], true)
            ? (string) ($filters['activeTab'] ?? 'input')
            : 'input';

        $filterStatus = is_array($filters['filterStatus'] ?? null)
            ? $filters['filterStatus']
            : (is_string($filters['filterStatus'] ?? null) && $filters['filterStatus'] !== ''
                ? explode(',', (string) $filters['filterStatus'])
                : []);

        $org = RkapOrgFilterScope::resolveFilterIds(
            $user,
            !empty($filters['directorateId']) ? (int) $filters['directorateId'] : null,
            !empty($filters['departmentId']) ? (int) $filters['departmentId'] : null,
            !empty($filters['bureauId']) ? (int) $filters['bureauId'] : null
        );

        $unitFilters = [];
        foreach ((array) ($filters['unitFilters'] ?? []) as $depthKey => $uId) {
            if (!empty($uId)) {
                $unitFilters[(int) $depthKey] = (int) $uId;
            }
        }
        if (empty($unitFilters)) {
            if ($org['directorateId']) {
                $id = OrganizationUnit::where('legacy_type', 'directorate')->where('legacy_id', $org['directorateId'])->value('id');
                if ($id) $unitFilters[1] = (int) $id;
            }
            if ($org['departmentId']) {
                $id = OrganizationUnit::where('legacy_type', 'department')->where('legacy_id', $org['departmentId'])->value('id');
                if ($id) $unitFilters[2] = (int) $id;
            }
            if ($org['bureauId']) {
                $id = OrganizationUnit::where('legacy_type', 'bureau')->where('legacy_id', $org['bureauId'])->value('id');
                if ($id) $unitFilters[3] = (int) $id;
            }
        }

        $currentYear = (int) date('Y');
        $activePeriod = RkapPeriod::where('year', $currentYear)->where('status', 'finalized')->first();
        $prevPeriod = $activePeriod
            ? RkapPeriod::where('year', '<', $activePeriod->year)->orderByDesc('year')->first()
            : null;

        $dropdowns = RkapOrgFilterScope::dropdownOptions($user, $org['directorateId'], $org['departmentId']);
        $dynamicFilterLevels = RkapOrgFilterScope::dynamicFilterOptions($user, $unitFilters);
        $projectionStatus = (string) Setting::get('rkap_projection_status', 'open');
        $isProjectionClosed = in_array($projectionStatus, ['closed', 'close'], true);
        $allowExceedBudget = Setting::get('rkap_allow_projection_exceed_budget', '0') === '1';

        $closedMonths = [];
        for ($m = 1; $m <= 12; $m++) {
            $closedMonths[$m] = $activePeriod ? $activePeriod->isMonthClosed($m) : false;
        }

        $targetUnitIds = !empty($unitFilters) ? RkapOrgFilterScope::targetUnitIds($user, $unitFilters) : null;
        $targetBureauIds = RkapOrgFilterScope::targetBureauIds(
            $user,
            $org['directorateId'],
            $org['departmentId'],
            $org['bureauId'],
            false
        );
        if ($targetUnitIds !== null && !empty($unitFilters)) {
            $mappedBureaus = OrganizationUnit::whereIn('id', $targetUnitIds)
                ->where('legacy_type', 'bureau')
                ->whereNotNull('legacy_id')
                ->pluck('legacy_id')
                ->map(fn ($v) => (int) $v)
                ->all();
            if (!empty($mappedBureaus)) {
                $targetBureauIds = $mappedBureaus;
            }
        }

        $submissions = collect();
        if ($activePeriod && (!empty($targetBureauIds) || !empty($targetUnitIds)) && $activeTab === 'input') {
            $submissions = RkapSubmission::with([
                'organizationUnit.level',
                'bureau',
                'workPlans.budgetItems.realizations' => fn ($q) => $q->where('rkap_period_id', $activePeriod->id),
                'workPlans.budgetItems.projections',
                'workPlans.budgetItems.projectionCashOuts',
                'workPlans.budgetItems.monthlies',
                'period',
            ])
                ->whereIn('bureau_id', $targetBureauIds)
                ->where('rkap_period_id', $activePeriod->id)
                ->where('status', 'approved')
                ->get();
        }

        $serializedSubmissions = $submissions->map(fn (RkapSubmission $sub) => [
            'id' => (int) $sub->id,
            'bureau_code' => (string) ($sub->bureau?->code ?? '-'),
            'bureau_name' => (string) ($sub->bureau?->name ?? '-'),
            'work_plans' => $sub->workPlans->map(fn ($wp) => [
                'id' => (int) $wp->id,
                'program_code' => (string) ($wp->program_code ?? '-'),
                'program_name' => (string) ($wp->program_name ?? '-'),
                'budget_items' => $wp->budgetItems->map(function (RkapBudgetItem $bi) use ($closedMonths) {
                    $monthlyPlans = [];
                    $monthlyRealizations = [];
                    $monthlyProjections = [];
                    $monthlyCashOuts = [];
                    $realizationCount = [];

                    for ($m = 1; $m <= 12; $m++) {
                        $monthlyPlans[$m] = (float) ($bi->monthlies->firstWhere('month', $m)?->amount ?? 0);
                        $rRows = $bi->realizations->where('month', $m);
                        $realizationCount[$m] = $rRows->count();
                        $monthlyRealizations[$m] = (float) $rRows->sum('amount');
                        $monthlyProjections[$m] = $bi->projections->firstWhere('month', $m)
                            ? (float) $bi->projections->firstWhere('month', $m)->amount
                            : $monthlyPlans[$m];
                        $monthlyCashOuts[$m] = (float) ($bi->projectionCashOuts->firstWhere('month', $m)?->amount ?? 0);
                    }

                    $hasMonthlyProj = $bi->projections->count() > 0;
                    $inputMode = ((float) $bi->projection > 0 && !$hasMonthlyProj) ? 'yearly' : 'monthly';

                    return [
                        'id' => (int) $bi->id,
                        'account_code' => (string) ($bi->account_code ?? '-'),
                        'description' => (string) ($bi->description ?? '-'),
                        'total_price' => (float) $bi->total_price,
                        'total_realization' => (float) $bi->realizations->sum('amount'),
                        'projection' => (float) $bi->projection,
                        'input_mode' => $inputMode,
                        'mode_locked' => $hasMonthlyProj || (float) $bi->projection > 0,
                        'monthly_plans' => $monthlyPlans,
                        'monthly_realizations' => $monthlyRealizations,
                        'has_realization_months' => array_map(fn ($c) => $c > 0, $realizationCount),
                        'monthly_projections' => $monthlyProjections,
                        'monthly_cash_outs' => $monthlyCashOuts,
                        'closed_months' => $closedMonths,
                    ];
                })->values()->all(),
            ])->values()->all(),
        ])->values()->all();

        $summaryData = $activeTab === 'summary'
            ? $this->buildSummaryData($activePeriod?->id, $org['directorateId'], $org['departmentId'], $org['bureauId'], $filterStatus)
            : ['stats' => [], 'rows' => []];

        $filteredTotals = $this->computeFilteredTotals($user, $activePeriod?->id, $org['directorateId'], $org['departmentId'], $org['bureauId']);

        return [
            'activeTab' => $activeTab,
            'activePeriod' => $activePeriod ? [
                'id' => (int) $activePeriod->id,
                'title' => (string) $activePeriod->title,
                'year' => (int) $activePeriod->year,
            ] : null,
            'prevPeriod' => $prevPeriod ? [
                'id' => (int) $prevPeriod->id,
                'title' => (string) $prevPeriod->title,
                'year' => (int) $prevPeriod->year,
            ] : null,
            'filters' => [
                'directorateId' => $org['directorateId'],
                'departmentId' => $org['departmentId'],
                'bureauId' => $org['bureauId'],
                'unitFilters' => $unitFilters,
                'filterStatus' => $filterStatus,
            ],
            'dynamicFilterLevels' => $dynamicFilterLevels,
            'directorateOptions' => $dropdowns['directorateOptions'],
            'departmentOptions' => $dropdowns['departmentOptions'],
            'bureauOptions' => $dropdowns['bureauOptions'],
            'submissions' => $serializedSubmissions,
            'summaryData' => $summaryData,
            'filteredTotals' => $filteredTotals,
            'isProjectionClosed' => $isProjectionClosed,
            'allowExceedBudget' => $allowExceedBudget,
            'closedMonths' => $closedMonths,
            'currentMonth' => (int) date('n'),
            'canEdit' => $user->can('rkap.projection.input') && !$isProjectionClosed,
            'canUploadBulk' => $user->can('rkap.projection.input') && ($user->hasRole('admin') || $user->hasRole('verifikator')),
        ];
    }

    /**
     * @param list<string> $filterStatus
     * @return array<string, mixed>
     */
    public function buildSummaryData(?int $activePeriodId, ?int $directorateId, ?int $departmentId, ?int $bureauId, array $filterStatus): array
    {
        if (!$activePeriodId) {
            return [
                'stats' => [
                    'total_bureaus' => 0,
                    'total_items' => 0,
                    'filled_items' => 0,
                    'unfilled_items' => 0,
                    'percentage' => 0,
                ],
                'rows' => [],
            ];
        }

        $query = RkapSubmission::with([
            'bureau.department.directorate',
            'workPlans.budgetItems.projections',
        ])
            ->where('rkap_period_id', $activePeriodId)
            ->where('status', 'approved');

        if ($bureauId) {
            $query->where('bureau_id', $bureauId);
        } elseif ($departmentId) {
            $query->whereHas('bureau', fn ($q) => $q->where('department_id', $departmentId));
        } elseif ($directorateId) {
            $query->whereHas('bureau.department', fn ($q) => $q->where('directorate_id', $directorateId));
        }

        $rows = [];
        foreach ($query->get() as $sub) {
            $total = 0;
            $filled = 0;
            foreach ($sub->workPlans as $wp) {
                foreach ($wp->budgetItems as $bi) {
                    $total++;
                    if ($bi->projections->count() > 0 || (float) $bi->projection > 0) {
                        $filled++;
                    }
                }
            }

            $pct = $total > 0 ? round(($filled / $total) * 100, 1) : 0.0;
            $status = $pct === 100.0 ? 'Selesai' : ($pct > 0.0 ? 'Sedang Diisi' : 'Belum Diisi');

            $rows[] = [
                'directorate' => (string) ($sub->bureau->department->directorate->name ?? '-'),
                'department' => (string) ($sub->bureau->department->name ?? '-'),
                'bureau_code' => (string) $sub->bureau->code,
                'bureau_name' => (string) $sub->bureau->name,
                'total_items' => $total,
                'filled_items' => $filled,
                'unfilled_items' => $total - $filled,
                'percentage' => $pct,
                'status' => $status,
            ];
        }

        $validStatuses = ['Selesai', 'Sedang Diisi', 'Belum Diisi'];
        $activeFilters = array_filter($filterStatus, fn ($s) => in_array($s, $validStatuses, true));

        $collection = collect($rows);
        if (!empty($activeFilters)) {
            $collection = $collection->filter(fn ($row) => in_array($row['status'], $activeFilters, true));
        }

        $sorted = $collection->sortBy('bureau_code')->values()->all();
        $grandTotal = collect($sorted)->sum('total_items');
        $grandFilled = collect($sorted)->sum('filled_items');

        return [
            'stats' => [
                'total_bureaus' => count($sorted),
                'total_items' => $grandTotal,
                'filled_items' => $grandFilled,
                'unfilled_items' => collect($sorted)->sum('unfilled_items'),
                'percentage' => $grandTotal > 0 ? round(($grandFilled / $grandTotal) * 100, 1) : 0.0,
            ],
            'rows' => $sorted,
        ];
    }

    /**
     * @return array<string, float>
     */
    public function computeFilteredTotals(User $user, ?int $activePeriodId, ?int $directorateId, ?int $departmentId, ?int $bureauId): array
    {
        if (!$activePeriodId) {
            return [
                'total_budget' => 0.0,
                'total_realization' => 0.0,
                'total_projection' => 0.0,
                'variance' => 0.0,
                'realization_percentage' => 0.0,
                'projection_percentage' => 0.0,
            ];
        }

        $query = RkapSubmission::with(['workPlans.budgetItems.realizations', 'workPlans.budgetItems.projections'])
            ->where('rkap_period_id', $activePeriodId)
            ->where('status', 'approved');

        $targetBureaus = RkapOrgFilterScope::targetBureauIds($user, $directorateId, $departmentId, $bureauId, true);
        if ($bureauId || $departmentId || $directorateId || $user->isKepalaBiro() || $user->isKepalaDepartemen() || ($user->isDireksi() && !$user->isDirekturFinance())) {
            $query->whereIn('bureau_id', $targetBureaus);
        }

        $budget = 0.0;
        $realization = 0.0;
        $projection = 0.0;

        foreach ($query->get() as $sub) {
            foreach ($sub->workPlans as $wp) {
                foreach ($wp->budgetItems as $bi) {
                    $budget += (float) $bi->total_price;
                    $realization += (float) $bi->realizations->sum('amount');
                    $projection += (float) $bi->projection;
                }
            }
        }

        return [
            'total_budget' => $budget,
            'total_realization' => $realization,
            'total_projection' => $projection,
            'variance' => $budget - $projection,
            'realization_percentage' => $budget > 0 ? round(($realization / $budget) * 100, 1) : 0.0,
            'projection_percentage' => $budget > 0 ? round(($projection / $budget) * 100, 1) : 0.0,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function historyData(int $budgetItemId): array
    {
        $budgetItem = RkapBudgetItem::with('workPlan.submission.bureau')->findOrFail($budgetItemId);
        $itemName = ($budgetItem->account_code ? $budgetItem->account_code . ' — ' : '') . ($budgetItem->description ?? '');

        $logs = RkapProjectionLog::with('user')
            ->where('rkap_budget_item_id', $budgetItemId)
            ->orderByDesc('id')
            ->get()
            ->map(fn (RkapProjectionLog $log) => [
                'id' => (int) $log->id,
                'created_at' => $log->created_at?->format('d M Y H:i:s'),
                'user_name' => (string) ($log->user?->name ?? 'Sistem'),
                'source' => match ($log->source) {
                    'bulk_upload' => 'Upload Massal Excel',
                    'realization_upload', 'realization_mass_update', 'realization_delete', 'realization_sync' => 'Sinkronisasi Realisasi',
                    default => 'Penginputan Manual',
                },
                'input_mode' => $log->input_mode === 'yearly' ? 'Tahunan' : 'Bulanan',
                'old_total' => (float) $log->old_total,
                'new_total' => (float) $log->new_total,
                'old_monthly' => $log->old_monthly ?? [],
                'new_monthly' => $log->new_monthly ?? [],
                'notes' => $log->notes,
            ])
            ->values()
            ->all();

        return [
            'budgetItemId' => (int) $budgetItem->id,
            'historyItemName' => $itemName,
            'bureauName' => (string) ($budgetItem->workPlan?->submission?->bureau?->name ?? '-'),
            'historyLogs' => $logs,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function uploadData(): array
    {
        $periods = RkapPeriod::where('status', 'finalized')
            ->whereHas('submissions', fn ($q) => $q->where('status', 'approved'))
            ->orderByDesc('year')
            ->orderByDesc('created_at')
            ->get()
            ->map(fn ($p) => [
                'id' => (int) $p->id,
                'year' => (int) $p->year,
                'title' => (string) $p->title,
            ])
            ->values()
            ->all();

        $status = Setting::get('rkap_projection_status', 'open');

        return [
            'periodOptions' => $periods,
            'isProjectionClosed' => in_array($status, ['closed', 'close'], true),
        ];
    }
}

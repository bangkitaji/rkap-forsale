<?php

namespace App\Queries\Rkap;

use App\Models\Bureau;
use App\Models\OrganizationUnit;
use App\Models\RkapPeriod;
use App\Models\RkapSubmission;
use App\Models\User;

class RkapTrendQuery
{
    /**
     * @param array<string, mixed> $filters
     * @return array<string, mixed>
     */
    public function execute(User $user, array $filters): array
    {
        $activeTab = in_array($filters['activeTab'] ?? 'trend', ['trend', 'summary'], true)
            ? (string) ($filters['activeTab'] ?? 'trend')
            : 'trend';
        $search = trim((string) ($filters['search'] ?? ''));
        $filterStatus = in_array($filters['filterStatus'] ?? 'all', ['all', 'filled', 'unfilled'], true)
            ? (string) ($filters['filterStatus'] ?? 'all')
            : 'all';
        $filterSummaryStatus = is_array($filters['filterSummaryStatus'] ?? null)
            ? $filters['filterSummaryStatus']
            : (is_string($filters['filterSummaryStatus'] ?? null) && $filters['filterSummaryStatus'] !== ''
                ? explode(',', (string) $filters['filterSummaryStatus'])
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
        $currentPeriod = RkapPeriod::where('year', $currentYear)->where('status', 'finalized')->first()
            ?? RkapPeriod::where('status', 'finalized')->orderByDesc('year')->first()
            ?? RkapPeriod::where('status', 'closed')->orderByDesc('year')->first();

        $proposalPeriod = RkapPeriod::where('status', 'open')
            ->when($currentPeriod, fn ($q) => $q->where('year', '>', $currentPeriod->year))
            ->first()
            ?? RkapPeriod::where('status', 'open')->first()
            ?? ($currentPeriod ? RkapPeriod::where('id', '!=', $currentPeriod->id)->orderByDesc('year')->first() : null);

        $currentPeriodId = $currentPeriod?->id;
        $proposalPeriodId = $proposalPeriod?->id;

        $targetUnitIds = !empty($unitFilters) ? RkapOrgFilterScope::targetUnitIds($user, $unitFilters) : null;
        $targetBureauIds = RkapOrgFilterScope::targetBureauIds(
            $user,
            $org['directorateId'],
            $org['departmentId'],
            $org['bureauId'],
            true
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

        $rawItems = $this->computeRawTrendItems($user, $currentPeriodId, $proposalPeriodId, $targetBureauIds);
        $trendData = $this->buildTrendData($rawItems, $search, $filterStatus);
        $summaryData = $this->buildSummaryData($rawItems, $targetBureauIds, $filterSummaryStatus, $currentPeriodId, $proposalPeriodId);
        $dropdowns = RkapOrgFilterScope::dropdownOptions($user, $org['directorateId'], $org['departmentId']);
        $dynamicFilterLevels = RkapOrgFilterScope::dynamicFilterOptions($user, $unitFilters);

        return [
            'activeTab' => $activeTab,
            'currentPeriod' => $currentPeriod ? [
                'id' => (int) $currentPeriod->id,
                'title' => (string) $currentPeriod->title,
                'year' => (int) $currentPeriod->year,
            ] : null,
            'proposalPeriod' => $proposalPeriod ? [
                'id' => (int) $proposalPeriod->id,
                'title' => (string) $proposalPeriod->title,
                'year' => (int) $proposalPeriod->year,
            ] : null,
            'filters' => [
                'directorateId' => $org['directorateId'],
                'departmentId' => $org['departmentId'],
                'bureauId' => $org['bureauId'],
                'unitFilters' => $unitFilters,
                'search' => $search,
                'filterStatus' => $filterStatus,
                'filterSummaryStatus' => $filterSummaryStatus,
            ],
            'dynamicFilterLevels' => $dynamicFilterLevels,
            'directorateOptions' => $dropdowns['directorateOptions'],
            'departmentOptions' => $dropdowns['departmentOptions'],
            'bureauOptions' => $dropdowns['bureauOptions'],
            'trendData' => $trendData,
            'summaryData' => $summaryData,
        ];
    }

    public function canEditJustification(User $user, ?int $bureauId): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        return $user->isKepalaBiro() && $user->bureau_id && (int) $user->bureau_id === (int) $bureauId;
    }

    /**
     * @param list<int> $targetBureauIds
     * @return list<array<string, mixed>>
     */
    public function computeRawTrendItems(User $user, ?int $currentPeriodId, ?int $proposalPeriodId, array $targetBureauIds): array
    {
        if (!$proposalPeriodId || !$currentPeriodId || empty($targetBureauIds)) {
            return [];
        }

        $validStatuses = [
            'draft', 'submitted', 'dept_approved', 'dept_revision', 'dir_review',
            'dir_approved', 'dir_revision', 'final_review', 'final_revision',
            'verifikator_approved', 'pdir_review', 'pdir_revision', 'approved',
        ];

        $proposedSubmissions = RkapSubmission::where('rkap_period_id', $proposalPeriodId)
            ->whereIn('bureau_id', $targetBureauIds)
            ->whereIn('status', $validStatuses)
            ->with([
                'bureau.department.directorate',
                'workPlans.activity',
                'workPlans.workPlan',
                'workPlans.budgetItems',
                'workPlans.trendJustifications' => fn ($q) => $q
                    ->where('current_period_id', $currentPeriodId)
                    ->where('proposal_period_id', $proposalPeriodId)
                    ->with('updater'),
            ])
            ->get();

        $currentSubmissions = RkapSubmission::where('rkap_period_id', $currentPeriodId)
            ->whereIn('bureau_id', $targetBureauIds)
            ->whereIn('status', $validStatuses)
            ->with([
                'bureau.department.directorate',
                'workPlans.activity',
                'workPlans.workPlan',
                'workPlans.budgetItems.projections',
                'workPlans.budgetItems.monthlies',
                'workPlans.trendJustifications' => fn ($q) => $q
                    ->where('current_period_id', $currentPeriodId)
                    ->where('proposal_period_id', $proposalPeriodId)
                    ->with('updater'),
            ])
            ->get();

        $bureauInfoMap = [];
        foreach ($currentSubmissions->concat($proposedSubmissions) as $sub) {
            $bureauInfoMap[$sub->bureau_id] ??= [
                'bureau_name' => $sub->bureau?->name ?? '-',
                'department_name' => $sub->bureau?->department?->name ?? '-',
                'directorate_name' => $sub->bureau?->department?->directorate?->name ?? '-',
            ];
        }

        $currentWorkPlansMap = [];
        foreach ($currentSubmissions as $cSub) {
            $bId = $cSub->bureau_id;
            foreach ($cSub->workPlans as $cWp) {
                $cProj = 0.0;
                foreach ($cWp->budgetItems as $bi) {
                    if ($bi->projections->isNotEmpty()) {
                        $cProj += (float) $bi->projections->sum('amount');
                    } elseif ((float) $bi->projection > 0) {
                        $cProj += (float) $bi->projection;
                    } else {
                        $cProj += (float) $bi->total_price;
                    }
                }

                $wpData = [
                    'wp' => $cWp,
                    'bureau_id' => $bId,
                    'total_budget' => (float) $cWp->total_budget,
                    'total_projection' => $cProj,
                    'matched' => false,
                ];

                if ($cWp->activity_id) {
                    $currentWorkPlansMap["{$bId}_a_{$cWp->activity_id}"] = $wpData;
                } elseif ($cWp->program_code) {
                    $currentWorkPlansMap["{$bId}_c_{$cWp->program_code}"] = $wpData;
                }
                $currentWorkPlansMap["id_{$cWp->id}"] = $wpData;
            }
        }

        $items = [];

        foreach ($proposedSubmissions as $pSub) {
            $bId = (int) $pSub->bureau_id;
            $bureauInfo = $bureauInfoMap[$bId] ?? ['bureau_name' => '-', 'department_name' => '-', 'directorate_name' => '-'];

            foreach ($pSub->workPlans as $pWp) {
                $currData = null;
                if ($pWp->activity_id) {
                    $currData = $currentWorkPlansMap["{$bId}_a_{$pWp->activity_id}"] ?? null;
                } elseif ($pWp->program_code) {
                    $currData = $currentWorkPlansMap["{$bId}_c_{$pWp->program_code}"] ?? null;
                }

                if ($currData) {
                    $cWpId = $currData['wp']->id;
                    if ($currData['wp']->activity_id) {
                        $currentWorkPlansMap["{$bId}_a_{$currData['wp']->activity_id}"]['matched'] = true;
                    } elseif ($currData['wp']->program_code) {
                        $currentWorkPlansMap["{$bId}_c_{$currData['wp']->program_code}"]['matched'] = true;
                    }
                    $currentWorkPlansMap["id_{$cWpId}"]['matched'] = true;
                }

                $rkapCurrent = $currData ? (float) $currData['total_budget'] : 0.0;
                $projCurrent = $currData ? (float) $currData['total_projection'] : 0.0;
                $devProj = $rkapCurrent - $projCurrent;
                $rkapProposed = (float) $pWp->total_budget;
                $devProp = $projCurrent > 0 ? ($rkapProposed - $projCurrent) : ($rkapProposed - $rkapCurrent);

                $itemType = $currData ? 'matched' : 'new';
                $justification = $pWp->trendJustifications->first();

                $items[] = [
                    'work_plan_id' => (int) $pWp->id,
                    'activity_id' => $pWp->activity_id,
                    'program_code' => $pWp->workPlan ? $pWp->workPlan->code : ($pWp->program_code ?? '-'),
                    'program_name' => $pWp->workPlan ? $pWp->workPlan->title : ($pWp->program_name ?? '-'),
                    'code' => $pWp->activity ? $pWp->activity->code : ($pWp->workPlan ? $pWp->workPlan->code : ($pWp->program_code ?? '-')),
                    'name' => $pWp->activity ? $pWp->activity->title : ($pWp->workPlan ? $pWp->workPlan->title : ($pWp->program_name ?? '-')),
                    'description' => $pWp->description,
                    'bureau_id' => $bId,
                    'bureau_name' => $bureauInfo['bureau_name'],
                    'department_name' => $bureauInfo['department_name'],
                    'directorate_name' => $bureauInfo['directorate_name'],
                    'rkap_current' => $rkapCurrent,
                    'projection_current' => $projCurrent,
                    'dev_projection' => $devProj,
                    'rkap_proposed' => $rkapProposed,
                    'dev_proposal' => $devProp,
                    'is_filled' => $justification ? $justification->isFilled() : false,
                    'is_fully_filled' => $justification ? $justification->isFullyFilled($itemType) : false,
                    'justification_projection' => $justification?->justification_deviation_projection ?? '',
                    'justification_proposal' => $justification?->justification_deviation_proposal ?? '',
                    'updated_at' => $justification?->updated_at?->format('d/m/Y H:i'),
                    'updater_name' => $justification?->updater?->name,
                    'can_edit' => $this->canEditJustification($user, $bId),
                    'item_type' => $itemType,
                ];
            }
        }

        $seenCurrentIds = [];
        foreach ($currentWorkPlansMap as $mapKey => $cwpData) {
            if (!str_starts_with($mapKey, 'id_') || $cwpData['matched']) {
                continue;
            }
            $cWp = $cwpData['wp'];
            $cWpId = (int) $cWp->id;
            if (isset($seenCurrentIds[$cWpId])) {
                continue;
            }
            $seenCurrentIds[$cWpId] = true;

            $bId = (int) $cwpData['bureau_id'];
            $bureauInfo = $bureauInfoMap[$bId] ?? ['bureau_name' => '-', 'department_name' => '-', 'directorate_name' => '-'];
            $rkapCurrent = (float) $cwpData['total_budget'];
            $projCurrent = (float) $cwpData['total_projection'];
            $justification = $cWp->trendJustifications->first();

            $items[] = [
                'work_plan_id' => $cWpId,
                'activity_id' => $cWp->activity_id,
                'program_code' => $cWp->workPlan ? $cWp->workPlan->code : ($cWp->program_code ?? '-'),
                'program_name' => $cWp->workPlan ? $cWp->workPlan->title : ($cWp->program_name ?? '-'),
                'code' => $cWp->activity ? $cWp->activity->code : ($cWp->workPlan ? $cWp->workPlan->code : ($cWp->program_code ?? '-')),
                'name' => $cWp->activity ? $cWp->activity->title : ($cWp->workPlan ? $cWp->workPlan->title : ($cWp->program_name ?? '-')),
                'description' => $cWp->description,
                'bureau_id' => $bId,
                'bureau_name' => $bureauInfo['bureau_name'],
                'department_name' => $bureauInfo['department_name'],
                'directorate_name' => $bureauInfo['directorate_name'],
                'rkap_current' => $rkapCurrent,
                'projection_current' => $projCurrent,
                'dev_projection' => $rkapCurrent - $projCurrent,
                'rkap_proposed' => 0.0,
                'dev_proposal' => -$projCurrent,
                'is_filled' => $justification ? $justification->isFilled() : false,
                'is_fully_filled' => $justification ? $justification->isFullyFilled() : false,
                'justification_projection' => $justification?->justification_deviation_projection ?? '',
                'justification_proposal' => $justification?->justification_deviation_proposal ?? '',
                'updated_at' => $justification?->updated_at?->format('d/m/Y H:i'),
                'updater_name' => $justification?->updater?->name,
                'can_edit' => $this->canEditJustification($user, $bId),
                'item_type' => 'discontinued',
            ];
        }

        return $items;
    }

    /**
     * @param list<array<string, mixed>> $items
     * @return array<string, mixed>
     */
    public function buildTrendData(array $items, string $search, string $filterStatus): array
    {
        if (empty($items)) {
            return [
                'items' => [],
                'summary' => [
                    'total_activities' => 0,
                    'filled_count' => 0,
                    'unfilled_count' => 0,
                    'percentage' => 0,
                    'total_rkap_current' => 0.0,
                    'total_proj_current' => 0.0,
                    'total_dev_proj' => 0.0,
                    'total_rkap_proposed' => 0.0,
                    'total_dev_prop' => 0.0,
                ],
            ];
        }

        $totalActivities = count($items);
        $filledCount = 0;
        $totalRkapCurrent = 0.0;
        $totalProjCurrent = 0.0;
        $totalDevProj = 0.0;
        $totalRkapProposed = 0.0;
        $totalDevProp = 0.0;

        foreach ($items as $item) {
            if ($item['is_filled']) {
                $filledCount++;
            }
            $totalRkapCurrent += $item['rkap_current'];
            $totalProjCurrent += $item['projection_current'];
            $totalDevProj += $item['dev_projection'];
            $totalRkapProposed += $item['rkap_proposed'];
            $totalDevProp += $item['dev_proposal'];
        }

        if ($search !== '') {
            $s = strtolower($search);
            $items = array_values(array_filter($items, function ($item) use ($s) {
                return str_contains(strtolower((string) $item['code']), $s)
                    || str_contains(strtolower((string) $item['name']), $s)
                    || str_contains(strtolower((string) $item['bureau_name']), $s)
                    || str_contains(strtolower((string) $item['justification_projection']), $s)
                    || str_contains(strtolower((string) $item['justification_proposal']), $s);
            }));
        }

        if ($filterStatus === 'filled') {
            $items = array_values(array_filter($items, fn ($item) => $item['is_filled']));
        } elseif ($filterStatus === 'unfilled') {
            $items = array_values(array_filter($items, fn ($item) => !$item['is_filled']));
        }

        return [
            'items' => $items,
            'summary' => [
                'total_activities' => $totalActivities,
                'filled_count' => $filledCount,
                'unfilled_count' => $totalActivities - $filledCount,
                'percentage' => $totalActivities > 0 ? round(($filledCount / $totalActivities) * 100) : 0,
                'total_rkap_current' => $totalRkapCurrent,
                'total_proj_current' => $totalProjCurrent,
                'total_dev_proj' => $totalDevProj,
                'total_rkap_proposed' => $totalRkapProposed,
                'total_dev_prop' => $totalDevProp,
            ],
        ];
    }

    /**
     * @param list<array<string, mixed>> $rawItems
     * @param list<int> $targetBureauIds
     * @param list<string> $filterSummaryStatus
     * @return array<string, mixed>
     */
    public function buildSummaryData(array $rawItems, array $targetBureauIds, array $filterSummaryStatus, ?int $currentPeriodId, ?int $proposalPeriodId): array
    {
        if (!$proposalPeriodId || !$currentPeriodId || empty($targetBureauIds)) {
            return [
                'stats' => [
                    'total_bureaus' => 0,
                    'total_activities' => 0,
                    'filled_activities' => 0,
                    'unfilled_activities' => 0,
                    'percentage' => 0,
                ],
                'rows' => [],
            ];
        }

        $itemsByBureau = collect($rawItems)->groupBy('bureau_id');
        $bureaus = Bureau::with('department.directorate')->whereIn('id', $targetBureauIds)->orderBy('code')->get();

        $rows = [];
        foreach ($bureaus as $bur) {
            $bureauItems = $itemsByBureau->get($bur->id, collect());
            $totalAct = $bureauItems->count();
            $filledAct = $bureauItems->filter(fn ($i) => $i['is_filled'])->count();
            $percent = $totalAct > 0 ? round(($filledAct / $totalAct) * 100, 1) : 0.0;

            if ($totalAct === 0) {
                $status = 'Belum Ada Kegiatan';
            } elseif ($percent === 100.0) {
                $status = 'Selesai';
            } elseif ($percent > 0.0) {
                $status = 'Sedang Diisi';
            } else {
                $status = 'Belum Diisi';
            }

            $rows[] = [
                'bureau_id' => (int) $bur->id,
                'directorate' => (string) ($bur->department?->directorate?->name ?? '-'),
                'department' => (string) ($bur->department?->name ?? '-'),
                'bureau_code' => (string) $bur->code,
                'bureau_name' => (string) $bur->name,
                'total_activities' => $totalAct,
                'filled_activities' => $filledAct,
                'unfilled_activities' => $totalAct - $filledAct,
                'percentage' => $percent,
                'status' => $status,
            ];
        }

        $validStatuses = ['Selesai', 'Sedang Diisi', 'Belum Diisi', 'Belum Ada Kegiatan'];
        $activeFilters = array_filter($filterSummaryStatus, fn ($s) => in_array($s, $validStatuses, true));

        $collection = collect($rows);
        if (!empty($activeFilters)) {
            $collection = $collection->filter(fn ($row) => in_array($row['status'], $activeFilters, true));
        }

        $sortedRows = $collection->sortBy('bureau_code')->values()->all();
        $grandTotal = collect($sortedRows)->sum('total_activities');
        $grandFilled = collect($sortedRows)->sum('filled_activities');

        return [
            'stats' => [
                'total_bureaus' => count($sortedRows),
                'total_activities' => $grandTotal,
                'filled_activities' => $grandFilled,
                'unfilled_activities' => collect($sortedRows)->sum('unfilled_activities'),
                'percentage' => $grandTotal > 0 ? round(($grandFilled / $grandTotal) * 100, 1) : 0.0,
            ],
            'rows' => $sortedRows,
        ];
    }
}

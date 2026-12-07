<?php

namespace App\Queries\MasterData;

use App\Models\Activity;
use App\Models\Coa;
use App\Models\CoaCategory;
use App\Models\CoaGroup;
use App\Models\WorkPlan;

class MasterDataQuery
{
    public function workPlans(string $search = '', int $perPage = 10): array
    {
        $workPlans = WorkPlan::query()
            ->withCount('activities')
            ->search('code|title', $search)
            ->orderBy('code')
            ->paginate($perPage)
            ->withQueryString();

        return [
            'workPlans' => $workPlans,
            'filters' => ['search' => $search],
        ];
    }

    public function activities(string $search = '', bool $onlyUnmapped = false, int $perPage = 10): array
    {
        $query = Activity::query()
            ->with(['workPlan:id,code,title', 'coas:id,code,title'])
            ->search('code|title|description', $search);

        if ($onlyUnmapped) {
            $query->whereDoesntHave('coas');
        }

        $activities = $query->orderBy('code')->paginate($perPage)->withQueryString();

        return [
            'activities' => $activities,
            'workPlans' => WorkPlan::orderBy('code')->get(['id', 'code', 'title']),
            'allCoas' => Coa::orderBy('code')->get(['id', 'code', 'title']),
            'unmappedCount' => Activity::whereDoesntHave('coas')->count(),
            'filters' => [
                'search' => $search,
                'only_unmapped' => $onlyUnmapped,
            ],
        ];
    }

    public function activityCoaMapping(
        ?int $activityId = null,
        string $searchActivity = '',
        string $searchMapped = '',
        string $searchUnmapped = '',
        int $perPage = 10
    ): array {
        $activities = Activity::query()
            ->with('workPlan:id,code,title')
            ->withCount('coas')
            ->where('approval_status', 'approved')
            ->when($searchActivity !== '', fn ($q) => $q->search('code|title', $searchActivity))
            ->orderBy('code')
            ->get(['id', 'work_plan_id', 'code', 'title', 'description']);

        $selectedActivity = $activityId
            ? Activity::with(['workPlan:id,code,title', 'coas:id'])->find($activityId)
            : $activities->first();

        $mappedCoas = null;
        $unmappedCoas = null;
        $mappedIds = [];

        if ($selectedActivity) {
            $mappedIds = $selectedActivity->coas()->pluck('coas.id')->all();

            $mappedCoas = $selectedActivity->coas()
                ->when($searchMapped !== '', fn ($q) => $q->search('code|title', $searchMapped))
                ->orderBy('coas.code')
                ->paginate($perPage, ['coas.id', 'coas.code', 'coas.title', 'coas.description'], 'mapped_page')
                ->withQueryString();

            $unmappedCoas = Coa::query()
                ->when(!empty($mappedIds), fn ($q) => $q->whereNotIn('id', $mappedIds))
                ->when($searchUnmapped !== '', fn ($q) => $q->search('code|title', $searchUnmapped))
                ->orderBy('code')
                ->paginate($perPage, ['id', 'code', 'title', 'description'], 'unmapped_page')
                ->withQueryString();
        }

        return [
            'activities' => $activities,
            'selectedActivity' => $selectedActivity,
            'mappedCoas' => $mappedCoas,
            'unmappedCoas' => $unmappedCoas,
            'mappedIds' => $mappedIds,
            'filters' => [
                'activity_id' => $selectedActivity?->id,
                'search_activity' => $searchActivity,
                'search_mapped' => $searchMapped,
                'search_unmapped' => $searchUnmapped,
            ],
        ];
    }

    public function coas(string $search = '', string $filterGroup = '', int $perPage = 10): array
    {
        $query = Coa::query()
            ->with('coaGroup:id,code,name')
            ->search('code|title|description', $search);

        if ($filterGroup === 'unmapped') {
            $query->whereNull('coa_group_id');
        } elseif ($filterGroup !== '') {
            $query->where('coa_group_id', $filterGroup);
        }

        $coas = $query->orderBy('code')->paginate($perPage)->withQueryString();

        return [
            'coas' => $coas,
            'coaGroups' => CoaGroup::orderBy('code')->get(['id', 'code', 'name']),
            'filters' => [
                'search' => $search,
                'filter_group' => $filterGroup,
            ],
        ];
    }

    public function coaGroups(
        string $activeTab = 'groups',
        string $search = '',
        string $searchMapping = '',
        string $filterCoaGroup = '',
        int $perPage = 10
    ): array {
        $coaGroups = CoaGroup::query()
            ->withCount('coas')
            ->search('code|name', $search)
            ->orderBy('code')
            ->paginate($perPage, ['*'], 'groups_page')
            ->withQueryString();

        $coasQuery = Coa::query()->with('coaGroup:id,code,name');
        if ($searchMapping !== '') {
            $coasQuery->search('code|title', $searchMapping);
        }
        if ($filterCoaGroup === 'unmapped') {
            $coasQuery->whereNull('coa_group_id');
        } elseif ($filterCoaGroup !== '') {
            $coasQuery->where('coa_group_id', $filterCoaGroup);
        }

        $coas = $coasQuery->orderBy('code')
            ->paginate($perPage, ['*'], 'mapping_page')
            ->withQueryString();

        return [
            'activeTab' => in_array($activeTab, ['groups', 'mapping'], true) ? $activeTab : 'groups',
            'coaGroups' => $coaGroups,
            'coas' => $coas,
            'allCoaGroups' => CoaGroup::orderBy('code')->get(['id', 'code', 'name']),
            'filters' => [
                'search' => $search,
                'search_mapping' => $searchMapping,
                'filter_coa_group' => $filterCoaGroup,
            ],
        ];
    }

    public function coaProfitLossMapping(
        string $search = '',
        string $filterCoaGroup = '',
        string $filterProfitLossGroup = '',
        int $perPage = 15
    ): array {
        $query = Coa::query()->with(['coaGroup:id,code,name', 'coaCategory:id,key,label,group,color']);

        if ($search !== '') {
            $query->search('code|title', $search);
        }

        if ($filterCoaGroup !== '') {
            $query->where('coa_group_id', $filterCoaGroup);
        }

        if ($filterProfitLossGroup === 'unmapped') {
            $query->whereNull('coa_category_id');
        } elseif ($filterProfitLossGroup === 'mapped') {
            $query->whereNotNull('coa_category_id');
        } elseif ($filterProfitLossGroup !== '') {
            $query->where('coa_category_id', $filterProfitLossGroup);
        }

        $totalCount = Coa::count();
        $mappedCount = Coa::whereNotNull('coa_category_id')->count();

        return [
            'coas' => $query->orderBy('code')->paginate($perPage)->withQueryString(),
            'coaGroups' => CoaGroup::orderBy('code')->get(['id', 'code', 'name']),
            'coaCategories' => CoaCategory::ordered()->get(['id', 'key', 'label', 'group', 'color', 'sort_order']),
            'stats' => [
                'total' => $totalCount,
                'mapped' => $mappedCount,
                'unmapped' => $totalCount - $mappedCount,
            ],
            'filters' => [
                'search' => $search,
                'filter_coa_group' => $filterCoaGroup,
                'filter_profit_loss_group' => $filterProfitLossGroup,
            ],
        ];
    }
}

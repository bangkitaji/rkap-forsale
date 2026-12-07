<?php

namespace App\Queries\Rkap;

use App\Models\Activity;
use App\Models\User;
use App\Models\WorkPlan;

class RkapRequestsQuery
{
    /**
     * @param array<string, mixed> $filters
     * @return array<string, mixed>
     */
    public function execute(User $user, array $filters): array
    {
        $activeTab = in_array($filters['activeTab'] ?? 'work_plan', ['work_plan', 'activity'], true)
            ? (string) ($filters['activeTab'] ?? 'work_plan')
            : 'work_plan';
        $search = trim((string) ($filters['search'] ?? ''));
        $onlyPending = filter_var($filters['onlyPending'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $isApprover = $user->can('masterdata.request.approve');

        $approvedWorkPlans = WorkPlan::where('approval_status', 'approved')
            ->orderBy('code')
            ->get(['id', 'code', 'title'])
            ->map(fn ($wp) => [
                'id' => (int) $wp->id,
                'code' => (string) $wp->code,
                'title' => (string) $wp->title,
            ])
            ->values()
            ->all();

        if ($activeTab === 'work_plan') {
            $paginator = WorkPlan::query()
                ->with('requestedBureau')
                ->when(!$isApprover, fn ($q) => $q->where('requested_by_bureau_id', $user->bureau_id))
                ->whereNotNull('requested_by_bureau_id')
                ->when($onlyPending, fn ($q) => $q->where('approval_status', 'pending'))
                ->when($search !== '', function ($q) use ($search) {
                    $q->where(function ($sub) use ($search) {
                        $sub->where('code', 'like', "%{$search}%")
                            ->orWhere('title', 'like', "%{$search}%");
                    });
                })
                ->orderByDesc('created_at')
                ->paginate(10)
                ->withQueryString();

            $rows = collect($paginator->items())->map(fn (WorkPlan $item) => [
                'id' => (int) $item->id,
                'type' => 'work_plan',
                'code' => (string) $item->code,
                'title' => (string) $item->title,
                'description' => null,
                'work_plan_code' => null,
                'work_plan_title' => null,
                'approval_status' => (string) $item->approval_status,
                'rejection_note' => $item->rejection_note,
                'bureau_name' => (string) ($item->requestedBureau?->name ?? '-'),
                'created_at' => $item->created_at?->format('d M Y H:i'),
            ])->values()->all();
        } else {
            $paginator = Activity::query()
                ->with(['workPlan', 'requestedBureau'])
                ->when(!$isApprover, fn ($q) => $q->where('requested_by_bureau_id', $user->bureau_id))
                ->whereNotNull('requested_by_bureau_id')
                ->when($onlyPending, fn ($q) => $q->where('approval_status', 'pending'))
                ->when($search !== '', function ($q) use ($search) {
                    $q->where(function ($sub) use ($search) {
                        $sub->where('code', 'like', "%{$search}%")
                            ->orWhere('title', 'like', "%{$search}%")
                            ->orWhereHas('workPlan', function ($wpQ) use ($search) {
                                $wpQ->where('code', 'like', "%{$search}%")
                                    ->orWhere('title', 'like', "%{$search}%");
                            });
                    });
                })
                ->orderByDesc('created_at')
                ->paginate(10)
                ->withQueryString();

            $rows = collect($paginator->items())->map(fn (Activity $item) => [
                'id' => (int) $item->id,
                'type' => 'activity',
                'code' => (string) $item->code,
                'title' => (string) $item->title,
                'description' => $item->description,
                'work_plan_code' => $item->workPlan?->code,
                'work_plan_title' => $item->workPlan?->title,
                'approval_status' => (string) $item->approval_status,
                'rejection_note' => $item->rejection_note,
                'bureau_name' => (string) ($item->requestedBureau?->name ?? '-'),
                'created_at' => $item->created_at?->format('d M Y H:i'),
            ])->values()->all();
        }

        return [
            'activeTab' => $activeTab,
            'filters' => [
                'search' => $search,
                'onlyPending' => $onlyPending,
            ],
            'isApprover' => $isApprover,
            'approvedWorkPlans' => $approvedWorkPlans,
            'suggestedWorkPlanCode' => $this->nextCode(WorkPlan::class, '1000000001'),
            'suggestedActivityCode' => $this->nextCode(Activity::class, '2000000001'),
            'requests' => [
                'data' => $rows,
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'total' => $paginator->total(),
                'from' => $paginator->firstItem(),
                'to' => $paginator->lastItem(),
            ],
        ];
    }

    /**
     * @param class-string<WorkPlan|Activity> $modelClass
     */
    public function nextCode(string $modelClass, string $fallback): string
    {
        $maxCode = $modelClass::where('approval_status', 'approved')
            ->pluck('code')
            ->filter(fn ($c) => is_numeric($c))
            ->map(fn ($c) => (int) $c)
            ->max();

        return $maxCode ? (string) ($maxCode + 1) : $fallback;
    }
}

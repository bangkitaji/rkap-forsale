<?php

namespace App\Queries\Rkap;

use App\Enums\BudgetTransferStatus;
use App\Enums\SubmissionStatus;
use App\Models\BudgetTransfer;
use App\Models\BudgetTransferItem;
use App\Models\Bureau;
use App\Models\RkapPeriod;
use App\Models\RkapSubmission;
use App\Models\RkapWorkPlan;
use App\Models\Setting;
use App\Models\User;

class BudgetTransferQuery
{
    /**
     * @param array<string, mixed> $filters
     * @return array<string, mixed>
     */
    public function listData(User $user, array $filters): array
    {
        $defaultTab = (!$user->bureau_id && !$user->department_id) ? 'outgoing' : 'incoming';
        $activeTab = in_array($filters['tab'] ?? $defaultTab, ['incoming', 'outgoing'], true)
            ? (string) ($filters['tab'] ?? $defaultTab)
            : $defaultTab;
        $search = trim((string) ($filters['search'] ?? ''));
        $filterStatus = trim((string) ($filters['status'] ?? ''));
        $filterPeriod = !empty($filters['period_id']) ? (int) $filters['period_id'] : null;

        $query = BudgetTransfer::with([
            'period',
            'sourceBureau.department',
            'targetBureau.department',
            'requester',
            'reviewer',
            'sourceDeptApprover',
            'targetDeptApprover',
        ])->latest();

        $userDeptId = $user->department_id ?: $user->bureau?->department_id;

        if ($activeTab === 'incoming') {
            if ($user->bureau_id) {
                $query->where('target_bureau_id', $user->bureau_id);
            } elseif ($userDeptId && !$user->isAdmin()) {
                $query->whereHas('targetBureau', fn ($q) => $q->where('department_id', $userDeptId));
            }
        } else {
            if ($user->bureau_id) {
                $query->where('source_bureau_id', $user->bureau_id);
            } elseif ($userDeptId && !$user->isAdmin()) {
                $query->whereHas('sourceBureau', fn ($q) => $q->where('department_id', $userDeptId));
            }
        }

        if ($filterStatus !== '') {
            if ($filterStatus === 'pending_all') {
                $query->whereIn('status', BudgetTransferStatus::pendingStatuses());
            } else {
                $query->where('status', $filterStatus);
            }
        }

        if ($filterPeriod) {
            $query->where('rkap_period_id', $filterPeriod);
        }

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('notes', 'like', "%{$search}%")
                    ->orWhereHas('sourceBureau', fn ($sub) => $sub->where('name', 'like', "%{$search}%")->orWhere('code', 'like', "%{$search}%"))
                    ->orWhereHas('targetBureau', fn ($sub) => $sub->where('name', 'like', "%{$search}%")->orWhere('code', 'like', "%{$search}%"));
            });
        }

        $paginator = $query->paginate(10)->withQueryString();

        $rows = collect($paginator->items())->map(fn (BudgetTransfer $t) => [
            'id' => (int) $t->id,
            'period_title' => (string) ($t->period?->title ?? '-'),
            'period_year' => (int) ($t->period?->year ?? 0),
            'source_bureau_id' => (int) $t->source_bureau_id,
            'source_bureau_name' => (string) ($t->sourceBureau?->name ?? '-'),
            'source_department_name' => (string) ($t->sourceBureau?->department?->name ?? '-'),
            'target_bureau_id' => (int) $t->target_bureau_id,
            'target_bureau_name' => (string) ($t->targetBureau?->name ?? '-'),
            'target_department_name' => (string) ($t->targetBureau?->department?->name ?? '-'),
            'requester_id' => (int) $t->requested_by,
            'requester_name' => (string) ($t->requester?->name ?? '-'),
            'total_amount' => (float) $t->total_amount,
            'status' => (string) $t->status,
            'status_label' => (string) $t->status_label,
            'status_color' => (string) $t->status_color,
            'is_cross_department' => (bool) $t->isCrossDepartment(),
            'can_review' => $t->canBeReviewedBy($user),
            'can_cancel' => $t->isPending() && (int) $t->requested_by === (int) $user->id,
            'notes' => $t->notes,
            'created_at' => $t->created_at?->format('d M Y H:i'),
        ])->values()->all();

        $periods = RkapPeriod::orderByDesc('year')->get(['id', 'year', 'title'])
            ->map(fn ($p) => ['id' => (int) $p->id, 'year' => (int) $p->year, 'title' => (string) $p->title])
            ->values()->all();

        return [
            'activeTab' => $activeTab,
            'filters' => [
                'search' => $search,
                'status' => $filterStatus,
                'period_id' => $filterPeriod,
            ],
            'periods' => $periods,
            'canCreate' => $user->can('rkap.transfer.create') && (bool) $user->bureau_id,
            'transfers' => [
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
     * @return array<string, mixed>
     */
    public function createData(User $user, ?int $selectedPeriodId): array
    {
        $currentYear = (int) date('Y');

        if (!$user->bureau_id || !$user->bureau) {
            return [
                'hasBureau' => false,
                'periods' => [],
                'targetBureaus' => [],
                'workPlans' => [],
                'selectedPeriodId' => null,
                'isSubmissionClosed' => Setting::get('rkap_submission_status', 'open') === 'closed',
            ];
        }

        $periods = RkapPeriod::whereIn('year', [$currentYear, $currentYear - 1])
            ->whereHas('submissions', function ($q) use ($user) {
                $q->where('bureau_id', $user->bureau_id)
                    ->where('status', SubmissionStatus::Approved->value);
            })
            ->orderByDesc('year')
            ->get();

        $userDept = $user->bureau->department;
        $targetBureaus = [];
        if ($userDept && $userDept->directorate_id) {
            $targetBureaus = Bureau::active()
                ->with('department')
                ->whereHas('department', fn ($q) => $q->where('directorate_id', $userDept->directorate_id))
                ->where('id', '!=', $user->bureau_id)
                ->orderBy('department_id')
                ->orderBy('name')
                ->get()
                ->map(fn (Bureau $b) => [
                    'id' => (int) $b->id,
                    'code' => (string) $b->code,
                    'name' => (string) $b->name,
                    'department_id' => (int) $b->department_id,
                    'department_name' => (string) ($b->department?->name ?? '-'),
                    'is_cross_department' => (int) $b->department_id !== (int) $userDept->id,
                ])
                ->values()
                ->all();
        }

        $activePeriodId = $selectedPeriodId ?: ($periods->first()?->id ? (int) $periods->first()->id : null);
        $workPlans = [];

        if ($activePeriodId) {
            $submission = RkapSubmission::where('rkap_period_id', $activePeriodId)
                ->where('bureau_id', $user->bureau_id)
                ->where('status', SubmissionStatus::Approved->value)
                ->first();

            if ($submission) {
                $rps = RkapWorkPlan::where('rkap_submission_id', $submission->id)
                    ->with(['workPlan', 'budgetItems'])
                    ->get();

                $biIds = $rps->flatMap(fn ($wp) => $wp->budgetItems->pluck('id'))->all();
                $pendingBiIds = empty($biIds) ? [] : BudgetTransferItem::whereIn('rkap_budget_item_id', $biIds)
                    ->whereHas('transfer', fn ($q) => $q->whereIn('status', BudgetTransferStatus::pendingStatuses()))
                    ->pluck('rkap_budget_item_id')
                    ->map(fn ($id) => (int) $id)
                    ->all();

                foreach ($rps as $wp) {
                    $wpLocked = $wp->isLockedForTransfer();
                    $workPlans[] = [
                        'id' => (int) $wp->id,
                        'program_code' => (string) ($wp->workPlan?->code ?? $wp->program_code ?? '-'),
                        'program_name' => (string) ($wp->program_name ?? '-'),
                        'is_locked' => $wpLocked,
                        'budget_items' => $wp->budgetItems->map(fn ($bi) => [
                            'id' => (int) $bi->id,
                            'account_code' => (string) ($bi->account_code ?? '-'),
                            'description' => (string) ($bi->description ?? '-'),
                            'total_price' => (float) $bi->total_price,
                            'is_pending' => $wpLocked || in_array((int) $bi->id, $pendingBiIds, true),
                        ])->values()->all(),
                    ];
                }
            }
        }

        $activePeriod = $activePeriodId ? $periods->firstWhere('id', $activePeriodId) : null;
        $isSubmissionClosed = Setting::get('rkap_submission_status', 'open') === 'closed'
            || ($activePeriod && !$activePeriod->isOpen());

        return [
            'hasBureau' => true,
            'userDepartmentId' => (int) ($userDept?->id ?? 0),
            'periods' => $periods->map(fn ($p) => [
                'id' => (int) $p->id,
                'year' => (int) $p->year,
                'title' => (string) $p->title,
                'status' => (string) $p->status,
            ])->values()->all(),
            'selectedPeriodId' => $activePeriodId,
            'targetBureaus' => $targetBureaus,
            'workPlans' => $workPlans,
            'isSubmissionClosed' => $isSubmissionClosed,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function reviewData(User $user, int $transferId): array
    {
        $transfer = BudgetTransfer::with([
            'period',
            'sourceBureau.department',
            'targetBureau.department',
            'requester',
            'reviewer',
            'sourceDeptApprover',
            'targetDeptApprover',
            'approvals.user',
            'items.workPlan.activity.coas',
            'items.workPlan.budgetItems.monthlies',
            'items.budgetItem',
        ])->findOrFail($transferId);

        $isSubmissionClosed = Setting::get('rkap_submission_status', 'open') === 'closed'
            || ($transfer->period && !$transfer->period->isOpen());

        return [
            'isSubmissionClosed' => $isSubmissionClosed,
            'canReview' => $transfer->canBeReviewedBy($user),
            'isAdmin' => $user->isAdmin(),
            'transfer' => [
                'id' => (int) $transfer->id,
                'period_title' => (string) ($transfer->period?->title ?? '-'),
                'source_bureau_name' => (string) ($transfer->sourceBureau?->name ?? '-'),
                'source_department_name' => (string) ($transfer->sourceBureau?->department?->name ?? '-'),
                'target_bureau_name' => (string) ($transfer->targetBureau?->name ?? '-'),
                'target_department_name' => (string) ($transfer->targetBureau?->department?->name ?? '-'),
                'requester_name' => (string) ($transfer->requester?->name ?? '-'),
                'total_amount' => (float) $transfer->total_amount,
                'status' => (string) $transfer->status,
                'status_label' => (string) $transfer->status_label,
                'status_color' => (string) $transfer->status_color,
                'is_cross_department' => (bool) $transfer->isCrossDepartment(),
                'notes' => $transfer->notes,
                'review_notes' => $transfer->review_notes,
                'created_at' => $transfer->created_at?->format('d M Y H:i'),
                'items' => $transfer->items->map(function ($item) {
                    $bi = $item->budgetItem;
                    $remaining = $bi ? (float) $bi->total_price : null;

                    return [
                        'id' => (int) $item->id,
                        'budget_item_id' => $bi ? (int) $bi->id : null,
                        'program_code' => (string) ($item->workPlan?->program_code ?? '-'),
                        'program_name' => (string) ($item->workPlan?->program_name ?? '-'),
                        'account_code' => (string) ($bi?->account_code ?? '-'),
                        'description' => (string) ($bi?->description ?? '-'),
                        'amount_transferred' => (float) $item->amount_transferred,
                        'remaining_source_budget' => $remaining,
                        'can_cleanup_zero' => $bi !== null && $remaining !== null && $remaining <= 0.0,
                    ];
                })->values()->all(),
                'approvals' => $transfer->approvals->map(fn ($a) => [
                    'id' => (int) $a->id,
                    'user_name' => (string) ($a->user?->name ?? '-'),
                    'role' => (string) $a->role,
                    'action' => (string) $a->action,
                    'notes' => $a->notes,
                    'created_at' => $a->created_at?->format('d M Y H:i'),
                ])->values()->all(),
            ],
        ];
    }
}

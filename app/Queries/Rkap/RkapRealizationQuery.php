<?php

namespace App\Queries\Rkap;

use App\Models\Department;
use App\Models\RkapBudgetItemRealization;
use App\Models\RkapPeriod;
use App\Models\User;
use App\Support\RkapUploadHelper;

class RkapRealizationQuery
{
    public function isAdminUser(User $user): bool
    {
        return $user->isAdmin()
            || $user->hasRole(['admin', 'administrator', 'superadmin'])
            || $user->can('rkap.closing.manage');
    }

    /**
     * @param array<string, mixed> $filters
     * @return array<string, mixed>
     */
    public function execute(User $user, array $filters): array
    {
        $currentYear = (int) date('Y');
        $periodOptions = RkapPeriod::where('status', 'finalized')
            ->where('year', $currentYear)
            ->whereHas('submissions', fn ($q) => $q->where('status', 'approved'))
            ->orderByDesc('year')
            ->orderByDesc('created_at')
            ->get();

        $periodId = !empty($filters['periodId']) ? (int) $filters['periodId'] : ($periodOptions->first()?->id ? (int) $periodOptions->first()->id : null);
        $filterMonth = !empty($filters['filterMonth']) ? (int) $filters['filterMonth'] : null;
        $filterDepartmentId = !empty($filters['filterDepartmentId']) ? (int) $filters['filterDepartmentId'] : null;
        $search = trim((string) ($filters['search'] ?? ''));

        $activePeriod = $periodId ? RkapPeriod::find($periodId) : null;
        $monthOptions = [];
        $lastClosedMonth = null;

        if ($activePeriod) {
            $uploadedMonths = RkapBudgetItemRealization::where('rkap_period_id', $activePeriod->id)
                ->distinct()
                ->pluck('month')
                ->map(fn ($m) => (int) $m)
                ->all();

            foreach (RkapUploadHelper::MONTH_NAMES as $num => $name) {
                if ($activePeriod->isMonthClosed($num)) {
                    $lastClosedMonth = $num;
                } elseif (!in_array($num, $uploadedMonths, true)) {
                    $monthOptions[] = ['month' => $num, 'name' => $name];
                }
            }
        }

        $realizationsPaginator = null;
        $departmentAccumulations = [];

        if ($activePeriod) {
            $query = RkapBudgetItemRealization::with([
                'budgetItem.workPlan.submission.bureau',
                'uploader',
            ])->where('rkap_period_id', $activePeriod->id);

            if ($filterMonth) {
                $query->where('month', $filterMonth);
            }

            if ($filterDepartmentId) {
                $query->whereHas('budgetItem.workPlan.submission.bureau', fn ($q) => $q->where('department_id', $filterDepartmentId));
            }

            if ($search !== '') {
                $query->whereHas('budgetItem', function ($biQuery) use ($search) {
                    $biQuery->where('account_code', 'like', "%{$search}%")
                        ->orWhere('description', 'like', "%{$search}%")
                        ->orWhereHas('workPlan.submission.bureau', function ($bQuery) use ($search) {
                            $bQuery->where('code', 'like', "%{$search}%")
                                ->orWhere('name', 'like', "%{$search}%");
                        });
                });
            }

            $realizationsPaginator = $query->orderBy('month')->orderByDesc('id')->paginate(15)->withQueryString();

            $departmentAccumulations = RkapBudgetItemRealization::query()
                ->join('rkap_budget_items', 'rkap_budget_item_realizations.rkap_budget_item_id', '=', 'rkap_budget_items.id')
                ->join('rkap_work_plans', 'rkap_budget_items.rkap_work_plan_id', '=', 'rkap_work_plans.id')
                ->join('rkap_submissions', 'rkap_work_plans.rkap_submission_id', '=', 'rkap_submissions.id')
                ->join('bureaus', 'rkap_submissions.bureau_id', '=', 'bureaus.id')
                ->join('departments', 'bureaus.department_id', '=', 'departments.id')
                ->where('rkap_budget_item_realizations.rkap_period_id', $activePeriod->id)
                ->when($filterMonth, fn ($q) => $q->where('rkap_budget_item_realizations.month', $filterMonth))
                ->when($search !== '', function ($q) use ($search) {
                    $q->where(function ($sub) use ($search) {
                        $sub->where('rkap_budget_items.account_code', 'like', "%{$search}%")
                            ->orWhere('rkap_budget_items.description', 'like', "%{$search}%")
                            ->orWhere('bureaus.code', 'like', "%{$search}%")
                            ->orWhere('bureaus.name', 'like', "%{$search}%")
                            ->orWhere('departments.code', 'like', "%{$search}%")
                            ->orWhere('departments.name', 'like', "%{$search}%");
                    });
                })
                ->selectRaw('departments.id, departments.code, departments.name, SUM(rkap_budget_item_realizations.amount) as total_amount')
                ->groupBy('departments.id', 'departments.code', 'departments.name')
                ->orderByDesc('total_amount')
                ->get()
                ->map(fn ($r) => [
                    'id' => (int) $r->id,
                    'code' => (string) $r->code,
                    'name' => (string) $r->name,
                    'total_amount' => (float) $r->total_amount,
                ])
                ->values()
                ->all();
        }

        $rows = $realizationsPaginator
            ? collect($realizationsPaginator->items())->map(fn (RkapBudgetItemRealization $r) => [
                'id' => (int) $r->id,
                'month' => (int) $r->month,
                'month_name' => RkapUploadHelper::monthName((int) $r->month),
                'account_code' => (string) ($r->budgetItem?->account_code ?? '-'),
                'description' => (string) ($r->budgetItem?->description ?? '-'),
                'bureau_code' => (string) ($r->budgetItem?->workPlan?->submission?->bureau?->code ?? '-'),
                'bureau_name' => (string) ($r->budgetItem?->workPlan?->submission?->bureau?->name ?? '-'),
                'amount' => (float) $r->amount,
                'uploader_name' => (string) ($r->uploader?->name ?? '-'),
                'uploaded_at' => $r->uploaded_at?->format('d M Y H:i'),
                'can_delete' => $activePeriod && $activePeriod->year === $currentYear && !$activePeriod->isMonthClosed((int) $r->month),
            ])->values()->all()
            : [];

        $departments = Department::where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'code', 'name'])
            ->map(fn ($d) => ['id' => (int) $d->id, 'code' => (string) $d->code, 'name' => (string) $d->name])
            ->values()
            ->all();

        return [
            'isAdminUser' => $this->isAdminUser($user),
            'currentYear' => $currentYear,
            'periodOptions' => $periodOptions->map(fn ($p) => [
                'id' => (int) $p->id,
                'year' => (int) $p->year,
                'title' => (string) $p->title,
            ])->values()->all(),
            'monthOptions' => $monthOptions,
            'lastClosedMonth' => $lastClosedMonth,
            'lastClosedMonthName' => $lastClosedMonth ? RkapUploadHelper::monthName($lastClosedMonth) : null,
            'departments' => $departments,
            'departmentAccumulations' => $departmentAccumulations,
            'filters' => [
                'periodId' => $periodId,
                'filterMonth' => $filterMonth,
                'filterDepartmentId' => $filterDepartmentId,
                'search' => $search,
            ],
            'realizations' => $realizationsPaginator ? [
                'data' => $rows,
                'current_page' => $realizationsPaginator->currentPage(),
                'last_page' => $realizationsPaginator->lastPage(),
                'total' => $realizationsPaginator->total(),
                'from' => $realizationsPaginator->firstItem(),
                'to' => $realizationsPaginator->lastItem(),
            ] : [
                'data' => [],
                'current_page' => 1,
                'last_page' => 1,
                'total' => 0,
                'from' => null,
                'to' => null,
            ],
        ];
    }
}

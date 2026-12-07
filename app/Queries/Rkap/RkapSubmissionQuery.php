<?php

namespace App\Queries\Rkap;

use App\Models\Activity;
use App\Models\Coa;
use App\Models\CoaCategory;
use App\Models\Department;
use App\Models\OrganizationUnit;
use App\Models\RkapPeriod;
use App\Models\RkapSubmission;
use App\Models\Satuan;
use App\Models\Setting;
use App\Models\User;
use App\Models\WorkPlan;
use App\Services\OrgTreeService;
use App\Services\RkapPreviousDataService;
use App\Support\RkapUploadHelper;
use Illuminate\Support\Facades\DB;

class RkapSubmissionQuery
{
    public function __construct(private readonly RkapPreviousDataService $previousDataService) {}

    /**
     * @param array<string, mixed> $filters
     * @return array<string, mixed>
     */
    public function listData(User $user, array $filters): array
    {
        $search = trim((string) ($filters['search'] ?? ''));
        $filterStatus = trim((string) ($filters['filterStatus'] ?? ''));
        $filterPeriod = !empty($filters['filterPeriod']) ? (int) $filters['filterPeriod'] : null;

        $query = RkapSubmission::with(['organizationUnit.level', 'currentApprovalLevel', 'bureau.department.directorate', 'period', 'creator'])
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->whereHas('organizationUnit', fn ($u) => $u->where('name', 'like', "%{$search}%")->orWhere('code', 'like', "%{$search}%"))
                        ->orWhereHas('bureau', fn ($b) => $b->where('name', 'like', "%{$search}%")->orWhere('code', 'like', "%{$search}%"))
                        ->orWhereHas('period', fn ($p) => $p->where('title', 'like', "%{$search}%"));
                });
            })
            ->when($filterStatus !== '', fn ($q) => $q->where('status', $filterStatus))
            ->when($filterPeriod, fn ($q) => $q->where('rkap_period_id', $filterPeriod));

        $this->applySubmissionScope($query, $user);
        $paginator = $query->orderByDesc('updated_at')->paginate(10)->withQueryString();
        $prevDataMap = $this->previousDataService->getBatchPreviousData($paginator);

        $statsQuery = RkapSubmission::query();
        $this->applySubmissionScope($statsQuery, $user);

        $stats = [
            'total' => (clone $statsQuery)->count(),
            'pending' => (clone $statsQuery)->whereIn('status', ['submitted', 'dept_review', 'dir_review', 'final_review', 'verifikator_approved', 'pdir_review'])->count(),
            'revision' => (clone $statsQuery)->whereIn('status', ['dept_revision', 'dir_revision', 'final_revision', 'pdir_revision'])->count(),
            'approved' => (clone $statsQuery)->where('status', 'approved')->count(),
        ];

        $periods = RkapPeriod::orderByDesc('year')->get();
        $activePeriods = RkapPeriod::active()->orderByDesc('year')->get();

        $userUnit = $user->resolvedOrganizationUnit();
        $canSubmitByLevel = $userUnit && $userUnit->level?->can_submit_rkap;

        $submittedPeriodIds = [];
        $previousSubmissions = [];
        $bureauSubmissions = [];
        if ($userUnit || $user->bureau_id) {
            $bSubs = RkapSubmission::with('period')
                ->where(function ($q) use ($user, $userUnit) {
                    if ($userUnit) {
                        $q->where('organization_unit_id', $userUnit->id);
                        if ($user->bureau_id) {
                            $q->orWhere('bureau_id', $user->bureau_id);
                        }
                    } else {
                        $q->where('bureau_id', $user->bureau_id);
                    }
                })
                ->orderByDesc('updated_at')
                ->get();

            $submittedPeriodIds = $bSubs->pluck('rkap_period_id')->map(fn ($id) => (int) $id)->unique()->values()->all();
            foreach ($bSubs as $sub) {
                $bureauSubmissions[(int) $sub->rkap_period_id] = [
                    'id' => (int) $sub->id,
                    'status' => (string) $sub->status,
                    'status_label' => (string) $sub->status_label,
                ];
            }
            $previousSubmissions = $bSubs->map(fn ($s) => [
                'id' => (int) $s->id,
                'rkap_period_id' => (int) $s->rkap_period_id,
                'period_title' => (string) ($s->period?->title ?? '-'),
                'period_year' => (int) ($s->period?->year ?? 0),
                'total_budget' => (float) $s->total_budget,
                'status_label' => (string) $s->status_label,
            ])->values()->all();
        }

        $rows = collect($paginator->items())->map(function (RkapSubmission $sub) use ($user, $prevDataMap) {
            $prev = $prevDataMap[$sub->id] ?? null;
            $unit = $sub->resolvedUnit();
            $chain = array_values(OrgTreeService::chainForUnit($unit));

            return [
                'id' => (int) $sub->id,
                'rkap_period_id' => (int) $sub->rkap_period_id,
                'period_title' => (string) ($sub->period?->title ?? '-'),
                'period_year' => (int) ($sub->period?->year ?? 0),
                'unit_code' => (string) ($unit?->code ?? $sub->bureau?->code ?? '-'),
                'unit_name' => (string) ($unit?->name ?? $sub->bureau?->name ?? '-'),
                'unit_chain' => $chain,
                'bureau_code' => (string) ($sub->bureau?->code ?? $unit?->code ?? '-'),
                'bureau_name' => (string) ($sub->bureau?->name ?? $unit?->name ?? '-'),
                'department_name' => (string) ($sub->bureau?->department?->name ?? ($chain[1]['name'] ?? '-')),
                'directorate_name' => (string) ($sub->bureau?->department?->directorate?->name ?? ($chain[0]['name'] ?? '-')),
                'creator_name' => (string) ($sub->creator?->name ?? '-'),
                'status' => (string) $sub->status,
                'status_label' => (string) $sub->status_label,
                'status_color' => (string) $sub->status_color,
                'current_version' => (int) ($sub->current_version ?? 1),
                'total_budget' => (float) $sub->total_budget,
                'prev_total_budget' => $prev ? (float) ($prev['total_budget'] ?? 0) : null,
                'prev_period_title' => $prev['period_title'] ?? null,
                'can_edit' => $sub->canBeEditedBy($user),
                'can_review' => $sub->canBeReviewedBy($user),
                'updated_at' => $sub->updated_at?->format('d M Y H:i'),
            ];
        })->values()->all();

        return [
            'filters' => [
                'search' => $search,
                'filterStatus' => $filterStatus,
                'filterPeriod' => $filterPeriod,
            ],
            'stats' => $stats,
            'periods' => $periods->map(fn ($p) => [
                'id' => (int) $p->id,
                'year' => (int) $p->year,
                'title' => (string) $p->title,
                'status' => (string) $p->status,
            ])->values()->all(),
            'activePeriods' => $activePeriods->map(fn ($p) => [
                'id' => (int) $p->id,
                'year' => (int) $p->year,
                'title' => (string) $p->title,
                'submission_end' => $p->submission_end?->format('d M Y'),
            ])->values()->all(),
            'submittedPeriodIds' => $submittedPeriodIds,
            'bureauSubmissions' => $bureauSubmissions,
            'previousSubmissions' => $previousSubmissions,
            'canCreate' => $user->can('rkap.create') && ((bool) $user->bureau_id || (bool) $canSubmitByLevel),
            'submissions' => [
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
    public function formData(User $user, ?int $periodId, ?int $submissionId): array
    {
        $submission = null;
        $period = null;
        $workPlansPayload = [];
        $notes = '';

        $isKepalaBiro = $user->isKepalaBiro();
        $mappedCoaIdsByActivity = DB::table('activity_coa')
            ->get(['activity_id', 'coa_id'])
            ->groupBy('activity_id')
            ->map(fn ($items) => $items->pluck('coa_id')->map(fn ($id) => (int) $id)->values()->all())
            ->all();

        if ($submissionId) {
            $submission = RkapSubmission::findOrFail($submissionId);
            if (!$submission->canBeEditedBy($user)) {
                abort(403, __('Anda tidak memiliki akses untuk mengedit pengajuan ini.'));
            }
            $periodId = (int) $submission->rkap_period_id;
            $period = $submission->period;

            $submission->load([
                'workPlans.activityFiles',
                'workPlans.budgetItems.monthlies',
                'workPlans.budgetItems.cashOuts',
                'workPlans.budgetItems.realizations' => fn ($q) => $q->where('rkap_period_id', $periodId),
                'approvals.user',
            ]);
            $notes = (string) ($submission->notes ?? '');

            $accountCodes = $submission->workPlans->flatMap(fn ($wp) => $wp->budgetItems->pluck('account_code'))->filter()->unique()->all();
            $coaMap = Coa::with(['coaGroup', 'cashflowGroup', 'differenceGroups'])->whereIn('code', $accountCodes)->get()->keyBy('code');

            foreach ($submission->workPlans->groupBy('work_plan_id') as $wpId => $rkapWorkPlans) {
                $activities = [];
                foreach ($rkapWorkPlans as $wp) {
                    $mappedForAct = $wp->activity_id ? ($mappedCoaIdsByActivity[(int) $wp->activity_id] ?? []) : [];
                    $activities[] = [
                        'id' => (int) $wp->id,
                        '_uid' => 'act_' . $wp->id,
                        'activity_id' => $wp->activity_id ? (int) $wp->activity_id : null,
                        'is_transfer_locked' => $wp->isLockedForTransfer(),
                        'description' => (string) ($wp->description ?? ''),
                        'output_target' => (string) ($wp->output_target ?? ''),
                        'unit' => (string) ($wp->unit ?? ''),
                        'quantity' => (int) $wp->quantity,
                        'sort_order' => (int) $wp->sort_order,
                        'approval_status' => (string) ($wp->approval_status ?? 'pending'),
                        'revision_notes' => (string) ($wp->revision_notes ?? ''),
                        'is_past_period_payment' => (bool) ($wp->is_past_period_payment ?? false),
                        'past_period_id' => $wp->past_period_id ? (int) $wp->past_period_id : null,
                        'uploaded_files' => $wp->activityFiles->map(fn ($f) => [
                            'id' => (int) $f->id,
                            'file_name' => (string) $f->file_name,
                            'original_name' => (string) $f->original_name,
                            'file_path' => (string) $f->file_path,
                            'file_type' => (string) $f->file_type,
                            'file_size' => (int) $f->file_size,
                        ])->values()->all(),
                        'files_to_delete' => [],
                        'budget_items' => $wp->budgetItems->map(function ($bi) use ($coaMap, $isKepalaBiro, $mappedForAct) {
                            $coa = $coaMap->get($bi->account_code);
                            $coaId = $coa ? (int) $coa->id : null;
                            $locked = $isKepalaBiro && $coaId !== null && in_array($coaId, $mappedForAct, true);

                            return [
                                'id' => (int) $bi->id,
                                'coa_id' => $coaId,
                                'is_coa_locked' => $locked,
                                'locked_coa_id' => $locked ? $coaId : null,
                                'account_code' => (string) ($bi->account_code ?? ''),
                                'description' => (string) ($bi->description ?? ''),
                                'coa_group_name' => (string) ($coa?->coaGroup?->name ?? ''),
                                'cashflow_group_name' => (string) ($coa?->cashflowGroup?->name ?? ''),
                                'cashflow_group_code' => (string) ($coa?->cashflowGroup?->code ?? ''),
                                'difference_group_name' => ($coa && $coa->differenceGroups->isNotEmpty()) ? $coa->differenceGroups->pluck('name')->implode(', ') : '',
                                'difference_group_id' => $bi->difference_group_id ? (int) $bi->difference_group_id : (($coa && $coa->differenceGroups->count() === 1) ? (int) $coa->differenceGroups->first()->id : null),
                                'unit' => (string) ($bi->unit ?? ''),
                                'quantity' => (float) $bi->quantity,
                                'unit_2' => (string) ($bi->unit_2 ?? ''),
                                'quantity_2' => $bi->quantity_2 !== null ? (float) $bi->quantity_2 : null,
                                'unit_price' => (float) $bi->unit_price,
                                'remarks' => (string) ($bi->remarks ?? ''),
                                'monthly_distribution' => $bi->monthlies->pluck('amount', 'month')->map(fn ($v) => (float) $v)->all(),
                                'distribution_months' => $bi->monthlies->pluck('month')->map(fn ($m) => (int) $m)->values()->all(),
                                'cash_out_distribution' => $bi->cashOuts->pluck('amount', 'month')->map(fn ($v) => (float) $v)->all(),
                                'cash_out_months' => $bi->cashOuts->pluck('month')->map(fn ($m) => (int) $m)->values()->all(),
                                'realization_distribution' => $bi->realizations->pluck('amount', 'month')->map(fn ($v) => (float) $v)->all(),
                                'realization_months' => $bi->realizations->pluck('month')->map(fn ($m) => (int) $m)->values()->all(),
                                'flow_direction' => (string) ($bi->flow_direction ?? 'OUT'),
                                'is_gain' => (bool) ($bi->is_gain ?? true),
                            ];
                        })->values()->all(),
                    ];
                }

                $workPlansPayload[] = [
                    'work_plan_id' => $wpId ? (int) $wpId : null,
                    '_uid' => 'wp_' . $wpId,
                    'activities' => $activities,
                ];
            }
        } elseif ($periodId) {
            $userUnit = $user->resolvedOrganizationUnit();
            if (!$user->bureau_id && (!$userUnit || !$userUnit->level?->can_submit_rkap)) {
                abort(403, __('Unit organisasi Anda tidak memiliki hak untuk membuat pengajuan RKAP.'));
            }
            $period = RkapPeriod::findOrFail($periodId);
        }

        if (empty($workPlansPayload)) {
            $workPlansPayload[] = [
                'work_plan_id' => null,
                '_uid' => uniqid('wp_new_', true),
                'activities' => [
                    [
                        'id' => null,
                        '_uid' => uniqid('act_new_', true),
                        'activity_id' => null,
                        'is_transfer_locked' => false,
                        'description' => '',
                        'output_target' => '',
                        'unit' => '',
                        'quantity' => 1,
                        'sort_order' => 0,
                        'approval_status' => 'pending',
                        'revision_notes' => '',
                        'is_past_period_payment' => false,
                        'past_period_id' => null,
                        'uploaded_files' => [],
                        'files_to_delete' => [],
                        'budget_items' => [
                            [
                                'id' => null,
                                'coa_id' => null,
                                'is_coa_locked' => false,
                                'locked_coa_id' => null,
                                'account_code' => '',
                                'description' => '',
                                'coa_group_name' => '',
                                'cashflow_group_name' => '',
                                'cashflow_group_code' => '',
                                'difference_group_name' => '',
                                'difference_group_id' => null,
                                'unit' => '',
                                'quantity' => 1,
                                'unit_2' => '',
                                'quantity_2' => null,
                                'unit_price' => 0,
                                'remarks' => '',
                                'monthly_distribution' => [],
                                'distribution_months' => [],
                                'cash_out_distribution' => [],
                                'cash_out_months' => [],
                                'realization_distribution' => [],
                                'realization_months' => [],
                                'flow_direction' => 'OUT',
                                'is_gain' => true,
                            ],
                        ],
                    ],
                ],
            ];
        }

        $workPlanOptions = WorkPlan::where('approval_status', 'approved')
            ->with(['activities' => fn ($q) => $q->where('approval_status', 'approved')->orderBy('code')->with(['coas:id'])])
            ->orderBy('code')
            ->get()
            ->map(fn (WorkPlan $wp) => [
                'id' => (int) $wp->id,
                'code' => (string) $wp->code,
                'title' => (string) $wp->title,
                'activities' => $wp->activities->map(fn (Activity $act) => [
                    'id' => (int) $act->id,
                    'work_plan_id' => (int) $act->work_plan_id,
                    'code' => (string) $act->code,
                    'title' => (string) $act->title,
                    'mapped_coa_ids' => $act->coas->pluck('id')->map(fn ($id) => (int) $id)->values()->all(),
                ])->values()->all(),
            ])
            ->values()
            ->all();

        $coaOptions = Coa::with(['coaGroup', 'cashflowGroup', 'differenceGroups', 'coaCategory'])
            ->orderBy('code')
            ->get()
            ->map(fn (Coa $c) => [
                'id' => (int) $c->id,
                'code' => (string) $c->code,
                'title' => (string) $c->title,
                'coa_group_name' => (string) ($c->coaGroup?->name ?? ''),
                'cashflow_group_name' => (string) ($c->cashflowGroup?->name ?? ''),
                'cashflow_group_code' => (string) ($c->cashflowGroup?->code ?? ''),
                'difference_groups' => $c->differenceGroups->map(fn ($dg) => ['id' => (int) $dg->id, 'name' => (string) $dg->name])->values()->all(),
                'is_revenue' => $c->isRevenue(),
                'is_past' => str_starts_with((string) $c->code, '2'),
                'is_forex' => (bool) ($c->is_gain_loss || Coa::isForexAccount($c->code)),
            ])
            ->values()
            ->all();

        $satuanOptions = Satuan::orderBy('name')->get(['id', 'name'])
            ->map(fn ($s) => ['id' => (int) $s->id, 'name' => (string) $s->name])
            ->values()->all();

        $pastPeriods = $period
            ? RkapPeriod::where('year', '<', $period->year)->orderByDesc('year')->limit(5)->get(['id', 'year', 'title'])
                ->map(fn ($p) => ['id' => (int) $p->id, 'year' => (int) $p->year, 'title' => (string) $p->title])->values()->all()
            : [];

        $prevData = [];
        if ($user->bureau_id && $period) {
            $prevSubmission = $this->previousDataService->getPreviousApprovedSubmission((int) $user->bureau_id, (int) $period->year);
            $prevData = $this->previousDataService->buildPreviousMap($prevSubmission);
        }

        $isSubmissionClosed = Setting::get('rkap_submission_status', 'open') === 'closed'
            || ($period && !$period->isOpen());

        return [
            'submissionId' => $submission ? (int) $submission->id : null,
            'periodId' => $period ? (int) $period->id : null,
            'period' => $period ? [
                'id' => (int) $period->id,
                'title' => (string) $period->title,
                'year' => (int) $period->year,
                'status' => (string) $period->status,
            ] : null,
            'submissionStatus' => $submission?->status ?? 'draft',
            'submissionStatusLabel' => $submission?->status_label ?? 'Draf',
            'notes' => $notes,
            'workPlans' => $workPlansPayload,
            'workPlanOptions' => $workPlanOptions,
            'coaOptions' => $coaOptions,
            'satuanOptions' => $satuanOptions,
            'pastPeriods' => $pastPeriods,
            'monthLabels' => RkapUploadHelper::MONTH_SHORT,
            'prevData' => $prevData,
            'isKepalaBiroUser' => $isKepalaBiro,
            'isSubmissionClosed' => $isSubmissionClosed,
            'approvals' => $submission ? $submission->approvals->map(fn ($a) => [
                'id' => (int) $a->id,
                'user_name' => (string) ($a->user?->name ?? '-'),
                'stage' => (string) ($a->stage ?? ''),
                'action' => (string) $a->action,
                'comments' => $a->comments,
                'created_at' => $a->created_at?->format('d M Y H:i'),
            ])->values()->all() : [],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function reviewData(User $user, int $submissionId, bool $fullApprovalMode): array
    {
        $submission = RkapSubmission::with([
            'bureau.department.directorate',
            'period',
            'creator',
            'workPlans.activityFiles',
            'workPlans.budgetItems.monthlies',
            'workPlans.budgetItems.cashOuts',
            'workPlans.budgetItems.coa.coaGroup',
            'workPlans.budgetItems.coa.cashflowGroup',
            'workPlans.budgetItems.coa.differenceGroups',
            'versions.creator',
            'approvals.user',
            'comments' => fn ($q) => $q->topLevel()->with(['user', 'replies.user']),
        ])->findOrFail($submissionId);

        if ($fullApprovalMode) {
            $accessibleUnits = $user->accessibleUnitIds();
            $isAuthorized = $accessibleUnits === null
                || ($submission->organization_unit_id && in_array((int) $submission->organization_unit_id, $accessibleUnits, true))
                || ($user->bureau_id && (int) $user->bureau_id === (int) $submission->bureau_id)
                || ($user->department_id && (int) $user->department_id === (int) $submission->bureau?->department_id)
                || ($user->directorate_id && (int) $user->directorate_id === (int) $submission->bureau?->department?->directorate_id);

            if (!$isAuthorized) {
                abort(403, __('Anda tidak memiliki akses untuk melihat pengajuan ini.'));
            }
        }

        $submission->calculateTotalBudget();

        $currentYear = (int) ($submission->period?->year ?? 0);
        $prevSubmission = $this->previousDataService->getPreviousApprovedSubmission(
            (int) $submission->bureau_id,
            $currentYear,
            (int) $submission->id
        );
        $prevData = $this->previousDataService->buildPreviousMap($prevSubmission);

        $isSubmissionClosed = Setting::get('rkap_submission_status', 'open') === 'closed'
            || ($submission->period && !$submission->period->isOpen());

        $presidentStatus = $this->presidentApprovalStatus($submission);
        $canApprove = $submission->canBeReviewedBy($user);
        if ($fullApprovalMode && ($user->isPresidentDirector() || $user->isDirekturFinance()) && $submission->status === 'pdir_review') {
            $canApprove = $canApprove && $presidentStatus['is_ready'];
        }

        $payload = [
            'isSubmissionClosed' => $isSubmissionClosed,
            'canApprove' => $canApprove,
            'canEditAsVerifikator' => $fullApprovalMode && $user->isVerifikator() && $submission->canBeReviewedBy($user) && !$isSubmissionClosed,
            'presidentApprovalStatus' => $presidentStatus,
            'prevData' => $prevData,
            'submission' => [
                'id' => (int) $submission->id,
                'rkap_period_id' => (int) $submission->rkap_period_id,
                'period_title' => (string) ($submission->period?->title ?? '-'),
                'period_year' => $currentYear,
                'bureau_name' => (string) ($submission->bureau?->name ?? '-'),
                'department_name' => (string) ($submission->bureau?->department?->name ?? '-'),
                'directorate_name' => (string) ($submission->bureau?->department?->directorate?->name ?? '-'),
                'creator_name' => (string) ($submission->creator?->name ?? '-'),
                'status' => (string) $submission->status,
                'status_label' => (string) $submission->status_label,
                'status_color' => (string) $submission->status_color,
                'current_version' => (int) ($submission->current_version ?? 1),
                'total_budget' => (float) $submission->total_budget,
                'notes' => $submission->notes,
                'work_plans' => $submission->workPlans->map(fn ($wp) => [
                    'id' => (int) $wp->id,
                    'work_plan_id' => $wp->work_plan_id ? (int) $wp->work_plan_id : null,
                    'activity_id' => $wp->activity_id ? (int) $wp->activity_id : null,
                    'program_code' => (string) ($wp->program_code ?? '-'),
                    'program_name' => (string) ($wp->program_name ?? '-'),
                    'description' => $wp->description,
                    'output_target' => $wp->output_target,
                    'unit' => $wp->unit,
                    'quantity' => (int) $wp->quantity,
                    'total_budget' => (float) $wp->total_budget,
                    'approval_status' => (string) ($wp->approval_status ?? 'pending'),
                    'revision_notes' => (string) ($wp->revision_notes ?? ''),
                    'added_by_verifier' => (bool) ($wp->added_by_verifier ?? false),
                    'activity_files' => $wp->activityFiles->map(fn ($f) => [
                        'id' => (int) $f->id,
                        'original_name' => (string) $f->original_name,
                        'file_size' => (int) $f->file_size,
                    ])->values()->all(),
                    'budget_items' => $wp->budgetItems->map(fn ($bi) => [
                        'id' => (int) $bi->id,
                        'account_code' => (string) ($bi->account_code ?? ''),
                        'description' => (string) ($bi->description ?? ''),
                        'coa_group_name' => (string) ($bi->coa?->coaGroup?->name ?? ''),
                        'cashflow_group_name' => (string) ($bi->coa?->cashflowGroup?->name ?? ''),
                        'difference_group_name' => ($bi->coa && $bi->coa->differenceGroups->isNotEmpty()) ? $bi->coa->differenceGroups->pluck('name')->implode(', ') : '',
                        'unit' => (string) ($bi->unit ?? ''),
                        'quantity' => (float) $bi->quantity,
                        'unit_2' => (string) ($bi->unit_2 ?? ''),
                        'quantity_2' => $bi->quantity_2 !== null ? (float) $bi->quantity_2 : null,
                        'unit_price' => (float) $bi->unit_price,
                        'total_price' => (float) $bi->total_price,
                        'remarks' => (string) ($bi->remarks ?? ''),
                        'is_gain' => (bool) ($bi->is_gain ?? true),
                        'monthlies' => $bi->monthlies->pluck('amount', 'month')->map(fn ($v) => (float) $v)->all(),
                        'cash_outs' => $bi->cashOuts->pluck('amount', 'month')->map(fn ($v) => (float) $v)->all(),
                    ])->values()->all(),
                ])->values()->all(),
                'approvals' => $submission->approvals->map(fn ($a) => [
                    'id' => (int) $a->id,
                    'user_name' => (string) ($a->user?->name ?? '-'),
                    'role' => (string) $a->role,
                    'action' => (string) $a->action,
                    'comments' => $a->comments,
                    'created_at' => $a->created_at?->format('d M Y H:i'),
                ])->values()->all(),
                'comments' => $submission->comments->map(fn ($c) => [
                    'id' => (int) $c->id,
                    'user_name' => (string) ($c->user?->name ?? '-'),
                    'content' => (string) $c->content,
                    'version_number' => (int) $c->version_number,
                    'created_at' => $c->created_at?->format('d M Y H:i'),
                ])->values()->all(),
            ],
        ];

        if ($fullApprovalMode) {
            $payload['helicopterViewData'] = $this->helicopterViewData($submission, $prevSubmission);
            $payload['revisionChanges'] = $this->revisionChanges($submission);
            if ($user->isVerifikator()) {
                $payload['workPlanOptions'] = WorkPlan::where('approval_status', 'approved')
                    ->with(['activities' => fn ($q) => $q->where('approval_status', 'approved')->orderBy('code')])
                    ->orderBy('code')
                    ->get()
                    ->map(fn ($wp) => [
                        'id' => (int) $wp->id,
                        'code' => (string) $wp->code,
                        'title' => (string) $wp->title,
                        'activities' => $wp->activities->map(fn ($a) => [
                            'id' => (int) $a->id,
                            'code' => (string) $a->code,
                            'title' => (string) $a->title,
                            'description' => $a->description,
                        ])->values()->all(),
                    ])->values()->all();
                $payload['coaOptions'] = Coa::with(['coaGroup', 'cashflowGroup', 'differenceGroups'])
                    ->orderBy('code')
                    ->get()
                    ->map(fn ($c) => [
                        'id' => (int) $c->id,
                        'code' => (string) $c->code,
                        'title' => (string) $c->title,
                    ])->values()->all();
                $payload['satuanOptions'] = Satuan::orderBy('name')->get(['id', 'name'])
                    ->map(fn ($s) => ['id' => (int) $s->id, 'name' => (string) $s->name])->values()->all();
            }
        }

        return $payload;
    }

    /**
     * @return array<string, mixed>
     */
    public function versionHistoryData(int $submissionId, ?int $selectedVersionNumber, bool $showDiff): array
    {
        $submission = RkapSubmission::with([
            'bureau.department.directorate',
            'period',
            'versions.creator',
            'approvals.user',
        ])->findOrFail($submissionId);

        $selectedVersionNum = $selectedVersionNumber ?: (int) $submission->current_version;
        $selectedVersion = $submission->versions->firstWhere('version_number', $selectedVersionNum);
        $prevVersion = $submission->versions->firstWhere('version_number', $selectedVersionNum - 1);

        $diff = [];
        if ($showDiff && $selectedVersion && $prevVersion && is_array($prevVersion->snapshot_data) && is_array($selectedVersion->snapshot_data)) {
            $diff = $this->computeVersionDiff($prevVersion->snapshot_data, $selectedVersion->snapshot_data);
        }

        return [
            'submission' => [
                'id' => (int) $submission->id,
                'period_title' => (string) ($submission->period?->title ?? '-'),
                'bureau_name' => (string) ($submission->bureau?->name ?? '-'),
                'department_name' => (string) ($submission->bureau?->department?->name ?? '-'),
                'current_version' => (int) $submission->current_version,
                'status_label' => (string) $submission->status_label,
            ],
            'versions' => $submission->versions->sortByDesc('version_number')->map(fn ($v) => [
                'id' => (int) $v->id,
                'version_number' => (int) $v->version_number,
                'change_type' => (string) $v->change_type,
                'change_reason' => $v->change_reason,
                'creator_name' => (string) ($v->creator?->name ?? '-'),
                'total_budget' => (float) ($v->total_budget ?? 0),
                'created_at' => $v->created_at?->format('d M Y H:i'),
                'snapshot_data' => $v->snapshot_data ?? [],
            ])->values()->all(),
            'selectedVersionNumber' => $selectedVersionNum,
            'hasPreviousVersion' => $prevVersion !== null,
            'showDiff' => $showDiff && $prevVersion !== null,
            'diff' => $diff,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function compilationData(User $user, ?int $filterPeriodId): array
    {
        $periods = RkapPeriod::orderByDesc('year')->get();
        if (!$filterPeriodId) {
            $filterPeriodId = RkapPeriod::active()->orderByDesc('year')->value('id')
                ?? $periods->first()?->id;
        }

        $query = RkapSubmission::with(['bureau.department.directorate', 'period'])
            ->when($filterPeriodId, fn ($q) => $q->where('rkap_period_id', $filterPeriodId));

        if ($user->can('rkap.compilation.all')) {
            // Unrestricted
        } elseif ($user->can('rkap.compilation.dir')) {
            $query->whereHas('bureau.department', fn ($d) => $d->where('directorate_id', $user->directorate_id));
        } elseif ($user->can('rkap.compilation.dept')) {
            $deptId = $user->department_id ?: $user->bureau?->department_id;
            $query->whereHas('bureau', fn ($b) => $b->where('department_id', $deptId));
        } else {
            $query->whereRaw('1 = 0');
        }

        $submissions = $query->orderBy('bureau_id')->get();
        $prevDataMap = [
            'submissions' => [],
            'departments' => [],
            'directorates' => [],
            'grand_total' => ['budget' => 0.0, 'realization' => 0.0, 'projection' => 0.0, 'period_title' => null],
        ];

        foreach ($submissions as $sub) {
            $year = (int) ($sub->period?->year ?? 0);
            $prevSubmission = $this->previousDataService->getPreviousApprovedSubmission((int) $sub->bureau_id, $year, (int) $sub->id);
            if ($prevSubmission) {
                $totalReal = 0.0;
                $totalProj = 0.0;
                foreach ($prevSubmission->workPlans as $wp) {
                    foreach ($wp->budgetItems as $bi) {
                        $totalReal += (float) $bi->realizations->sum('amount');
                        $totalProj += (float) $bi->projection;
                    }
                }
                $prevDataMap['submissions'][$sub->id] = [
                    'period_title' => (string) $prevSubmission->period->title,
                    'budget' => (float) $prevSubmission->total_budget,
                    'realization' => $totalReal,
                    'projection' => $totalProj,
                ];

                $deptKey = $sub->bureau?->department?->name ?? 'Lainnya';
                $prevDataMap['departments'][$deptKey] ??= ['budget' => 0.0, 'realization' => 0.0, 'projection' => 0.0, 'period_title' => (string) $prevSubmission->period->title];
                $prevDataMap['departments'][$deptKey]['budget'] += (float) $prevSubmission->total_budget;
                $prevDataMap['departments'][$deptKey]['realization'] += $totalReal;
                $prevDataMap['departments'][$deptKey]['projection'] += $totalProj;

                $dirKey = $sub->bureau?->department?->directorate?->name ?? 'Lainnya';
                $prevDataMap['directorates'][$dirKey] ??= ['budget' => 0.0, 'realization' => 0.0, 'projection' => 0.0, 'period_title' => (string) $prevSubmission->period->title];
                $prevDataMap['directorates'][$dirKey]['budget'] += (float) $prevSubmission->total_budget;
                $prevDataMap['directorates'][$dirKey]['realization'] += $totalReal;
                $prevDataMap['directorates'][$dirKey]['projection'] += $totalProj;

                $prevDataMap['grand_total']['budget'] += (float) $prevSubmission->total_budget;
                $prevDataMap['grand_total']['realization'] += $totalReal;
                $prevDataMap['grand_total']['projection'] += $totalProj;
                $prevDataMap['grand_total']['period_title'] ??= (string) $prevSubmission->period->title;
            }
        }

        $grouped = [];
        foreach ($submissions->groupBy(fn ($s) => $s->bureau?->department?->directorate?->name ?? 'Lainnya') as $dirName => $dirSubs) {
            $depts = [];
            foreach ($dirSubs->groupBy(fn ($s) => $s->bureau?->department?->name ?? 'Lainnya') as $deptName => $deptSubs) {
                $depts[] = [
                    'department_name' => $deptName,
                    'total_budget' => (float) $deptSubs->sum('total_budget'),
                    'submissions' => $deptSubs->map(fn (RkapSubmission $s) => [
                        'id' => (int) $s->id,
                        'bureau_code' => (string) ($s->bureau?->code ?? '-'),
                        'bureau_name' => (string) ($s->bureau?->name ?? '-'),
                        'status' => (string) $s->status,
                        'status_label' => (string) $s->status_label,
                        'status_color' => (string) $s->status_color,
                        'total_budget' => (float) $s->total_budget,
                    ])->values()->all(),
                ];
            }
            $grouped[] = [
                'directorate_name' => $dirName,
                'total_budget' => (float) $dirSubs->sum('total_budget'),
                'departments' => $depts,
            ];
        }

        return [
            'filterPeriod' => $filterPeriodId,
            'periods' => $periods->map(fn ($p) => [
                'id' => (int) $p->id,
                'year' => (int) $p->year,
                'title' => (string) $p->title,
                'status' => (string) $p->status,
            ])->values()->all(),
            'grouped' => $grouped,
            'grandTotal' => (float) $submissions->sum('total_budget'),
            'bureauCount' => $submissions->pluck('bureau_id')->unique()->count(),
            'deptCount' => $submissions->pluck('bureau.department_id')->unique()->count(),
            'dirCount' => $submissions->pluck('bureau.department.directorate_id')->unique()->count(),
            'prevDataMap' => $prevDataMap,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function bulkUploadData(User $user, int $periodId): array
    {
        $period = RkapPeriod::findOrFail($periodId);
        $submission = RkapSubmission::where('rkap_period_id', $periodId)
            ->where('bureau_id', $user->bureau_id)
            ->first();

        $isSubmissionClosed = Setting::get('rkap_submission_status', 'open') === 'closed' || !$period->isOpen();

        return [
            'period' => [
                'id' => (int) $period->id,
                'year' => (int) $period->year,
                'title' => (string) $period->title,
                'status' => (string) $period->status,
            ],
            'existingDraftId' => $submission && $submission->status === 'draft' ? (int) $submission->id : null,
            'nonDraftExists' => $submission && $submission->status !== 'draft',
            'isSubmissionClosed' => $isSubmissionClosed,
        ];
    }

    private function applySubmissionScope($query, User $user): void
    {
        $accessibleUnits = $user->accessibleUnitIds();
        if ($accessibleUnits === null) {
            return;
        }

        $query->where(function ($q) use ($accessibleUnits, $user) {
            if (!empty($accessibleUnits)) {
                $q->whereIn('organization_unit_id', $accessibleUnits);
            }
            if ($user->isKepalaBiro() && $user->bureau_id) {
                $q->orWhere('bureau_id', $user->bureau_id);
            } elseif ($user->isKepalaDepartemen() && $user->department_id) {
                $q->orWhereHas('bureau', fn ($b) => $b->where('department_id', $user->department_id));
            } elseif ($user->isDireksi() && !$user->isDirekturFinance() && $user->directorate_id) {
                $q->orWhereHas('bureau.department', fn ($d) => $d->where('directorate_id', $user->directorate_id));
            } elseif (empty($accessibleUnits)) {
                $q->whereRaw('1 = 0');
            }
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function presidentApprovalStatus(RkapSubmission $submission): array
    {
        $summaryLevel = OrgTreeService::summaryLevel();
        if ($summaryLevel) {
            $summaryUnits = OrganizationUnit::active()
                ->where('organization_level_id', $summaryLevel->id)
                ->orderBy('code')
                ->get();

            $verifiedSubUnitIds = RkapSubmission::where('rkap_period_id', $submission->rkap_period_id)
                ->whereIn('status', ['pdir_review', 'approved'])
                ->whereNotNull('organization_unit_id')
                ->pluck('organization_unit_id')
                ->map(fn ($id) => (int) $id)
                ->all();

            $verifiedCount = 0;
            $pendingNames = [];
            foreach ($summaryUnits as $sUnit) {
                if (!empty(array_intersect($sUnit->subtreeIds(), $verifiedSubUnitIds))) {
                    $verifiedCount++;
                } else {
                    $pendingNames[] = $sUnit->name;
                }
            }

            return [
                'is_ready' => $verifiedCount >= $summaryUnits->count(),
                'verified_count' => $verifiedCount,
                'total_count' => $summaryUnits->count(),
                'pending_departments' => $pendingNames,
            ];
        }

        $activeDeptCount = Department::active()->count();
        $verifiedDeptIds = RkapSubmission::where('rkap_period_id', $submission->rkap_period_id)
            ->whereIn('status', ['pdir_review', 'approved'])
            ->whereHas('bureau.department', fn ($q) => $q->where('is_active', true))
            ->join('bureaus', 'rkap_submissions.bureau_id', '=', 'bureaus.id')
            ->select('bureaus.department_id')
            ->distinct()
            ->pluck('department_id')
            ->all();

        $pendingDepartments = Department::active()->whereNotIn('id', $verifiedDeptIds)->pluck('name')->all();

        return [
            'is_ready' => count($verifiedDeptIds) >= $activeDeptCount,
            'verified_count' => count($verifiedDeptIds),
            'total_count' => $activeDeptCount,
            'pending_departments' => $pendingDepartments,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function helicopterViewData(RkapSubmission $submission, ?RkapSubmission $prevSubmission): array
    {
        $submission->loadMissing(['workPlans.budgetItems.coa.coaGroup', 'workPlans.budgetItems.coa.coaCategory']);
        $currentItems = $submission->workPlans->flatMap->budgetItems;
        $prevItems = collect();
        if ($prevSubmission) {
            $prevSubmission->loadMissing(['workPlans.budgetItems.coa.coaGroup', 'workPlans.budgetItems.coa.coaCategory']);
            $prevItems = $prevSubmission->workPlans->flatMap->budgetItems;
        }

        $categoriesData = [];
        foreach (CoaCategory::orderBy('sort_order')->get() as $cat) {
            $categoriesData[$cat->id] = [
                'key' => $cat->key,
                'label' => $cat->label,
                'group' => $cat->group,
                'color' => $cat->color,
                'current_total' => 0.0,
                'prev_total' => 0.0,
                'coas' => [],
            ];
        }

        $unmappedData = [];
        $accumulate = function ($items, string $field) use (&$categoriesData, &$unmappedData) {
            foreach ($items as $item) {
                $coa = $item->coa;
                $totalPrice = (float) $item->total_price;
                $isGain = isset($item->is_gain) ? filter_var($item->is_gain, FILTER_VALIDATE_BOOLEAN) : true;
                if (Coa::isForexAccount($item->account_code) && $isGain) {
                    $totalPrice = -$totalPrice;
                }

                if ($coa && $coa->coa_category_id && isset($categoriesData[$coa->coa_category_id])) {
                    $catId = $coa->coa_category_id;
                    $categoriesData[$catId][$field] += $totalPrice;
                    $coaCode = $coa->code;
                    $categoriesData[$catId]['coas'][$coaCode] ??= [
                        'code' => $coaCode,
                        'title' => $coa->title,
                        'current_total' => 0.0,
                        'prev_total' => 0.0,
                    ];
                    $categoriesData[$catId]['coas'][$coaCode][$field] += $totalPrice;
                } else {
                    $coaCode = $item->account_code ?: 'unspecified';
                    $coaTitle = $coa ? $coa->title : ($item->description ?: 'Tanpa Kode Akun');
                    $coaGroupId = $coa ? $coa->coa_group_id : 0;
                    $coaGroupName = ($coa && $coa->coaGroup) ? $coa->coaGroup->name : 'Tanpa Grup COA';
                    $coaGroupCode = ($coa && $coa->coaGroup) ? $coa->coaGroup->code : '999';

                    $unmappedData[$coaGroupId] ??= [
                        'group_id' => $coaGroupId,
                        'group_code' => $coaGroupCode,
                        'group_name' => $coaGroupName,
                        'current_total' => 0.0,
                        'prev_total' => 0.0,
                        'coas' => [],
                    ];
                    $unmappedData[$coaGroupId][$field] += $totalPrice;
                    $unmappedData[$coaGroupId]['coas'][$coaCode] ??= [
                        'code' => $coaCode,
                        'title' => $coaTitle,
                        'current_total' => 0.0,
                        'prev_total' => 0.0,
                    ];
                    $unmappedData[$coaGroupId]['coas'][$coaCode][$field] += $totalPrice;
                }
            }
        };

        $accumulate($currentItems, 'current_total');
        $accumulate($prevItems, 'prev_total');

        foreach ($categoriesData as &$cat) {
            if (!empty($cat['coas'])) {
                ksort($cat['coas']);
                $cat['coas'] = array_values($cat['coas']);
            }
        }
        unset($cat);

        uasort($unmappedData, fn ($a, $b) => strcasecmp((string) $a['group_code'], (string) $b['group_code']));
        foreach ($unmappedData as &$grp) {
            if (!empty($grp['coas'])) {
                ksort($grp['coas']);
                $grp['coas'] = array_values($grp['coas']);
            }
        }
        unset($grp);

        return [
            'categories' => array_values($categoriesData),
            'unmappedGroups' => array_values($unmappedData),
            'prevPeriod' => $prevSubmission ? ($prevSubmission->period->title ?? '-') : null,
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function revisionChanges(RkapSubmission $submission): array
    {
        if ($submission->current_version <= 1) {
            return [];
        }

        $prevVersion = $submission->versions->firstWhere('version_number', $submission->current_version - 1);
        $prevSnapshot = $prevVersion?->snapshot_data;
        if (!is_array($prevSnapshot)) {
            return [];
        }

        $prevMap = [];
        foreach ($prevSnapshot as $wp) {
            $key = (!empty($wp['work_plan_id']) && !empty($wp['activity_id']))
                ? "{$wp['work_plan_id']}-{$wp['activity_id']}"
                : "{$wp['program_code']}-" . trim(strtolower((string) $wp['program_name']));
            $prevMap[$key] = $wp;
        }

        $changes = [];
        foreach ($submission->workPlans as $wp) {
            $key = "{$wp->work_plan_id}-{$wp->activity_id}";
            $fallbackKey = "{$wp->program_code}-" . trim(strtolower((string) $wp->program_name));
            $prevWp = $prevMap[$key] ?? ($prevMap[$fallbackKey] ?? null);

            $wpChanges = [
                'has_changes' => false,
                'activity_level_changes' => [],
                'added_items' => [],
                'removed_items' => [],
                'modified_items' => [],
            ];

            if ($prevWp) {
                if (($prevWp['description'] ?? '') !== ($wp->description ?? '')) {
                    $wpChanges['activity_level_changes'][] = ['field' => 'Deskripsi / Tujuan', 'old' => $prevWp['description'] ?? '-', 'new' => $wp->description ?? '-'];
                    $wpChanges['has_changes'] = true;
                }
                if (($prevWp['output_target'] ?? '') !== ($wp->output_target ?? '')) {
                    $wpChanges['activity_level_changes'][] = ['field' => 'Target Output', 'old' => $prevWp['output_target'] ?? '-', 'new' => $wp->output_target ?? '-'];
                    $wpChanges['has_changes'] = true;
                }

                $prevBiMap = [];
                foreach (($prevWp['budget_items'] ?? []) as $bi) {
                    $biKey = !empty($bi['id']) ? 'id:' . $bi['id'] : (!empty($bi['account_code']) ? $bi['account_code'] : 'desc:' . trim(strtolower((string) $bi['description'])));
                    $prevBiMap[$biKey][] = $bi;
                }

                foreach ($wp->budgetItems as $bi) {
                    $biKey = 'id:' . $bi->id;
                    $matchedBi = null;
                    if (!empty($prevBiMap[$biKey])) {
                        $matchedBi = array_shift($prevBiMap[$biKey]);
                    } else {
                        $fbKey = !empty($bi->account_code) ? $bi->account_code : 'desc:' . trim(strtolower((string) $bi->description));
                        if (!empty($prevBiMap[$fbKey])) {
                            $matchedBi = array_shift($prevBiMap[$fbKey]);
                        }
                    }

                    if (!$matchedBi) {
                        $wpChanges['added_items'][] = ['account_code' => $bi->account_code, 'description' => $bi->description, 'total_price' => (float) $bi->total_price];
                        $wpChanges['has_changes'] = true;
                    } elseif (
                        $matchedBi['quantity'] != $bi->quantity ||
                        $matchedBi['unit_price'] != $bi->unit_price ||
                        ($matchedBi['unit'] ?? '') != ($bi->unit ?? '') ||
                        ($matchedBi['description'] ?? '') != ($bi->description ?? '') ||
                        ($matchedBi['remarks'] ?? '') != ($bi->remarks ?? '')
                    ) {
                        $wpChanges['modified_items'][] = [
                            'account_code' => $bi->account_code,
                            'description' => $bi->description,
                            'old_total' => (float) ($matchedBi['total_price'] ?? 0),
                            'new_total' => (float) $bi->total_price,
                        ];
                        $wpChanges['has_changes'] = true;
                    }
                }

                foreach ($prevBiMap as $remItems) {
                    foreach ($remItems as $rem) {
                        $wpChanges['removed_items'][] = ['account_code' => $rem['account_code'], 'description' => $rem['description'], 'total_price' => (float) ($rem['total_price'] ?? 0)];
                        $wpChanges['has_changes'] = true;
                    }
                }
            } else {
                $wpChanges['has_changes'] = true;
                $wpChanges['activity_level_changes'][] = ['field' => 'Kegiatan Baru', 'old' => '-', 'new' => 'Ditambahkan pada revisi ini.'];
            }

            $changes[$wp->id] = $wpChanges;
        }

        return $changes;
    }

    /**
     * @param list<array<string, mixed>> $versionA
     * @param list<array<string, mixed>> $versionB
     * @return list<array<string, mixed>>
     */
    private function computeVersionDiff(array $versionA, array $versionB): array
    {
        $diff = [];
        $aByName = collect($versionA)->keyBy('program_name');
        $bByName = collect($versionB)->keyBy('program_name');

        foreach ($versionB as $bItem) {
            $aItem = $aByName->get($bItem['program_name']);
            if (!$aItem) {
                $diff[] = ['status' => 'added', 'item' => $bItem];
                continue;
            }

            $aTotal = collect($aItem['budget_items'] ?? [])->sum(fn ($bi) => (float) ($bi['quantity'] ?? 0) * (float) ($bi['unit_price'] ?? 0));
            $bTotal = collect($bItem['budget_items'] ?? [])->sum(fn ($bi) => (float) ($bi['quantity'] ?? 0) * (float) ($bi['unit_price'] ?? 0));

            if ($aTotal === $bTotal && json_encode($aItem) === json_encode($bItem)) {
                $diff[] = ['status' => 'unchanged', 'item' => $bItem];
                continue;
            }

            $biDiff = [];
            $getBiKey = fn ($bi) => !empty($bi['id']) ? 'id:' . $bi['id'] : (!empty($bi['account_code']) ? $bi['account_code'] : 'desc:' . ($bi['description'] ?? ''));

            $aUnmatched = [];
            foreach ($aItem['budget_items'] ?? [] as $aBi) {
                $aUnmatched[$getBiKey($aBi)][] = $aBi;
            }

            foreach ($bItem['budget_items'] ?? [] as $bBi) {
                $key = $getBiKey($bBi);
                if (!empty($aUnmatched[$key])) {
                    $aBi = array_shift($aUnmatched[$key]);
                    $modified = ($aBi['quantity'] != $bBi['quantity'])
                        || ($aBi['unit_price'] != $bBi['unit_price'])
                        || (($aBi['unit'] ?? '') != ($bBi['unit'] ?? ''))
                        || (($aBi['description'] ?? '') != ($bBi['description'] ?? ''))
                        || (($aBi['remarks'] ?? '') != ($bBi['remarks'] ?? ''));
                    $biDiff[] = $modified
                        ? ['status' => 'modified', 'item' => $bBi, 'old' => $aBi]
                        : ['status' => 'unchanged', 'item' => $bBi];
                } else {
                    $biDiff[] = ['status' => 'added', 'item' => $bBi];
                }
            }

            foreach ($aUnmatched as $remItems) {
                foreach ($remItems as $aBi) {
                    $biDiff[] = ['status' => 'removed', 'item' => $aBi];
                }
            }

            $diff[] = [
                'status' => 'modified',
                'item' => $bItem,
                'old' => $aItem,
                'old_total' => $aTotal,
                'new_total' => $bTotal,
                'budget_items_diff' => $biDiff,
            ];
        }

        foreach ($versionA as $aItem) {
            if (!$bByName->has($aItem['program_name'])) {
                $diff[] = ['status' => 'removed', 'item' => $aItem];
            }
        }

        return $diff;
    }
}

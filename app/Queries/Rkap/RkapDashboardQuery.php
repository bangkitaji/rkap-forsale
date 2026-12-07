<?php

namespace App\Queries\Rkap;

use App\Models\Department;
use App\Models\OrganizationUnit;
use App\Models\RkapPeriod;
use App\Models\RkapSubmission;
use App\Models\User;
use App\Services\OrgTreeService;
use Illuminate\Support\Facades\DB;

class RkapDashboardQuery
{
    /**
     * @return array<string, mixed>
     */
    public function execute(User $user): array
    {
        $activePeriod = RkapPeriod::active()->latest()->first();

        $statsQuery = RkapSubmission::query();
        $this->applyUserScope($statsQuery, $user);

        if ($activePeriod) {
            $statsQuery->where('rkap_period_id', $activePeriod->id);
        }

        $stats = [
            'total' => (clone $statsQuery)->count(),
            'draft' => (clone $statsQuery)->where('status', 'draft')->count(),
            'pending' => (clone $statsQuery)->whereIn('status', ['submitted', 'dept_review', 'dir_review', 'final_review', 'verifikator_approved', 'pdir_review'])->count(),
            'revision' => (clone $statsQuery)->whereIn('status', ['dept_revision', 'dir_revision', 'final_revision', 'pdir_revision'])->count(),
            'approved' => (clone $statsQuery)->where('status', 'approved')->count(),
            'total_budget' => (float) (clone $statsQuery)->sum('total_budget'),
        ];

        $myActions = $this->resolveMyActions($user);

        $budgetByDirectorate = [];
        if ($user->isAdmin() || $user->isVerifikator()) {
            $budgetByDirectorate = DB::table('rkap_submissions')
                ->join('bureaus', 'rkap_submissions.bureau_id', '=', 'bureaus.id')
                ->join('departments', 'bureaus.department_id', '=', 'departments.id')
                ->join('directorates', 'departments.directorate_id', '=', 'directorates.id')
                ->when($activePeriod, fn ($q) => $q->where('rkap_submissions.rkap_period_id', $activePeriod->id))
                ->selectRaw('directorates.name as directorate, SUM(rkap_submissions.total_budget) as total')
                ->groupBy('directorates.id', 'directorates.name')
                ->get()
                ->map(fn ($row) => [
                    'directorate' => (string) $row->directorate,
                    'total' => (float) $row->total,
                ])
                ->values()
                ->all();
        }

        $submissionsByStatus = [
            'verified' => [],
            'review' => [],
            'draft' => [],
        ];
        $departmentsSubmissions = [];
        $verifiedDeptCount = 0;
        $totalDeptCount = 0;
        $totalPresentation = 0.0;

        if ($user->isPresidentDirector() || $user->isDirekturFinance() || $user->isVerifikator() || $user->isAdmin()) {
            $allSubmissions = RkapSubmission::with(['bureau.department.directorate', 'period', 'creator'])
                ->when($activePeriod, fn ($q) => $q->where('rkap_period_id', $activePeriod->id))
                ->get();

            $submissionsByStatus['verified'] = $allSubmissions
                ->filter(fn ($s) => in_array($s->status, ['pdir_review', 'approved'], true))
                ->map(fn ($s) => $this->serializeSubmissionRow($s))
                ->values()
                ->all();

            $submissionsByStatus['review'] = $allSubmissions
                ->filter(fn ($s) => in_array($s->status, ['submitted', 'dept_review', 'dept_approved', 'dir_review', 'dir_approved', 'final_review'], true))
                ->map(fn ($s) => $this->serializeSubmissionRow($s))
                ->values()
                ->all();

            $submissionsByStatus['draft'] = $allSubmissions
                ->filter(fn ($s) => in_array($s->status, ['draft', 'dept_revision', 'dir_revision', 'final_revision', 'pdir_revision'], true))
                ->map(fn ($s) => $this->serializeSubmissionRow($s))
                ->values()
                ->all();

            $departments = Department::active()->with(['bureaus' => fn ($q) => $q->active()])->orderBy('code')->get();
            $totalDeptCount = $departments->count();

            $submissionsByDept = $allSubmissions->groupBy(fn ($s) => $s->bureau?->department_id);

            foreach ($departments as $dept) {
                $deptSubs = $submissionsByDept->get($dept->id, collect());
                $activeBureaus = $dept->bureaus ?? collect();
                $submittedBureauIds = $deptSubs->pluck('bureau_id')->unique()->values();
                $submittedBureausCount = $activeBureaus->whereIn('id', $submittedBureauIds)->count();
                $totalBureausCount = $activeBureaus->count();
                $presentationPercent = $totalBureausCount > 0
                    ? round(($submittedBureausCount / $totalBureausCount) * 100, 2)
                    : 0.0;
                $totalPresentation += $presentationPercent;

                $status = 'Belum Mengajukan';
                if ($deptSubs->isNotEmpty()) {
                    $statuses = $deptSubs->pluck('status')->unique();
                    if ($statuses->contains(fn ($s) => in_array($s, ['draft', 'dept_revision', 'dir_revision', 'final_revision', 'pdir_revision'], true))) {
                        $status = 'Draf / Revisi';
                    } elseif ($statuses->every(fn ($s) => in_array($s, ['pdir_review', 'approved'], true))) {
                        $status = 'Terverifikasi';
                        $verifiedDeptCount++;
                    } else {
                        $status = 'Sedang Direview';
                    }
                }

                $departmentsSubmissions[] = [
                    'department_id' => (int) $dept->id,
                    'department_code' => (string) $dept->code,
                    'department_name' => (string) $dept->name,
                    'total_budget' => (float) $deptSubs->sum('total_budget'),
                    'total_bureaus' => $totalBureausCount,
                    'submitted_bureaus' => $submittedBureausCount,
                    'presentation_percent' => $presentationPercent,
                    'status' => $status,
                ];
            }
        }

        $averagePresentation = $totalDeptCount > 0 ? round($totalPresentation / $totalDeptCount, 2) : 0.0;

        $recentQuery = RkapSubmission::with(['bureau.department', 'period'])->latest('updated_at')->limit(8);
        $this->applyUserScope($recentQuery, $user);

        return [
            'activePeriod' => $activePeriod ? [
                'id' => (int) $activePeriod->id,
                'title' => (string) $activePeriod->title,
                'year' => (int) $activePeriod->year,
                'status' => (string) $activePeriod->status,
                'submission_start' => $activePeriod->submission_start?->format('d M Y'),
                'submission_end' => $activePeriod->submission_end?->format('d M Y'),
            ] : null,
            'stats' => $stats,
            'myActions' => $myActions->map(fn ($s) => $this->serializeSubmissionRow($s))->values()->all(),
            'budgetByDirectorate' => $budgetByDirectorate,
            'recentActivity' => $recentQuery->get()->map(fn ($s) => $this->serializeSubmissionRow($s))->values()->all(),
            'submissionsByStatus' => $submissionsByStatus,
            'departmentsSubmissions' => $departmentsSubmissions,
            'verifiedDeptCount' => $verifiedDeptCount,
            'totalDeptCount' => $totalDeptCount,
            'averagePresentation' => $averagePresentation,
        ];
    }

    private function applyUserScope($query, User $user): void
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

    private function resolveMyActions(User $user)
    {
        if ($user->isKepalaDepartemen()) {
            return RkapSubmission::with(['bureau.department', 'period'])
                ->whereHas('bureau', fn ($b) => $b->where('department_id', $user->department_id))
                ->where('status', 'submitted')
                ->latest('updated_at')
                ->limit(5)
                ->get();
        }

        if ($user->isDireksi()) {
            if ($user->isDirekturFinance()) {
                return RkapSubmission::with(['bureau.department.directorate', 'period'])
                    ->where(function ($query) use ($user) {
                        $query->where(function ($q1) use ($user) {
                            $q1->where('status', 'dir_review')
                                ->whereHas('bureau.department', fn ($d) => $d->where('directorate_id', $user->directorate_id));
                        })->orWhere(function ($q2) {
                            $q2->where('status', 'pdir_review')
                                ->whereDoesntHave('approvals', function ($q) {
                                    $q->whereColumn('version_number', 'rkap_submissions.current_version')
                                        ->where('role', 'direktur_keuangan')
                                        ->where('action', 'approved');
                                });
                        });
                    })
                    ->latest('updated_at')
                    ->limit(5)
                    ->get();
            }

            return RkapSubmission::with(['bureau.department', 'period'])
                ->whereHas('bureau.department', fn ($d) => $d->where('directorate_id', $user->directorate_id))
                ->where('status', 'dir_review')
                ->latest('updated_at')
                ->limit(5)
                ->get();
        }

        if ($user->isVerifikator()) {
            return RkapSubmission::with(['bureau.department.directorate', 'period'])
                ->where('status', 'final_review')
                ->latest('updated_at')
                ->limit(5)
                ->get();
        }

        if ($user->isPresidentDirector()) {
            return RkapSubmission::with(['bureau.department.directorate', 'period'])
                ->where('status', 'pdir_review')
                ->whereDoesntHave('approvals', function ($q) {
                    $q->whereColumn('version_number', 'rkap_submissions.current_version')
                        ->where('role', 'direktur_utama')
                        ->where('action', 'approved');
                })
                ->latest('updated_at')
                ->limit(5)
                ->get();
        }

        if ($user->isKepalaBiro()) {
            return RkapSubmission::with(['bureau.department', 'period'])
                ->where('bureau_id', $user->bureau_id)
                ->whereIn('status', ['draft', 'dept_revision', 'dir_revision', 'final_revision', 'pdir_revision'])
                ->latest('updated_at')
                ->limit(5)
                ->get();
        }

        return collect();
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeSubmissionRow(RkapSubmission $s): array
    {
        return [
            'id' => (int) $s->id,
            'period_title' => (string) ($s->period?->title ?? '-'),
            'period_year' => (int) ($s->period?->year ?? 0),
            'bureau_name' => (string) ($s->bureau?->name ?? '-'),
            'bureau_code' => (string) ($s->bureau?->code ?? '-'),
            'department_name' => (string) ($s->bureau?->department?->name ?? '-'),
            'directorate_name' => (string) ($s->bureau?->department?->directorate?->name ?? '-'),
            'creator_name' => (string) ($s->creator?->name ?? '-'),
            'status' => (string) $s->status,
            'status_label' => (string) $s->status_label,
            'status_color' => (string) $s->status_color,
            'total_budget' => (float) $s->total_budget,
            'current_version' => (int) ($s->current_version ?? 1),
            'updated_at' => $s->updated_at?->format('d M Y H:i'),
        ];
    }
}

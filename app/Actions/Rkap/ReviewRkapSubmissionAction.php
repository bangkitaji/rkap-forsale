<?php

namespace App\Actions\Rkap;

use App\Models\Activity;
use App\Models\Coa;
use App\Models\Department;
use App\Models\OrganizationUnit;
use App\Models\RkapBudgetItem;
use App\Models\RkapSubmission;
use App\Models\RkapWorkPlan;
use App\Models\Setting;
use App\Models\User;
use App\Models\WorkPlan;
use App\Services\OrgTreeService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ReviewRkapSubmissionAction
{
    public function approve(User $user, RkapSubmission $submission, string $comments, bool $requireAllActivitiesApproved = false): void
    {
        if (Setting::get('rkap_submission_status', 'open') === 'closed' || ($submission->period && !$submission->period->isOpen())) {
            throw ValidationException::withMessages([
                'submission' => __('Pengisian usulan RKAP sedang ditutup atau periode tidak dalam status Open. Anda tidak dapat menyetujui usulan.'),
            ]);
        }

        if ($requireAllActivitiesApproved) {
            foreach ($submission->workPlans as $wp) {
                if (($wp->approval_status ?? 'pending') !== 'approved') {
                    throw ValidationException::withMessages([
                        'activities' => __('Gagal menyetujui: Semua kegiatan harus disetujui terlebih dahulu.'),
                    ]);
                }
            }

            if (($user->isPresidentDirector() || $user->isDirekturFinance()) && $submission->status === 'pdir_review') {
                $summaryLevel = OrgTreeService::summaryLevel();
                if ($summaryLevel) {
                    $summaryUnits = OrganizationUnit::active()->where('organization_level_id', $summaryLevel->id)->get();
                    $verifiedSubUnitIds = RkapSubmission::where('rkap_period_id', $submission->rkap_period_id)
                        ->whereIn('status', ['pdir_review', 'approved'])
                        ->whereNotNull('organization_unit_id')
                        ->pluck('organization_unit_id')
                        ->map(fn ($id) => (int) $id)
                        ->all();

                    $verifiedCount = 0;
                    foreach ($summaryUnits as $sUnit) {
                        $subtree = $sUnit->subtreeIds();
                        if (!empty(array_intersect($subtree, $verifiedSubUnitIds))) {
                            $verifiedCount++;
                        }
                    }

                    if ($verifiedCount < $summaryUnits->count()) {
                        throw ValidationException::withMessages([
                            'submission' => __('Gagal menyetujui: Belum semua :unit menyelesaikan pengajuan RKAP yang terverifikasi.', [
                                'unit' => strtolower($summaryLevel->name),
                            ]),
                        ]);
                    }
                } else {
                    $activeDeptCount = Department::active()->count();
                    $verifiedDeptCount = RkapSubmission::where('rkap_period_id', $submission->rkap_period_id)
                        ->whereIn('status', ['pdir_review', 'approved'])
                        ->whereHas('bureau.department', fn ($q) => $q->where('is_active', true))
                        ->join('bureaus', 'rkap_submissions.bureau_id', '=', 'bureaus.id')
                        ->select('bureaus.department_id')
                        ->distinct()
                        ->count('bureaus.department_id');

                    if ($verifiedDeptCount < $activeDeptCount) {
                        throw ValidationException::withMessages([
                            'submission' => __('Gagal menyetujui: Belum semua departemen menyelesaikan pengajuan RKAP yang terverifikasi.'),
                        ]);
                    }
                }
            }
        }

        // Dynamic N-level org step approval if pending
        $pendingStep = $submission->currentPendingStep();
        if ($pendingStep && $pendingStep->step_type === 'org_level' && in_array($submission->status, ['submitted', 'dir_review', 'dept_approved'], true)) {
            $submission->approveCurrentStep($user, $comments);

            return;
        }

        match (true) {
            $user->isKepalaDepartemen() => $submission->approveByDept($user, $comments),
            ($user->isDirekturFinance() && $submission->status === 'pdir_review') => $submission->approveByFinance($user, $comments),
            $user->isDireksi() => $submission->approveByDir($user, $comments),
            $user->isVerifikator() => $submission->approveFinal($user, $comments),
            $user->isPresidentDirector() => $submission->approveByPresident($user, $comments),
            default => null,
        };

        $newStatus = match ($submission->fresh()->status) {
            'dept_approved' => 'dir_review',
            'dir_approved' => 'final_review',
            'verifikator_approved' => 'pdir_review',
            default => null,
        };

        if ($newStatus) {
            $submission->update(['status' => $newStatus]);
        }
    }

    public function requestRevision(User $user, RkapSubmission $submission, string $reason, bool $requireRejectedActivities = false): void
    {
        if (Setting::get('rkap_submission_status', 'open') === 'closed' || ($submission->period && !$submission->period->isOpen())) {
            throw ValidationException::withMessages([
                'submission' => __('Pengisian usulan RKAP sedang ditutup atau periode tidak dalam status Open. Anda tidak dapat meminta revisi.'),
            ]);
        }

        if ($requireRejectedActivities) {
            $hasRejected = false;
            foreach ($submission->workPlans as $wp) {
                if (($wp->approval_status ?? 'pending') === 'rejected') {
                    $hasRejected = true;
                    if (trim((string) $wp->revision_notes) === '') {
                        throw ValidationException::withMessages([
                            'revision_notes' => __('Gagal meminta revisi: Catatan revisi wajib diisi untuk semua kegiatan yang ditolak.'),
                        ]);
                    }
                }
            }
            if (!$hasRejected) {
                throw ValidationException::withMessages([
                    'activities' => __('Gagal meminta revisi: Minimal harus ada satu kegiatan yang ditolak.'),
                ]);
            }
        }

        $pendingStep = $submission->currentPendingStep();
        if ($pendingStep && $pendingStep->step_type === 'org_level' && in_array($submission->status, ['submitted', 'dir_review', 'dept_approved'], true)) {
            $submission->requestRevisionOnCurrentStep($user, $reason);
            $submission->revise();

            return;
        }

        match (true) {
            $user->isKepalaDepartemen() => $submission->requestRevisionByDept($user, $reason),
            ($user->isDirekturFinance() && $submission->status === 'pdir_review') => $submission->requestRevisionByFinance($user, $reason),
            $user->isDireksi() => $submission->requestRevisionByDir($user, $reason),
            $user->isVerifikator() => $submission->requestRevisionByVerificator($user, $reason),
            $user->isPresidentDirector() => $submission->requestRevisionByPresident($user, $reason),
            default => null,
        };

        $submission->revise();
    }

    public function addComment(User $user, RkapSubmission $submission, string $content): void
    {
        $submission->comments()->create([
            'user_id' => $user->id,
            'version_number' => $submission->current_version,
            'content' => $content,
        ]);
    }

    public function setActivityStatus(RkapSubmission $submission, int $workPlanId, string $status, ?string $revisionNotes = null): void
    {
        $wp = RkapWorkPlan::where('rkap_submission_id', $submission->id)->findOrFail($workPlanId);
        $data = ['approval_status' => $status];
        if ($status === 'approved') {
            $data['revision_notes'] = null;
        } elseif ($revisionNotes !== null) {
            $data['revision_notes'] = $revisionNotes;
        }
        $wp->update($data);
    }

    public function setAllActivitiesStatus(RkapSubmission $submission, string $status): void
    {
        $data = ['approval_status' => $status];
        if ($status === 'approved') {
            $data['revision_notes'] = null;
        }
        $submission->workPlans()->update($data);
    }

    public function updateActivityRevisionNotes(RkapSubmission $submission, int $workPlanId, string $notes): void
    {
        $wp = RkapWorkPlan::where('rkap_submission_id', $submission->id)->findOrFail($workPlanId);
        $wp->update(['revision_notes' => $notes]);
    }

    /**
     * @param array<int|string, string> $editCoas
     * @param array<string, mixed>|null $newActivity
     */
    public function saveVerificatorEdit(User $user, RkapSubmission $submission, array $editCoas, ?array $newActivity): void
    {
        if (Setting::get('rkap_submission_status', 'open') === 'closed' || ($submission->period && !$submission->period->isOpen())) {
            throw ValidationException::withMessages(['submission' => __('Pengisian usulan RKAP sedang ditutup.')]);
        }

        if (!$user->isVerifikator() || !$submission->canBeReviewedBy($user)) {
            abort(403, __('Anda tidak memiliki wewenang untuk menyimpan perubahan.'));
        }

        DB::transaction(function () use ($submission, $editCoas, $newActivity) {
            foreach ($editCoas as $biId => $newCoaCode) {
                $bi = RkapBudgetItem::whereHas('workPlan', fn ($q) => $q->where('rkap_submission_id', $submission->id))->find($biId);
                if ($bi && $bi->account_code !== $newCoaCode) {
                    $bi->update(['account_code' => $newCoaCode]);
                }
            }

            if ($newActivity && !empty($newActivity['work_plan_id']) && !empty($newActivity['activity_id'])) {
                $exists = RkapWorkPlan::where('rkap_submission_id', $submission->id)
                    ->where('activity_id', (int) $newActivity['activity_id'])
                    ->exists();
                if ($exists) {
                    throw ValidationException::withMessages([
                        'selectedActivityId' => __('Kegiatan ini sudah ada dalam pengajuan RKAP.'),
                    ]);
                }

                $activity = Activity::findOrFail((int) $newActivity['activity_id']);
                WorkPlan::findOrFail((int) $newActivity['work_plan_id']);

                $wp = RkapWorkPlan::create([
                    'rkap_submission_id' => $submission->id,
                    'work_plan_id' => (int) $newActivity['work_plan_id'],
                    'activity_id' => $activity->id,
                    'program_code' => $activity->code,
                    'program_name' => $activity->title,
                    'description' => !empty($newActivity['description']) ? $newActivity['description'] : null,
                    'output_target' => !empty($newActivity['output_target']) ? $newActivity['output_target'] : null,
                    'unit' => $newActivity['unit'] ?? 'Paket',
                    'quantity' => (int) ($newActivity['quantity'] ?? 1),
                    'sort_order' => (RkapWorkPlan::where('rkap_submission_id', $submission->id)->max('sort_order') ?? 0) + 1,
                    'approval_status' => 'approved',
                    'added_by_verifier' => true,
                ]);

                foreach (($newActivity['budget_items'] ?? []) as $biData) {
                    $coa = Coa::findOrFail((int) $biData['coa_id']);
                    $unitPrice = (float) $biData['unit_price'];
                    $quantity = (float) $biData['quantity'];
                    $qty2 = !empty($biData['unit_2']) ? (float) ($biData['quantity_2'] ?? 1) : 1;
                    $totalPrice = $quantity * $qty2 * $unitPrice;

                    $bi = RkapBudgetItem::create([
                        'rkap_work_plan_id' => $wp->id,
                        'account_code' => $coa->code,
                        'description' => $coa->title,
                        'unit' => $biData['unit'] ?? '',
                        'quantity' => $quantity,
                        'unit_2' => !empty($biData['unit_2']) ? $biData['unit_2'] : null,
                        'quantity_2' => (!empty($biData['unit_2']) && isset($biData['quantity_2']) && $biData['quantity_2'] !== '') ? (float) $biData['quantity_2'] : null,
                        'unit_price' => $unitPrice,
                        'total_price' => $totalPrice,
                        'remarks' => !empty($biData['remarks']) ? $biData['remarks'] : null,
                    ]);

                    $monthlyAmount = (float) ($totalPrice / 12);
                    for ($m = 1; $m <= 12; $m++) {
                        $bi->monthlies()->create(['month' => $m, 'amount' => $monthlyAmount]);
                        $bi->cashOuts()->create(['month' => $m, 'amount' => $monthlyAmount]);
                    }
                }
            }

            $submission->refresh();
            $submission->calculateTotalBudget();
        });
    }

    public function deleteVerifierWorkPlan(User $user, RkapSubmission $submission, int $workPlanId): void
    {
        if (!$user->isVerifikator() || !$submission->canBeReviewedBy($user)) {
            abort(403, __('Anda tidak memiliki wewenang untuk menghapus kegiatan.'));
        }
        $wp = RkapWorkPlan::where('rkap_submission_id', $submission->id)
            ->where('added_by_verifier', true)
            ->findOrFail($workPlanId);

        DB::transaction(function () use ($submission, $wp) {
            $wp->delete();
            $submission->refresh()->calculateTotalBudget();
        });
    }

    public function deleteVerifierBudgetItem(User $user, RkapSubmission $submission, int $budgetItemId): void
    {
        if (!$user->isVerifikator() || !$submission->canBeReviewedBy($user)) {
            abort(403, __('Anda tidak memiliki wewenang untuk menghapus item anggaran.'));
        }
        $bi = RkapBudgetItem::whereHas('workPlan', function ($q) use ($submission) {
            $q->where('rkap_submission_id', $submission->id)->where('added_by_verifier', true);
        })->findOrFail($budgetItemId);

        DB::transaction(function () use ($submission, $bi) {
            $bi->delete();
            $submission->refresh()->calculateTotalBudget();
        });
    }
}

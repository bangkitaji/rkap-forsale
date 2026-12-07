<?php

namespace App\Http\Controllers\Rkap;

use App\Actions\Rkap\ReviewRkapSubmissionAction;
use App\Http\Controllers\Controller;
use App\Models\RkapSubmission;
use App\Queries\Rkap\RkapSubmissionQuery;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class RkapReviewController extends Controller
{
    public function showReview(Request $request, int $id, RkapSubmissionQuery $query): Response
    {
        $user = $request->user();
        abort_unless($user, 403);

        return Inertia::render('Rkap/SubmissionReview', $query->reviewData($user, $id, false));
    }

    public function showApprovalReview(Request $request, int $id, RkapSubmissionQuery $query): Response
    {
        $user = $request->user();
        abort_unless($user, 403);

        return Inertia::render('Rkap/ApprovalReview', $query->reviewData($user, $id, true));
    }

    public function approve(Request $request, int $id, ReviewRkapSubmissionAction $action): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user, 403);

        $submission = RkapSubmission::with(['period', 'workPlans'])->findOrFail($id);
        $requireAllActivities = $request->boolean('require_all_activities', false);

        $action->approve($user, $submission, (string) $request->input('reviewComments', ''), $requireAllActivities);

        return redirect()->back()->with('success', __('RKAP berhasil disetujui.'));
    }

    public function requestRevision(Request $request, int $id, ReviewRkapSubmissionAction $action): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user, 403);

        $validated = $request->validate([
            'revisionReason' => 'required|string|min:10',
            'require_rejected_activities' => 'nullable|boolean',
        ]);

        $submission = RkapSubmission::with(['period', 'workPlans'])->findOrFail($id);
        $action->requestRevision(
            $user,
            $submission,
            $validated['revisionReason'],
            (bool) ($validated['require_rejected_activities'] ?? false)
        );

        return redirect()->back()->with('success', __('RKAP berhasil ditolak dan dikembalikan untuk revisi.'));
    }

    public function addComment(Request $request, int $id, ReviewRkapSubmissionAction $action): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user, 403);

        $validated = $request->validate([
            'newComment' => 'required|string|min:3',
        ]);

        $submission = RkapSubmission::findOrFail($id);
        $action->addComment($user, $submission, $validated['newComment']);

        return redirect()->back()->with('success', __('Komentar berhasil ditambahkan.'));
    }

    public function setActivityStatus(Request $request, int $id, int $workPlanId, ReviewRkapSubmissionAction $action): RedirectResponse
    {
        $validated = $request->validate([
            'approval_status' => 'required|in:pending,approved,rejected',
            'revision_notes' => 'nullable|string',
        ]);

        $submission = RkapSubmission::findOrFail($id);
        $action->setActivityStatus($submission, $workPlanId, $validated['approval_status'], $validated['revision_notes'] ?? null);

        return redirect()->back();
    }

    public function bulkActivityStatus(Request $request, int $id, ReviewRkapSubmissionAction $action): RedirectResponse
    {
        $validated = $request->validate([
            'approval_status' => 'required|in:approved,rejected',
        ]);

        $submission = RkapSubmission::findOrFail($id);
        $action->setAllActivitiesStatus($submission, $validated['approval_status']);

        $msg = $validated['approval_status'] === 'approved'
            ? __('Semua kegiatan berhasil ditandai Disetujui.')
            : __('Semua kegiatan berhasil ditandai Ditolak. Silakan berikan catatan revisi.');

        return redirect()->back()->with('success', $msg);
    }

    public function saveVerificatorEdit(Request $request, int $id, ReviewRkapSubmissionAction $action): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user, 403);

        $submission = RkapSubmission::with('period')->findOrFail($id);
        $editCoas = $request->input('editCoas', []);
        $newActivity = $request->input('newActivity');

        if ($newActivity && (!empty($newActivity['work_plan_id']) || !empty($newActivity['activity_id']))) {
            $request->validate([
                'newActivity.work_plan_id' => 'required|exists:work_plans,id',
                'newActivity.activity_id' => 'required|exists:activities,id',
                'newActivity.quantity' => 'required|integer|min:1',
                'newActivity.unit' => 'required|string',
                'newActivity.budget_items' => 'required|array|min:1',
                'newActivity.budget_items.*.coa_id' => 'required|exists:coas,id',
                'newActivity.budget_items.*.quantity' => 'required|numeric|gt:0',
                'newActivity.budget_items.*.quantity_2' => 'nullable|numeric|gt:0',
                'newActivity.budget_items.*.unit' => 'required|string',
                'newActivity.budget_items.*.unit_price' => 'required|numeric|min:0',
            ]);
        }

        $action->saveVerificatorEdit($user, $submission, is_array($editCoas) ? $editCoas : [], is_array($newActivity) ? $newActivity : null);

        return redirect()->back()->with('success', __('Perubahan berhasil disimpan.'));
    }

    public function deleteWorkPlan(Request $request, int $id, int $workPlanId, ReviewRkapSubmissionAction $action): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user, 403);

        $submission = RkapSubmission::findOrFail($id);
        $action->deleteVerifierWorkPlan($user, $submission, $workPlanId);

        return redirect()->back()->with('success', __('Program/Kegiatan berhasil dihapus.'));
    }

    public function deleteBudgetItem(Request $request, int $id, int $budgetItemId, ReviewRkapSubmissionAction $action): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user, 403);

        $submission = RkapSubmission::findOrFail($id);
        $action->deleteVerifierBudgetItem($user, $submission, $budgetItemId);

        return redirect()->back()->with('success', __('Detail item anggaran berhasil dihapus.'));
    }

    public function versionHistory(Request $request, int $id, RkapSubmissionQuery $query): Response
    {
        $selectedVersion = $request->query('version') ? (int) $request->query('version') : null;
        $showDiff = $request->boolean('diff', false);

        return Inertia::render('Rkap/VersionHistory', $query->versionHistoryData($id, $selectedVersion, $showDiff));
    }
}

<?php

namespace App\Http\Controllers\Rkap;

use App\Actions\Rkap\SaveRkapSubmissionAction;
use App\Exports\RkapSubmissionExport;
use App\Http\Controllers\Controller;
use App\Models\RkapSubmission;
use App\Queries\Rkap\RkapSubmissionQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Maatwebsite\Excel\Facades\Excel;

class RkapSubmissionController extends Controller
{
    public function index(Request $request, RkapSubmissionQuery $query): Response
    {
        $user = $request->user();
        abort_unless($user, 403);

        return Inertia::render('Rkap/SubmissionList', $query->listData($user, $request->only([
            'search',
            'filterStatus',
            'filterPeriod',
            'page',
        ])));
    }

    public function create(Request $request, int $periodId, RkapSubmissionQuery $query): Response|RedirectResponse
    {
        $user = $request->user();
        abort_unless($user, 403);

        $userUnit = $user->resolvedOrganizationUnit();
        $canSubmitByLevel = $userUnit && $userUnit->level?->can_submit_rkap;

        if (!$user->bureau_id && !$canSubmitByLevel) {
            abort(403, __('Unit organisasi Anda tidak memiliki hak untuk membuat pengajuan RKAP.'));
        }

        $exists = RkapSubmission::where('rkap_period_id', $periodId)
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
            ->exists();

        if ($exists) {
            return redirect()->route('rkap-submissions')
                ->with('error', __('Unit Anda sudah membuat pengajuan RKAP untuk periode ini.'));
        }

        return Inertia::render('Rkap/SubmissionForm', $query->formData($user, $periodId, null));
    }

    public function edit(Request $request, int $id, RkapSubmissionQuery $query): Response
    {
        $user = $request->user();
        abort_unless($user, 403);

        return Inertia::render('Rkap/SubmissionForm', $query->formData($user, null, $id));
    }

    public function saveDraft(Request $request, SaveRkapSubmissionAction $action): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user, 403);

        $validated = $this->validateSubmissionRequest($request);
        $submission = $action->execute($user, $validated, false);

        return redirect()->route('rkap-submissions-edit', ['id' => $submission->id])
            ->with('success', __('Draf RKAP berhasil disimpan.'));
    }

    public function submitForReview(Request $request, SaveRkapSubmissionAction $action): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user, 403);

        $validated = $this->validateSubmissionRequest($request);
        $action->execute($user, $validated, true);

        return redirect()->route('rkap-submissions')
            ->with('success', __('RKAP berhasil diajukan untuk peninjauan (review).'));
    }

    public function uploadFile(Request $request, SaveRkapSubmissionAction $action): JsonResponse
    {
        $request->validate([
            'referenceFile' => 'required|file|mimes:doc,docx,xls,xlsx,pdf,zip,jpg,jpeg,png,gif,svg|max:5120',
        ]);

        return response()->json([
            'file' => $action->storeReferenceFile($request->file('referenceFile')),
        ]);
    }

    public function duplicate(Request $request, SaveRkapSubmissionAction $action): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user, 403);

        $validated = $request->validate([
            'source_submission_id' => 'required|integer|exists:rkap_submissions,id',
            'destination_period_id' => 'required|integer|exists:rkap_periods,id',
        ]);

        $newSubmission = $action->duplicate(
            $user,
            (int) $validated['source_submission_id'],
            (int) $validated['destination_period_id']
        );

        return redirect()->route('rkap-submissions-edit', ['id' => $newSubmission->id])
            ->with('success', __('Pengajuan berhasil diduplikasi ke periode baru.'));
    }

    public function exportExcel(Request $request, int $id)
    {
        $user = $request->user();
        abort_unless($user, 403);

        $query = RkapSubmission::query()->where('id', $id);
        $accessibleUnitIds = $user->accessibleUnitIds();
        if ($accessibleUnitIds !== null) {
            $query->where(function ($q) use ($accessibleUnitIds, $user) {
                $q->whereIn('organization_unit_id', $accessibleUnitIds);
                if ($user->isKepalaBiro() && $user->bureau_id) {
                    $q->orWhere('bureau_id', $user->bureau_id);
                } elseif ($user->isKepalaDepartemen() && $user->department_id) {
                    $q->orWhereHas('bureau', fn ($b) => $b->where('department_id', $user->department_id));
                } elseif ($user->isDireksi() && !$user->isDirekturFinance() && $user->directorate_id) {
                    $q->orWhereHas('bureau.department', fn ($d) => $d->where('directorate_id', $user->directorate_id));
                }
            });
        }

        $submission = $query->first();
        if (!$submission) {
            return redirect()->back()->with('error', __('Pengajuan tidak ditemukan atau Anda tidak memiliki akses.'));
        }

        $filename = 'rkap-export-' . ($submission->period->year ?? date('Y')) . '-submission-' . $submission->id . '.xlsx';

        return Excel::download(new RkapSubmissionExport($submission), $filename);
    }

    public function bulkUpload(Request $request, int $periodId, RkapSubmissionQuery $query): Response|RedirectResponse
    {
        $user = $request->user();
        if (!$user || !$user->can('rkap.create') || !$user->bureau_id) {
            abort(403, __('Anda tidak memiliki akses untuk halaman ini.'));
        }

        $data = $query->bulkUploadData($user, $periodId);
        if ($data['nonDraftExists']) {
            return redirect()->route('rkap-submissions')
                ->with('error', __('Biro Anda sudah membuat pengajuan RKAP untuk periode ini dan statusnya bukan Draft.'));
        }

        return Inertia::render('Rkap/BulkUpload', $data);
    }

    public function bulkUploadParse(Request $request, int $periodId, SaveRkapSubmissionAction $action): JsonResponse
    {
        $user = $request->user();
        abort_unless($user && $user->can('rkap.create') && $user->bureau_id, 403);

        $request->validate([
            'file' => 'required|file|mimes:xlsx,xls|max:2048',
        ], [
            'file.required' => __('File Excel wajib diupload.'),
            'file.mimes' => __('File harus berformat .xlsx atau .xls.'),
            'file.max' => __('Ukuran file maksimal 2 MB.'),
        ]);

        return response()->json($action->parseBulkUpload($user, $periodId, $request->file('file')));
    }

    public function bulkUploadSave(Request $request, int $periodId, SaveRkapSubmissionAction $action): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user && $user->can('rkap.create') && $user->bureau_id, 403);

        $validated = $request->validate([
            'rows' => 'required|array|min:1',
        ]);

        $summary = $action->saveBulkAsDraft($user, $periodId, $validated['rows']);

        return redirect()->route('rkap-submissions-edit', ['id' => $summary['submission_id']])
            ->with('success', __('Upload massal berhasil! :count item anggaran telah disimpan sebagai draft.', ['count' => $summary['total_rows']]));
    }

    /**
     * @return array<string, mixed>
     */
    private function validateSubmissionRequest(Request $request): array
    {
        return $request->validate([
            'submission_id' => 'nullable|integer|exists:rkap_submissions,id',
            'period_id' => 'required|integer|exists:rkap_periods,id',
            'notes' => 'nullable|string',
            'workPlans' => 'required|array|min:1',
            'workPlans.*.work_plan_id' => 'required|integer|exists:work_plans,id',
            'workPlans.*.activities' => 'required|array|min:1',
            'workPlans.*.activities.*.activity_id' => 'nullable|integer|exists:activities,id',
            'workPlans.*.activities.*.quantity' => 'required|integer|min:1',
            'workPlans.*.activities.*.budget_items' => 'required|array|min:1',
            'workPlans.*.activities.*.budget_items.*.coa_id' => 'required|integer|exists:coas,id',
            'workPlans.*.activities.*.budget_items.*.quantity' => 'required|numeric|gt:0',
            'workPlans.*.activities.*.budget_items.*.unit_2' => 'nullable|string',
            'workPlans.*.activities.*.budget_items.*.quantity_2' => 'nullable|numeric|gt:0',
            'workPlans.*.activities.*.budget_items.*.unit_price' => 'required|numeric|min:0',
            'workPlans.*.activities.*.budget_items.*.flow_direction' => 'required|in:IN,OUT',
            'workPlans.*.activities.*.budget_items.*.is_gain' => 'nullable|boolean',
        ]);
    }
}

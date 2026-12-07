<?php

namespace App\Http\Controllers\Rkap;

use App\Actions\Rkap\RkapAdminActions;
use App\Http\Controllers\Controller;
use App\Queries\Rkap\RkapRequestsQuery;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class RkapRequestController extends Controller
{
    public function index(Request $request, RkapRequestsQuery $query): Response
    {
        $user = $request->user();
        abort_unless($user, 403);

        return Inertia::render('Rkap/Requests', $query->execute($user, $request->only([
            'activeTab',
            'search',
            'onlyPending',
            'page',
        ])));
    }

    public function store(Request $request, RkapAdminActions $actions): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user, 403);

        $requestType = $request->input('requestType') === 'activity' ? 'activity' : 'work_plan';

        if ($requestType === 'work_plan') {
            $validated = $request->validate([
                'wpTitle' => 'required|string|max:255',
            ], [
                'wpTitle.required' => 'Nama Program Kerja wajib diisi.',
            ]);
            $actions->submitMasterRequest($user, 'work_plan', $validated);
            $msg = __('Usulan Program Kerja berhasil diajukan.');
        } else {
            $validated = $request->validate([
                'actWorkPlanId' => 'required|integer|exists:work_plans,id',
                'actTitle' => 'required|string|max:255',
                'actDescription' => 'nullable|string',
            ], [
                'actWorkPlanId.required' => 'Program Kerja harus dipilih.',
                'actTitle.required' => 'Nama Kegiatan wajib diisi.',
            ]);
            $actions->submitMasterRequest($user, 'activity', $validated);
            $msg = __('Usulan Kegiatan berhasil diajukan.');
        }

        return redirect()->route('rkap-requests', ['activeTab' => $requestType])->with('success', $msg);
    }

    public function approve(Request $request, RkapAdminActions $actions): RedirectResponse
    {
        abort_unless($request->user()?->can('masterdata.request.approve'), 403);

        $type = $request->input('type') === 'activity' ? 'activity' : 'work_plan';
        $uniqueTable = $type === 'work_plan' ? 'work_plans' : 'activities';

        $validated = $request->validate([
            'id' => 'required|integer',
            'approvalCode' => "required|string|max:255|unique:{$uniqueTable},code",
        ]);

        $msg = $actions->approveMasterRequest($type, (int) $validated['id'], $validated['approvalCode']);

        return redirect()->route('rkap-requests', ['activeTab' => $type])->with('success', $msg);
    }

    public function reject(Request $request, RkapAdminActions $actions): RedirectResponse
    {
        abort_unless($request->user()?->can('masterdata.request.approve'), 403);

        $type = $request->input('type') === 'activity' ? 'activity' : 'work_plan';

        $validated = $request->validate([
            'id' => 'required|integer',
            'rejectionNote' => 'required|string|min:5|max:1000',
        ]);

        $msg = $actions->rejectMasterRequest($type, (int) $validated['id'], $validated['rejectionNote']);

        return redirect()->route('rkap-requests', ['activeTab' => $type])->with('success', $msg);
    }
}

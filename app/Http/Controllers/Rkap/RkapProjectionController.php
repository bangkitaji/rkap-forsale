<?php

namespace App\Http\Controllers\Rkap;

use App\Actions\Rkap\ProjectionActions;
use App\Exports\RkapProjectionsExport;
use App\Http\Controllers\Controller;
use App\Models\RkapPeriod;
use App\Queries\Rkap\RkapProjectionQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Maatwebsite\Excel\Facades\Excel;

class RkapProjectionController extends Controller
{
    public function index(Request $request, RkapProjectionQuery $query): Response
    {
        $user = $request->user();
        abort_unless($user && $user->can('rkap.projection.view'), 403, __('Anda tidak memiliki akses untuk halaman ini.'));

        return Inertia::render('Rkap/Projections', $query->indexData($user, $request->only([
            'activeTab',
            'directorateId',
            'departmentId',
            'bureauId',
            'unitFilters',
            'filterStatus',
        ])));
    }

    public function save(Request $request, int $budgetItemId, ProjectionActions $actions): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user && $user->can('rkap.projection.input'), 403, __('Anda tidak memiliki akses untuk mengedit proyeksi.'));

        $validated = $request->validate([
            'input_mode' => 'required|in:monthly,yearly',
            'yearly_projection' => 'nullable|numeric',
            'monthly_projections' => 'nullable|array',
            'monthly_projections.*' => 'nullable|numeric',
            'monthly_cash_outs' => 'nullable|array',
            'monthly_cash_outs.*' => 'nullable|numeric',
            'notes' => 'nullable|string|max:1000',
        ]);

        $actions->saveItemProjection($user, $budgetItemId, $validated);

        return redirect()->back()->with('success', __('Proyeksi RKAP berhasil disimpan.'));
    }

    public function history(Request $request, int $budgetItemId, RkapProjectionQuery $query): Response
    {
        $user = $request->user();
        abort_unless($user && $user->can('rkap.projection.view'), 403);

        return Inertia::render('Rkap/ProjectionHistory', $query->historyData($budgetItemId));
    }

    public function upload(Request $request, RkapProjectionQuery $query): Response
    {
        $user = $request->user();
        if (
            !$user || !$user->can('rkap.projection.input') ||
            (!$user->hasRole('admin') && !$user->hasRole('verifikator'))
        ) {
            abort(403, __('Anda tidak memiliki akses untuk halaman ini.'));
        }

        return Inertia::render('Rkap/ProjectionUpload', $query->uploadData());
    }

    public function import(Request $request, ProjectionActions $actions): JsonResponse
    {
        $user = $request->user();
        if (
            !$user || !$user->can('rkap.projection.input') ||
            (!$user->hasRole('admin') && !$user->hasRole('verifikator'))
        ) {
            abort(403, __('Anda tidak memiliki akses untuk halaman ini.'));
        }

        $validated = $request->validate([
            'periodId' => 'required|integer|exists:rkap_periods,id',
            'file' => 'required|file|mimes:csv,txt,xlsx,xls|max:10240',
        ]);

        return response()->json($actions->bulkImport($user, (int) $validated['periodId'], $request->file('file')));
    }

    public function exportExcel(Request $request)
    {
        $user = $request->user();
        abort_unless($user && $user->can('rkap.projection.view'), 403, __('Anda tidak memiliki akses untuk mengekspor data ini.'));

        $currentYear = (int) date('Y');
        $activePeriod = RkapPeriod::where('year', $currentYear)->where('status', 'finalized')->first();
        $filterStatus = is_array($request->query('filterStatus'))
            ? $request->query('filterStatus')
            : ($request->query('filterStatus') ? explode(',', (string) $request->query('filterStatus')) : []);

        $filename = 'rkap-monitoring-proyeksi-' . ($activePeriod?->year ?? $currentYear) . '-' . date('YmdHis') . '.xlsx';

        return Excel::download(
            new RkapProjectionsExport(
                $activePeriod?->id,
                $request->query('directorateId') ? (int) $request->query('directorateId') : null,
                $request->query('departmentId') ? (int) $request->query('departmentId') : null,
                $request->query('bureauId') ? (int) $request->query('bureauId') : null,
                $filterStatus
            ),
            $filename
        );
    }
}

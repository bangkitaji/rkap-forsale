<?php

namespace App\Http\Controllers\Rkap;

use App\Actions\Rkap\RealizationActions;
use App\Exports\RkapRealizationsExport;
use App\Http\Controllers\Controller;
use App\Models\RkapPeriod;
use App\Queries\Rkap\RkapRealizationQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Maatwebsite\Excel\Facades\Excel;

class RkapRealizationController extends Controller
{
    public function index(Request $request, RkapRealizationQuery $query): Response
    {
        $user = $request->user();
        if (!$user || (!$user->can('rkap.realization.upload') && !$query->isAdminUser($user))) {
            abort(403, __('Anda tidak memiliki akses untuk halaman ini.'));
        }

        return Inertia::render('Rkap/RealizationUpload', $query->execute($user, $request->only([
            'periodId',
            'filterMonth',
            'filterDepartmentId',
            'search',
            'page',
        ])));
    }

    public function import(Request $request, RealizationActions $actions, RkapRealizationQuery $query): JsonResponse
    {
        $user = $request->user();
        abort_unless($user && ($user->can('rkap.realization.upload') || $query->isAdminUser($user)), 403);

        $validated = $request->validate([
            'periodId' => 'required|integer|exists:rkap_periods,id',
            'month' => 'required|integer|between:1,12',
            'file' => 'required|file|mimes:csv,txt,xlsx,xls|max:10240',
        ]);

        return response()->json($actions->importMonthly(
            $user,
            (int) $validated['periodId'],
            (int) $validated['month'],
            $request->file('file')
        ));
    }

    public function massUpdate(Request $request, RealizationActions $actions, RkapRealizationQuery $query): JsonResponse
    {
        $user = $request->user();
        if (!$user || !$query->isAdminUser($user)) {
            abort(403, __('Fitur ini hanya tersedia untuk Administrator.'));
        }

        $validated = $request->validate([
            'periodId' => 'required|integer|exists:rkap_periods,id',
            'file' => 'required|file|mimes:csv,txt,xlsx,xls|max:10240',
        ]);

        return response()->json($actions->massUpdate(
            $user,
            (int) $validated['periodId'],
            $request->file('file')
        ));
    }

    public function destroy(Request $request, int $id, RealizationActions $actions): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user && $user->can('rkap.realization.upload'), 403);

        $actions->deleteRealization($user, $id);

        return redirect()->back()->with('success', __('Data realisasi berhasil dihapus.'));
    }

    public function exportExcel(Request $request)
    {
        $user = $request->user();
        abort_unless($user && $user->can('rkap.realization.upload'), 403, __('Anda tidak memiliki akses untuk mengekspor data ini.'));

        $periodId = $request->query('periodId') ? (int) $request->query('periodId') : null;
        $period = $periodId ? RkapPeriod::find($periodId) : null;
        $year = $period ? $period->year : date('Y');
        $filename = 'rkap-monitoring-realisasi-' . $year . '-' . date('YmdHis') . '.xlsx';

        return Excel::download(
            new RkapRealizationsExport(
                $periodId,
                null,
                $request->query('filterDepartmentId') ? (int) $request->query('filterDepartmentId') : null,
                null,
                $request->query('search')
            ),
            $filename
        );
    }
}

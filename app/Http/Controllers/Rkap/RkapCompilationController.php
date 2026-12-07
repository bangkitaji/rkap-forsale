<?php

namespace App\Http\Controllers\Rkap;

use App\Exports\RkapCompilationExport;
use App\Http\Controllers\Controller;
use App\Models\RkapPeriod;
use App\Models\RkapSubmission;
use App\Queries\Rkap\RkapSubmissionQuery;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Maatwebsite\Excel\Facades\Excel;

class RkapCompilationController extends Controller
{
    public function index(Request $request, RkapSubmissionQuery $query): Response
    {
        $user = $request->user();
        abort_unless($user, 403);

        $filterPeriod = $request->query('filterPeriod') ? (int) $request->query('filterPeriod') : null;

        return Inertia::render('Rkap/Compilation', $query->compilationData($user, $filterPeriod));
    }

    public function exportExcel(Request $request)
    {
        $user = $request->user();
        if (
            !$user ||
            (!$user->can('rkap.compilation.dept') && !$user->can('rkap.compilation.dir') && !$user->can('rkap.compilation.all'))
        ) {
            abort(403, __('Anda tidak memiliki akses untuk mengekspor kompilasi.'));
        }

        $filterPeriod = $request->query('filterPeriod') ? (int) $request->query('filterPeriod') : null;
        $query = RkapSubmission::with(['bureau.department.directorate', 'period'])
            ->when($filterPeriod, fn ($q) => $q->where('rkap_period_id', $filterPeriod));

        if ($user->can('rkap.compilation.all')) {
            // Unrestricted
        } elseif ($user->can('rkap.compilation.dir')) {
            $query->whereHas('bureau.department', fn ($d) => $d->where('directorate_id', $user->directorate_id));
        } else {
            $deptId = $user->department_id ?: $user->bureau?->department_id;
            $query->whereHas('bureau', fn ($b) => $b->where('department_id', $deptId));
        }

        $submissions = $query->orderBy('bureau_id')->get();
        if ($submissions->isEmpty()) {
            return redirect()->back()->with('error', __('Tidak ada data kompilasi untuk diekspor.'));
        }

        $period = $filterPeriod ? RkapPeriod::find($filterPeriod) : null;
        $periodTitle = $period ? $period->title : 'all-periods';
        $filename = 'kompilasi-rkap-' . str($periodTitle)->slug() . '-' . now()->format('Ymd_His') . '.xlsx';

        return Excel::download(new RkapCompilationExport($submissions, $periodTitle), $filename);
    }
}

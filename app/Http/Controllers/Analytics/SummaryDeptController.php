<?php

namespace App\Http\Controllers\Analytics;

use App\Http\Controllers\Controller;
use App\Queries\Analytics\SummaryDeptQuery;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class SummaryDeptController extends Controller
{
    public function plCapex(Request $request, SummaryDeptQuery $query): Response
    {
        $user = $request->user();
        if (!$user || (!$user->isAdmin() && !$user->isVerifikator())) {
            abort(403, __('Anda tidak memiliki akses untuk melihat laporan ini.'));
        }

        $budgetPeriodId = $request->query('budget_period_id') ? (int) $request->query('budget_period_id') : null;
        $realizationPeriodId = $request->query('realization_period_id') ? (int) $request->query('realization_period_id') : null;
        $projectionPeriodId = $request->query('projection_period_id') ? (int) $request->query('projection_period_id') : null;
        $directorateId = $request->query('directorate_id') ? (int) $request->query('directorate_id') : null;

        return Inertia::render(
            'Analytics/SummaryDeptPlCapex',
            $query->plCapex($budgetPeriodId, $realizationPeriodId, $projectionPeriodId, $directorateId)
        );
    }

    public function cashflow(Request $request, SummaryDeptQuery $query): Response
    {
        $user = $request->user();
        if (!$user || (!$user->isAdmin() && !$user->isVerifikator())) {
            abort(403, __('Anda tidak memiliki akses untuk melihat laporan ini.'));
        }

        $periodId = $request->query('period_id') ? (int) $request->query('period_id') : null;
        $directorateId = $request->query('directorate_id') ? (int) $request->query('directorate_id') : null;
        $activeTab = (string) $request->query('active_tab', 'matrix');

        return Inertia::render(
            'Analytics/SummaryDeptCashflow',
            $query->cashflow($periodId, $directorateId, $activeTab)
        );
    }
}

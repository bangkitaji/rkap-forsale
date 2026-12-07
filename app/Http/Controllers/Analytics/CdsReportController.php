<?php

namespace App\Http\Controllers\Analytics;

use App\Http\Controllers\Controller;
use App\Queries\Analytics\CdsReportQuery;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CdsReportController extends Controller
{
    public function __invoke(Request $request, CdsReportQuery $query): Response
    {
        $user = $request->user();
        abort_unless($user, 403);

        $periodId = $request->query('period_id') ? (int) $request->query('period_id') : null;
        $month = $request->query('month') ? (int) $request->query('month') : null;

        return Inertia::render('Analytics/CdsReport', $query->execute($periodId, $month));
    }
}

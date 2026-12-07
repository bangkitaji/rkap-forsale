<?php

namespace App\Http\Controllers\Analytics;

use App\Http\Controllers\Controller;
use App\Queries\Analytics\CapexAnalyticsQuery;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CapexController extends Controller
{
    public function __invoke(Request $request, CapexAnalyticsQuery $query): Response
    {
        $user = $request->user();
        abort_unless($user, 403);

        $periodId = $request->query('period_id') ? (int) $request->query('period_id') : null;

        return Inertia::render('Analytics/Capex', $query->execute($user, $periodId));
    }
}

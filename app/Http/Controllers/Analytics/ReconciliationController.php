<?php

namespace App\Http\Controllers\Analytics;

use App\Http\Controllers\Controller;
use App\Queries\Analytics\ReconciliationAnalyticsQuery;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ReconciliationController extends Controller
{
    public function __invoke(Request $request, ReconciliationAnalyticsQuery $query): Response
    {
        $user = $request->user();
        abort_unless($user, 403);

        if ($user->isKepalaBiro()) {
            abort(403, __('Anda tidak memiliki akses untuk melihat laporan ini.'));
        }

        $periodId = $request->query('period_id') ? (int) $request->query('period_id') : null;

        return Inertia::render('Analytics/Reconciliation', $query->execute($user, $periodId));
    }
}

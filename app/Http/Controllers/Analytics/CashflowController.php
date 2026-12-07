<?php

namespace App\Http\Controllers\Analytics;

use App\Http\Controllers\Controller;
use App\Queries\Analytics\AnalyticsScope;
use App\Queries\Analytics\CashflowAnalyticsQuery;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CashflowController extends Controller
{
    public function cashflow(Request $request, CashflowAnalyticsQuery $query): Response
    {
        $user = $request->user();
        abort_unless($user, 403);

        if ($user->isKepalaBiro()) {
            abort(403, __('Anda tidak memiliki akses untuk melihat laporan ini.'));
        }

        $periodId = $request->query('period_id') ? (int) $request->query('period_id') : null;

        if ($user->isKepalaDepartemen()) {
            $periods = AnalyticsScope::resolvePeriods($periodId, false);

            return Inertia::render('Analytics/Cashflow', [
                'activePeriod' => $periods['activePeriod'],
                'finalizedPeriods' => $periods['finalizedPeriods'],
                'restricted' => true,
                'restrictedTitle' => __('Akses Dibatasi'),
                'restrictedMessage' => __('Kepala Departemen tidak memiliki hak akses untuk melihat Laporan Cash Flow.'),
                'inflowGroups' => [],
                'outflowGroups' => [],
                'cfSummary' => [
                    'inflow' => ['budget' => 0.0, 'realization' => 0.0, 'projection' => 0.0],
                    'outflow' => ['budget' => 0.0, 'realization' => 0.0, 'projection' => 0.0],
                    'net' => ['budget' => 0.0, 'realization' => 0.0, 'projection' => 0.0],
                ],
                'cfGroupsMonthly' => [
                    'inflow' => ['items' => [], 'budget_subtotal' => [], 'realization_subtotal' => [], 'projection_subtotal' => []],
                    'outflow' => ['items' => [], 'budget_subtotal' => [], 'realization_subtotal' => [], 'projection_subtotal' => []],
                ],
                'cfSummaryMonthly' => [
                    'inflow' => ['budget' => [], 'realization' => [], 'projection' => []],
                    'outflow' => ['budget' => [], 'realization' => [], 'projection' => []],
                    'net' => ['budget' => [], 'realization' => [], 'projection' => []],
                ],
            ]);
        }

        return Inertia::render('Analytics/Cashflow', $query->cashflow($user, $periodId));
    }

    public function cashflowMatrix(Request $request, CashflowAnalyticsQuery $query): Response
    {
        $user = $request->user();
        abort_unless($user, 403);

        if ($user->isKepalaBiro()) {
            abort(403, __('Anda tidak memiliki akses untuk melihat laporan ini.'));
        }

        return Inertia::render('Analytics/CashflowMatrix', $query->cashflowMatrix());
    }
}

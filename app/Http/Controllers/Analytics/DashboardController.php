<?php

namespace App\Http\Controllers\Analytics;

use App\Http\Controllers\Controller;
use App\Queries\Analytics\AnalyticsScope;
use App\Queries\Analytics\ProfitLossAnalyticsQuery;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function index(Request $request, ProfitLossAnalyticsQuery $query): Response
    {
        $user = $request->user();
        abort_unless($user, 403);

        $periodId = $request->query('period_id') ? (int) $request->query('period_id') : null;
        $data = $query->execute($user, $periodId, false);

        return Inertia::render('Analytics/Dashboard', [
            'activePeriod' => $data['activePeriod'],
            'finalizedPeriods' => $data['finalizedPeriods'],
            'stats' => $data['stats'],
            'incomeStats' => $data['income_stats'],
            'expenseStats' => $data['expense_stats'],
            'monthlyBudgetData' => $data['monthlyBudgetData'],
            'monthlyRealizationData' => $data['monthlyRealizationData'],
            'monthlyProjectionData' => $data['monthlyProjectionData'],
            'cumulativeBudget' => $data['cumulativeBudget'],
            'cumulativeRealization' => $data['cumulativeRealization'],
            'cumulativeProjection' => $data['cumulativeProjection'],
            'directorateData' => $data['directorateData'],
            'departmentData' => $data['departmentData'],
            'bureauData' => $data['bureauData'],
            'coaData' => $data['coaData'],
            'comparisonData' => $data['comparisonData'],
        ]);
    }

    public function report(Request $request, ProfitLossAnalyticsQuery $query): Response
    {
        $user = $request->user();
        abort_unless($user, 403);

        $periodId = $request->query('period_id') ? (int) $request->query('period_id') : null;

        if ($user->isKepalaDepartemen()) {
            $periods = AnalyticsScope::resolvePeriods($periodId, true);

            return Inertia::render('Analytics/ProfitLoss', [
                'activePeriod' => $periods['activePeriod'],
                'finalizedPeriods' => $periods['finalizedPeriods'],
                'restricted' => true,
                'restrictedTitle' => __('Akses Dibatasi'),
                'restrictedMessage' => __('Kepala Departemen tidak memiliki hak akses untuk melihat Laporan Laba Rugi.'),
                'plGroups' => [],
                'plSummary' => [],
                'plGroupsMonthly' => [],
                'plSummaryMonthly' => [],
            ]);
        }

        $data = $query->execute($user, $periodId, true);

        return Inertia::render('Analytics/ProfitLoss', [
            'activePeriod' => $data['activePeriod'],
            'finalizedPeriods' => $data['finalizedPeriods'],
            'plGroups' => $data['plGroups'],
            'plSummary' => $data['plSummary'],
            'plGroupsMonthly' => $data['plGroupsMonthly'],
            'plSummaryMonthly' => $data['plSummaryMonthly'],
        ]);
    }
}

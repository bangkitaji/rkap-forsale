<?php

namespace App\Http\Controllers\Rkap;

use App\Actions\Rkap\SaveTrendJustificationAction;
use App\Exports\RkapTrendExport;
use App\Exports\RkapTrendSummaryExport;
use App\Http\Controllers\Controller;
use App\Queries\Rkap\RkapTrendQuery;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Maatwebsite\Excel\Facades\Excel;

class RkapTrendController extends Controller
{
    public function index(Request $request, RkapTrendQuery $query): Response
    {
        $user = $request->user();
        abort_unless($user && $user->can('rkap.show'), 403, __('Anda tidak memiliki akses untuk halaman ini.'));

        return Inertia::render('Rkap/Trend', $query->execute($user, $request->only([
            'activeTab',
            'directorateId',
            'departmentId',
            'bureauId',
            'unitFilters',
            'search',
            'filterStatus',
            'filterSummaryStatus',
        ])));
    }

    public function saveJustification(Request $request, SaveTrendJustificationAction $action): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user && $user->can('rkap.show'), 403);

        $validated = $request->validate([
            'work_plan_id' => 'required|integer|exists:rkap_work_plans,id',
            'current_period_id' => 'required|integer|exists:rkap_periods,id',
            'proposal_period_id' => 'required|integer|exists:rkap_periods,id',
            'justification_projection' => 'nullable|string',
            'justification_proposal' => 'nullable|string',
        ]);

        $action->execute(
            $user,
            (int) $validated['work_plan_id'],
            (int) $validated['current_period_id'],
            (int) $validated['proposal_period_id'],
            (string) ($validated['justification_projection'] ?? ''),
            (string) ($validated['justification_proposal'] ?? '')
        );

        return redirect()->back()->with('success', __('Justifikasi berhasil disimpan.'));
    }

    public function exportExcel(Request $request, RkapTrendQuery $query)
    {
        $user = $request->user();
        abort_unless($user && $user->can('rkap.show'), 403, __('Anda tidak memiliki akses untuk mengekspor data ini.'));

        $data = $query->execute($user, $request->only([
            'activeTab',
            'directorateId',
            'departmentId',
            'bureauId',
            'search',
            'filterStatus',
            'filterSummaryStatus',
        ]));

        $currentTitle = $data['currentPeriod']['title'] ?? 'RKAP Berjalan';
        $proposalTitle = $data['proposalPeriod']['title'] ?? 'RKAP Usulan';

        if ($data['activeTab'] === 'summary') {
            $filename = 'Ringkasan_Progres_Justifikasi_RKAP_' . now()->format('YmdHis') . '.xlsx';

            return Excel::download(
                new RkapTrendSummaryExport($data['summaryData'], $currentTitle, $proposalTitle, $user->organization_name),
                $filename
            );
        }

        $filename = 'Trend_Justifikasi_RKAP_' . now()->format('YmdHis') . '.xlsx';

        return Excel::download(
            new RkapTrendExport($data['trendData']['items'], $data['trendData']['summary'], $currentTitle, $proposalTitle, $user->organization_name),
            $filename
        );
    }
}

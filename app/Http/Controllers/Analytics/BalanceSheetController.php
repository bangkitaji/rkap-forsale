<?php

namespace App\Http\Controllers\Analytics;

use App\Actions\Analytics\SaveOpeningBalanceAction;
use App\Http\Controllers\Controller;
use App\Queries\Analytics\BalanceSheetQuery;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class BalanceSheetController extends Controller
{
    public function show(Request $request, BalanceSheetQuery $query): Response
    {
        $periodId = $request->query('period_id') ? (int) $request->query('period_id') : null;

        return Inertia::render('Analytics/BalanceSheet', $query->execute($periodId));
    }

    public function openingBalance(Request $request, BalanceSheetQuery $query): Response
    {
        $periodId = $request->query('period_id') ? (int) $request->query('period_id') : null;

        return Inertia::render('Analytics/OpeningBalanceForm', $query->openingBalanceData($periodId));
    }

    public function saveOpeningBalance(Request $request, SaveOpeningBalanceAction $action): RedirectResponse
    {
        $validated = $request->validate([
            'periodId' => ['required', 'integer', 'exists:rkap_periods,id'],
            'openingBalances' => ['required', 'array'],
            'openingBalances.*' => ['nullable', 'numeric'],
        ]);

        $action->execute(
            (int) $validated['periodId'],
            (int) $request->user()->id,
            $validated['openingBalances']
        );

        return redirect()
            ->route('analytics-opening-balance-form', ['period_id' => $validated['periodId']])
            ->with('success', __('Saldo awal neraca berhasil disimpan.'));
    }
}

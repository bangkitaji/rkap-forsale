<?php

namespace App\Http\Controllers\Rkap;

use App\Actions\Rkap\RkapAdminActions;
use App\Http\Controllers\Controller;
use App\Queries\Rkap\RkapPeriodQuery;
use App\Services\RkapBulkDuplicationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class RkapPeriodController extends Controller
{
    public function index(RkapPeriodQuery $query): Response
    {
        return Inertia::render('Rkap/Periods', $query->periodsList());
    }

    public function store(Request $request, RkapAdminActions $actions): RedirectResponse
    {
        $validated = $request->validate([
            'id' => 'nullable|integer|exists:rkap_periods,id',
            'year' => 'required|integer|min:2000|max:2100',
            'title' => 'required|string|max:255',
            'description' => 'nullable|string',
            'status' => 'required|in:draft,open,closed,finalized',
            'submission_start' => 'nullable|date',
            'submission_end' => 'nullable|date|after_or_equal:submission_start',
        ]);

        $periodId = !empty($validated['id']) ? (int) $validated['id'] : null;
        $actions->savePeriod($validated, $periodId);

        return redirect()->route('rkap-periods')->with(
            'success',
            $periodId ? __('Periode berhasil diperbarui.') : __('Periode RKAP berhasil dibuat.')
        );
    }

    public function updateStatus(Request $request, int $id, RkapAdminActions $actions): RedirectResponse
    {
        $validated = $request->validate([
            'status' => 'required|in:draft,open,closed,finalized',
        ]);

        $actions->updatePeriodStatus($id, $validated['status']);

        $msg = match ($validated['status']) {
            'open' => __('Periode RKAP dibuka. Biro dapat mulai mengajukan RKAP.'),
            'closed' => __('Periode RKAP ditutup.'),
            'finalized' => __('Periode RKAP difinalisasi.'),
            default => __('Status periode RKAP diperbarui.'),
        };

        return redirect()->route('rkap-periods')->with('success', $msg);
    }

    public function destroy(int $id, RkapAdminActions $actions): RedirectResponse
    {
        try {
            $actions->deletePeriod($id);

            return redirect()->route('rkap-periods')->with('success', __('Periode RKAP dihapus.'));
        } catch (\Throwable) {
            return redirect()->route('rkap-periods')->with('error', __('Gagal menghapus. Periode ini sudah memiliki pengajuan.'));
        }
    }

    public function bulkDuplicate(Request $request, RkapAdminActions $actions, RkapBulkDuplicationService $service): RedirectResponse
    {
        $user = $request->user();
        if (!$user || !$user->isAdmin()) {
            return redirect()->route('rkap-periods')->with('error', __('Hanya Administrator yang dapat melakukan duplikasi massal.'));
        }

        $validated = $request->validate([
            'source_period_id' => 'required|integer|exists:rkap_periods,id',
            'target_period_id' => 'required|integer|exists:rkap_periods,id',
        ]);

        try {
            $result = $actions->bulkDuplicatePeriod(
                $user,
                (int) $validated['source_period_id'],
                (int) $validated['target_period_id'],
                $service
            );

            return redirect()->route('rkap-periods')
                ->with('success', __('Duplikasi massal berhasil dijalankan.'))
                ->with('bulkResult', $result);
        } catch (\Throwable $e) {
            return redirect()->route('rkap-periods')->with('error', $e->getMessage());
        }
    }

    public function closingIndex(Request $request, RkapPeriodQuery $query): Response
    {
        abort_unless($request->user()?->can('rkap.closing.manage'), 403);

        return Inertia::render('Rkap/ClosingPeriods', $query->closingSettings());
    }

    public function closingSave(Request $request, RkapAdminActions $actions): RedirectResponse
    {
        abort_unless($request->user()?->can('rkap.closing.manage'), 403);

        $validated = $request->validate([
            'closingDay' => 'required|integer|between:1,31',
            'allowProjectionExceedBudget' => 'boolean',
            'projectionStatus' => 'required|in:open,closed',
            'submissionStatus' => 'required|in:open,closed',
        ]);

        $actions->saveClosingSettings($validated);

        return redirect()->route('rkap-closing-periods')->with('success', __('Setting closing periode berhasil disimpan.'));
    }
}

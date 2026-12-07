<?php

namespace App\Http\Controllers\Settings;

use App\Actions\Settings\SettingsActions;
use App\Http\Controllers\Controller;
use App\Queries\Settings\SettingsQuery;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ReportConfigController extends Controller
{
    public function __construct(
        private readonly SettingsQuery $query,
        private readonly SettingsActions $actions,
    ) {}

    public function reportGroups(Request $request): Response
    {
        return Inertia::render('Settings/ReportGroups', $this->query->reportGroups(
            (string) $request->query('tab', 'groups'),
            (string) $request->query('search', ''),
            (string) $request->query('search_mapping', ''),
            (string) $request->query('filter_report_group', ''),
            (string) $request->query('search_cashflow', ''),
            (string) $request->query('filter_cashflow_report_group', ''),
        ));
    }

    public function storeReportGroup(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:50', Rule::unique('report_groups', 'code')->whereNull('deleted_at')],
            'type' => 'required|in:PL,BS,CF',
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
        ]);

        $this->actions->saveReportGroup(null, $validated);

        return back()->with('success', __('Report Group berhasil ditambahkan.'));
    }

    public function updateReportGroup(Request $request, int $id): RedirectResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:50', Rule::unique('report_groups', 'code')->ignore($id)->whereNull('deleted_at')],
            'type' => 'required|in:PL,BS,CF',
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
        ]);

        $this->actions->saveReportGroup($id, $validated);

        return back()->with('success', __('Report Group berhasil diperbarui.'));
    }

    public function destroyReportGroup(int $id): RedirectResponse
    {
        try {
            $this->actions->deleteReportGroup($id);
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', __('Report Group berhasil dihapus.'));
    }

    public function mapReportCoaGroups(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'coa_group_ids' => 'required|array|min:1',
            'coa_group_ids.*' => 'integer|exists:coa_groups,id',
            'report_group_id' => 'nullable|exists:report_groups,id',
        ]);

        $count = $this->actions->mapCoaGroupsToReportGroup(
            $validated['coa_group_ids'],
            !empty($validated['report_group_id']) ? (int) $validated['report_group_id'] : null
        );

        return back()->with('success', __('Pemetaan Report Group untuk :count COA Group berhasil diperbarui.', ['count' => $count]));
    }

    public function mapReportCashflowGroups(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'cashflow_group_ids' => 'required|array|min:1',
            'cashflow_group_ids.*' => 'integer|exists:cashflow_groups,id',
            'report_group_id' => 'nullable|exists:report_groups,id',
        ]);

        $count = $this->actions->mapCashflowGroupsToReportGroup(
            $validated['cashflow_group_ids'],
            !empty($validated['report_group_id']) ? (int) $validated['report_group_id'] : null
        );

        return back()->with('success', __('Pemetaan Report Group untuk :count Cashflow Group berhasil diperbarui.', ['count' => $count]));
    }

    public function cashflowGroups(Request $request): Response
    {
        return Inertia::render('Settings/CashflowGroups', $this->query->cashflowGroups(
            (string) $request->query('tab', 'groups'),
            (string) $request->query('search', ''),
            (string) $request->query('search_mapping', ''),
            (string) $request->query('filter_cashflow_group', ''),
        ));
    }

    public function storeCashflowGroup(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:50', Rule::unique('cashflow_groups', 'code')->whereNull('deleted_at')],
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
        ]);

        $this->actions->saveCashflowGroup(null, $validated);

        return back()->with('success', __('Group Cashflow berhasil ditambahkan.'));
    }

    public function updateCashflowGroup(Request $request, int $id): RedirectResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:50', Rule::unique('cashflow_groups', 'code')->ignore($id)->whereNull('deleted_at')],
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
        ]);

        $this->actions->saveCashflowGroup($id, $validated);

        return back()->with('success', __('Group Cashflow berhasil diperbarui.'));
    }

    public function destroyCashflowGroup(int $id): RedirectResponse
    {
        try {
            $this->actions->deleteCashflowGroup($id);
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', __('Group Cashflow berhasil dihapus.'));
    }

    public function mapCoasToCashflowGroup(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'coa_ids' => 'required|array|min:1',
            'coa_ids.*' => 'integer|exists:coas,id',
            'cashflow_group_id' => 'nullable|exists:cashflow_groups,id',
        ]);

        $count = $this->actions->mapCoasToCashflowGroup(
            $validated['coa_ids'],
            !empty($validated['cashflow_group_id']) ? (int) $validated['cashflow_group_id'] : null
        );

        return back()->with('success', __('Berhasil memperbarui pemetaan Cashflow Group untuk :count COA.', ['count' => $count]));
    }

    public function differenceGroups(Request $request): Response
    {
        return Inertia::render('Settings/DifferenceGroups', $this->query->differenceGroups(
            (string) $request->query('tab', 'groups'),
            (string) $request->query('search', ''),
            (string) $request->query('search_mapping', ''),
            (string) $request->query('filter_difference_group', ''),
        ));
    }

    public function storeDifferenceGroup(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:50', Rule::unique('difference_groups', 'code')->whereNull('deleted_at')],
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
        ]);

        $this->actions->saveDifferenceGroup(null, $validated);

        return back()->with('success', __('Group Difference berhasil ditambahkan.'));
    }

    public function updateDifferenceGroup(Request $request, int $id): RedirectResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:50', Rule::unique('difference_groups', 'code')->ignore($id)->whereNull('deleted_at')],
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
        ]);

        $this->actions->saveDifferenceGroup($id, $validated);

        return back()->with('success', __('Group Difference berhasil diperbarui.'));
    }

    public function destroyDifferenceGroup(int $id): RedirectResponse
    {
        try {
            $this->actions->deleteDifferenceGroup($id);
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', __('Group Difference berhasil dihapus.'));
    }

    public function syncCoaDifferenceGroups(Request $request, int $coaId): RedirectResponse
    {
        $validated = $request->validate([
            'difference_group_ids' => 'array',
            'difference_group_ids.*' => 'integer|exists:difference_groups,id',
        ]);

        $coa = $this->actions->syncCoaDifferenceGroups($coaId, $validated['difference_group_ids'] ?? []);

        return back()->with('success', __('Pemetaan Group Difference untuk COA :code berhasil diperbarui.', ['code' => $coa->code]));
    }

    public function bulkMapDifferenceGroups(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'coa_ids' => 'required|array|min:1',
            'coa_ids.*' => 'integer|exists:coas,id',
            'difference_group_id' => 'nullable|exists:difference_groups,id',
        ]);

        $count = $this->actions->bulkMapCoasToDifferenceGroup(
            $validated['coa_ids'],
            !empty($validated['difference_group_id']) ? (int) $validated['difference_group_id'] : null
        );

        return back()->with('success', __('Berhasil memperbarui pemetaan Group Difference untuk :count COA.', ['count' => $count]));
    }

    public function cdsGroups(Request $request): Response
    {
        return Inertia::render('Settings/CdsGroups', $this->query->cdsGroups(
            (string) $request->query('tab', 'groups'),
            (string) $request->query('search', ''),
            (string) $request->query('search_mapping', ''),
        ));
    }

    public function storeCdsGroup(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:255', Rule::unique('cds_groups', 'code')],
            'name' => 'required|string|max:255',
        ]);

        $this->actions->saveCdsGroup(null, $validated);

        return back()->with('success', __('CDS Group berhasil ditambahkan.'));
    }

    public function updateCdsGroup(Request $request, int $id): RedirectResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:255', Rule::unique('cds_groups', 'code')->ignore($id)],
            'name' => 'required|string|max:255',
        ]);

        $this->actions->saveCdsGroup($id, $validated);

        return back()->with('success', __('CDS Group berhasil diperbarui.'));
    }

    public function destroyCdsGroup(int $id): RedirectResponse
    {
        $this->actions->deleteCdsGroup($id);

        return back()->with('success', __('CDS Group berhasil dihapus.'));
    }

    public function saveCdsMapping(Request $request, int $id): RedirectResponse
    {
        $validated = $request->validate([
            'coa_group_ids' => 'array',
            'coa_group_ids.*' => 'integer|exists:coa_groups,id',
            'cashflow_group_ids' => 'array',
            'cashflow_group_ids.*' => 'integer|exists:cashflow_groups,id',
        ]);

        $cds = $this->actions->saveCdsMapping(
            $id,
            $validated['coa_group_ids'] ?? [],
            $validated['cashflow_group_ids'] ?? []
        );

        return back()->with('success', __('Pemetaan untuk :name berhasil diperbarui.', ['name' => $cds->name]));
    }
}

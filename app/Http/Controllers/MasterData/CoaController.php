<?php

namespace App\Http\Controllers\MasterData;

use App\Actions\MasterData\MasterDataActions;
use App\Http\Controllers\Controller;
use App\Queries\MasterData\MasterDataQuery;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class CoaController extends Controller
{
    public function __construct(
        private readonly MasterDataQuery $query,
        private readonly MasterDataActions $actions,
    ) {}

    public function index(Request $request): Response
    {
        return Inertia::render('MasterData/Coas', $this->query->coas(
            (string) $request->query('search', ''),
            (string) $request->query('filter_group', ''),
        ));
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:50', Rule::unique('coas', 'code')->whereNull('deleted_at')],
            'title' => 'required|string|max:255',
            'description' => 'nullable|string',
            'coa_group_id' => 'nullable|exists:coa_groups,id',
            'cf_type' => 'nullable|in:CASH IN,CASH OUT,NO CASHFLOW',
        ]);

        $this->actions->saveCoa(null, $validated);

        return back()->with('success', __('COA berhasil ditambahkan.'));
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:50', Rule::unique('coas', 'code')->ignore($id)->whereNull('deleted_at')],
            'title' => 'required|string|max:255',
            'description' => 'nullable|string',
            'coa_group_id' => 'nullable|exists:coa_groups,id',
            'cf_type' => 'nullable|in:CASH IN,CASH OUT,NO CASHFLOW',
        ]);

        $this->actions->saveCoa($id, $validated);

        return back()->with('success', __('COA berhasil diperbarui.'));
    }

    public function destroy(int $id): RedirectResponse
    {
        $this->actions->deleteCoa($id);

        return back()->with('success', __('COA berhasil dihapus.'));
    }

    public function import(Request $request): RedirectResponse
    {
        $request->validate([
            'file' => 'required|file|mimes:xlsx,xls,csv|max:5120',
        ]);

        $results = $this->actions->runExcelImport('coas', $request->file('file'));
        $message = __('Import selesai: :success berhasil, :failed gagal.', [
            'success' => $results['success'],
            'failed' => $results['failed'],
        ]);

        return back()
            ->with($results['failed'] > 0 ? 'warning' : 'success', $message)
            ->with('import_results', $results);
    }

    public function groupsIndex(Request $request): Response
    {
        return Inertia::render('MasterData/CoaGroups', $this->query->coaGroups(
            (string) $request->query('tab', 'groups'),
            (string) $request->query('search', ''),
            (string) $request->query('search_mapping', ''),
            (string) $request->query('filter_coa_group', ''),
        ));
    }

    public function storeGroup(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:50', Rule::unique('coa_groups', 'code')->whereNull('deleted_at')],
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
        ]);

        $this->actions->saveCoaGroup(null, $validated);

        return back()->with('success', __('COA Group berhasil ditambahkan.'));
    }

    public function updateGroup(Request $request, int $id): RedirectResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:50', Rule::unique('coa_groups', 'code')->ignore($id)->whereNull('deleted_at')],
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
        ]);

        $this->actions->saveCoaGroup($id, $validated);

        return back()->with('success', __('COA Group berhasil diperbarui.'));
    }

    public function destroyGroup(int $id): RedirectResponse
    {
        try {
            $this->actions->deleteCoaGroup($id);
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', __('COA Group berhasil dihapus.'));
    }

    public function mapCoasToGroup(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'coa_ids' => 'required|array|min:1',
            'coa_ids.*' => 'integer|exists:coas,id',
            'coa_group_id' => 'nullable|exists:coa_groups,id',
        ]);

        $count = $this->actions->mapCoasToGroup(
            $validated['coa_ids'],
            !empty($validated['coa_group_id']) ? (int) $validated['coa_group_id'] : null
        );

        return back()->with('success', __('Berhasil memperbarui COA Group untuk :count COA.', ['count' => $count]));
    }

    public function profitLossIndex(Request $request): Response
    {
        return Inertia::render('MasterData/CoaProfitLossMapping', $this->query->coaProfitLossMapping(
            (string) $request->query('search', ''),
            (string) $request->query('filter_coa_group', ''),
            (string) $request->query('filter_profit_loss_group', ''),
        ));
    }

    public function updateProfitLoss(Request $request, int $coaId): RedirectResponse
    {
        $validated = $request->validate([
            'coa_category_id' => 'nullable|exists:coa_categories,id',
        ]);

        $coa = $this->actions->updateCoaCategory(
            $coaId,
            !empty($validated['coa_category_id']) ? (int) $validated['coa_category_id'] : null
        );

        return back()->with('success', __('Pemetaan Laba Rugi untuk COA :code berhasil diperbarui.', ['code' => $coa->code]));
    }

    public function bulkUpdateProfitLoss(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'coa_ids' => 'required|array|min:1',
            'coa_ids.*' => 'integer|exists:coas,id',
            'target_category_id' => 'nullable|string',
        ]);

        $target = $validated['target_category_id'] ?? null;
        if ($target !== null && $target !== '' && $target !== '__reset__') {
            $request->validate(['target_category_id' => 'exists:coa_categories,id']);
        }

        $count = $this->actions->bulkUpdateCoaCategory($validated['coa_ids'], $target);

        return back()->with('success', __('Berhasil memperbarui Pemetaan Laba Rugi untuk :count COA.', ['count' => $count]));
    }
}

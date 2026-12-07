<?php

namespace App\Http\Controllers\MasterData;

use App\Actions\MasterData\MasterDataActions;
use App\Http\Controllers\Controller;
use App\Queries\MasterData\MasterDataQuery;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class WorkPlanController extends Controller
{
    public function __construct(
        private readonly MasterDataQuery $query,
        private readonly MasterDataActions $actions,
    ) {}

    public function index(Request $request): Response
    {
        $data = $this->query->workPlans((string) $request->query('search', ''));
        $data['nextCode'] = $this->actions->nextWorkPlanCode();

        return Inertia::render('MasterData/WorkPlans', $data);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless(Gate::allows('masterdata.workplan.manage'), 403);

        $validated = $request->validate([
            'code' => ['required', 'string', 'max:50', Rule::unique('work_plans', 'code')->whereNull('deleted_at')],
            'title' => 'required|string|max:255',
        ]);

        $this->actions->saveWorkPlan(null, $validated);

        return back()->with('success', __('Program Kerja berhasil ditambahkan.'));
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        abort_unless(Gate::allows('masterdata.workplan.manage'), 403);

        $validated = $request->validate([
            'code' => ['required', 'string', 'max:50', Rule::unique('work_plans', 'code')->ignore($id)->whereNull('deleted_at')],
            'title' => 'required|string|max:255',
        ]);

        $this->actions->saveWorkPlan($id, $validated);

        return back()->with('success', __('Program Kerja berhasil diperbarui.'));
    }

    public function destroy(int $id): RedirectResponse
    {
        abort_unless(Gate::allows('masterdata.workplan.manage'), 403);

        $this->actions->deleteWorkPlan($id);

        return back()->with('success', __('Program Kerja berhasil dihapus.'));
    }

    public function import(Request $request): RedirectResponse
    {
        abort_unless(Gate::allows('masterdata.workplan.manage'), 403);

        $request->validate([
            'file' => 'required|file|mimes:xlsx,xls,csv|max:5120',
        ]);

        $results = $this->actions->runExcelImport('work-plans', $request->file('file'));
        $message = __('Import selesai: :success berhasil, :failed gagal.', [
            'success' => $results['success'],
            'failed' => $results['failed'],
        ]);

        return back()
            ->with($results['failed'] > 0 ? 'warning' : 'success', $message)
            ->with('import_results', $results);
    }
}

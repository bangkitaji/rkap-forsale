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

class ActivityController extends Controller
{
    public function __construct(
        private readonly MasterDataQuery $query,
        private readonly MasterDataActions $actions,
    ) {}

    public function index(Request $request): Response
    {
        $data = $this->query->activities(
            (string) $request->query('search', ''),
            $request->boolean('only_unmapped')
        );
        $data['nextCode'] = $this->actions->nextActivityCode();

        return Inertia::render('MasterData/Activities', $data);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless(Gate::allows('masterdata.activity.manage'), 403);

        $validated = $request->validate([
            'work_plan_id' => 'required|exists:work_plans,id',
            'code' => ['nullable', 'string', 'max:50', Rule::unique('activities', 'code')->whereNull('deleted_at')],
            'title' => 'required|string|max:255',
            'description' => 'nullable|string',
        ]);

        $this->actions->saveActivity(null, $validated);

        return back()->with('success', __('Kegiatan berhasil ditambahkan.'));
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        abort_unless(Gate::allows('masterdata.activity.manage'), 403);

        $validated = $request->validate([
            'work_plan_id' => 'required|exists:work_plans,id',
            'code' => ['required', 'string', 'max:50', Rule::unique('activities', 'code')->ignore($id)->whereNull('deleted_at')],
            'title' => 'required|string|max:255',
            'description' => 'nullable|string',
        ]);

        $this->actions->saveActivity($id, $validated);

        return back()->with('success', __('Kegiatan berhasil diperbarui.'));
    }

    public function destroy(int $id): RedirectResponse
    {
        abort_unless(Gate::allows('masterdata.activity.manage'), 403);

        $this->actions->deleteActivity($id);

        return back()->with('success', __('Kegiatan berhasil dihapus.'));
    }

    public function syncCoas(Request $request, int $id): RedirectResponse
    {
        abort_unless(Gate::allows('masterdata.activity.manage'), 403);

        $validated = $request->validate([
            'coa_ids' => 'array',
            'coa_ids.*' => 'integer|exists:coas,id',
        ]);

        $this->actions->syncActivityCoas($id, $validated['coa_ids'] ?? []);

        return back()->with('success', __('Pemetaan COA untuk kegiatan berhasil diperbarui.'));
    }

    public function import(Request $request): RedirectResponse
    {
        abort_unless(Gate::allows('masterdata.activity.manage'), 403);

        $request->validate([
            'file' => 'required|file|mimes:xlsx,xls,csv|max:5120',
        ]);

        $results = $this->actions->runExcelImport('activities', $request->file('file'));
        $message = __('Import selesai: :success berhasil, :failed gagal.', [
            'success' => $results['success'],
            'failed' => $results['failed'],
        ]);

        return back()
            ->with($results['failed'] > 0 ? 'warning' : 'success', $message)
            ->with('import_results', $results);
    }

    public function mappingIndex(Request $request): Response
    {
        return Inertia::render('MasterData/ActivityCoaMapping', $this->query->activityCoaMapping(
            $request->query('activity_id') ? (int) $request->query('activity_id') : null,
            (string) $request->query('search_activity', ''),
            (string) $request->query('search_mapped', ''),
            (string) $request->query('search_unmapped', ''),
        ));
    }

    public function attachCoas(Request $request, int $id): RedirectResponse
    {
        abort_unless(Gate::allows('masterdata.activity.manage'), 403);

        $validated = $request->validate([
            'coa_ids' => 'required|array|min:1',
            'coa_ids.*' => 'integer|exists:coas,id',
        ]);

        $this->actions->attachActivityCoas($id, $validated['coa_ids']);

        return back()->with('success', __('COA berhasil ditambahkan ke kegiatan.'));
    }

    public function detachCoa(int $id, int $coaId): RedirectResponse
    {
        abort_unless(Gate::allows('masterdata.activity.manage'), 403);

        $this->actions->detachActivityCoa($id, $coaId);

        return back()->with('success', __('COA berhasil dilepas dari kegiatan.'));
    }

    public function importMapping(Request $request): RedirectResponse
    {
        abort_unless(Gate::allows('masterdata.activity.manage'), 403);

        $request->validate([
            'file' => 'required|file|mimes:xlsx,xls,csv|max:5120',
        ]);

        $results = $this->actions->runExcelImport('activity-coa', $request->file('file'));
        $message = __('Import pemetaan selesai: :success berhasil, :failed gagal.', [
            'success' => $results['success'],
            'failed' => $results['failed'],
        ]);

        return back()
            ->with($results['failed'] > 0 ? 'warning' : 'success', $message)
            ->with('import_results', $results);
    }
}

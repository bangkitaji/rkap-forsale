<?php

namespace App\Http\Controllers\Settings;

use App\Actions\Settings\SettingsActions;
use App\Helpers\OrgLabelHelper;
use App\Http\Controllers\Controller;
use App\Queries\Settings\SettingsQuery;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class OrganizationController extends Controller
{
    public function __construct(
        private readonly SettingsQuery $query,
        private readonly SettingsActions $actions,
    ) {}

    public function directorates(Request $request): Response
    {
        return Inertia::render('Settings/Organization', $this->query->directorates(
            (string) $request->query('search', '')
        ));
    }

    public function departments(Request $request): Response
    {
        return Inertia::render('Settings/Organization', $this->query->departments(
            (string) $request->query('search', '')
        ));
    }

    public function bureaus(Request $request): Response
    {
        return Inertia::render('Settings/Organization', $this->query->bureaus(
            (string) $request->query('search', '')
        ));
    }

    public function storeDirectorate(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:20', Rule::unique('directorates', 'code')],
            'name' => 'required|string|max:255',
            'description' => 'nullable|string|max:500',
            'is_active' => 'boolean',
        ]);

        $this->actions->saveDirectorate(null, $validated);

        return back()->with('success', __(':unit berhasil ditambahkan.', ['unit' => OrgLabelHelper::level1()]));
    }

    public function updateDirectorate(Request $request, int $id): RedirectResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:20', Rule::unique('directorates', 'code')->ignore($id)],
            'name' => 'required|string|max:255',
            'description' => 'nullable|string|max:500',
            'is_active' => 'boolean',
        ]);

        $this->actions->saveDirectorate($id, $validated);

        return back()->with('success', __(':unit berhasil diperbarui.', ['unit' => OrgLabelHelper::level1()]));
    }

    public function toggleDirectorate(int $id): RedirectResponse
    {
        $this->actions->toggleDirectorateActive($id);

        return back()->with('success', __('Status :unit diperbarui.', ['unit' => OrgLabelHelper::level1()]));
    }

    public function destroyDirectorate(int $id): RedirectResponse
    {
        try {
            $this->actions->deleteDirectorate($id);
        } catch (\Throwable) {
            return back()->with('error', __('Gagal menghapus :unit. Pastikan tidak ada data terkait.', ['unit' => OrgLabelHelper::level1()]));
        }

        return back()->with('success', __(':unit berhasil dihapus.', ['unit' => OrgLabelHelper::level1()]));
    }

    public function storeDepartment(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'directorate_id' => 'required|exists:directorates,id',
            'code' => ['required', 'string', 'max:20', Rule::unique('departments', 'code')],
            'name' => 'required|string|max:255',
            'description' => 'nullable|string|max:500',
            'is_verifier' => 'boolean',
            'is_active' => 'boolean',
        ]);

        $this->actions->saveDepartment(null, $validated);

        return back()->with('success', __(':unit berhasil ditambahkan.', ['unit' => OrgLabelHelper::level2()]));
    }

    public function updateDepartment(Request $request, int $id): RedirectResponse
    {
        $validated = $request->validate([
            'directorate_id' => 'required|exists:directorates,id',
            'code' => ['required', 'string', 'max:20', Rule::unique('departments', 'code')->ignore($id)],
            'name' => 'required|string|max:255',
            'description' => 'nullable|string|max:500',
            'is_verifier' => 'boolean',
            'is_active' => 'boolean',
        ]);

        $this->actions->saveDepartment($id, $validated);

        return back()->with('success', __(':unit berhasil diperbarui.', ['unit' => OrgLabelHelper::level2()]));
    }

    public function destroyDepartment(int $id): RedirectResponse
    {
        try {
            $this->actions->deleteDepartment($id);
        } catch (\Throwable) {
            return back()->with('error', __('Gagal menghapus :unit. Pastikan tidak ada data terkait.', ['unit' => OrgLabelHelper::level2()]));
        }

        return back()->with('success', __(':unit berhasil dihapus.', ['unit' => OrgLabelHelper::level2()]));
    }

    public function storeBureau(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'department_id' => 'required|exists:departments,id',
            'code' => ['required', 'string', 'max:20', Rule::unique('bureaus', 'code')],
            'name' => 'required|string|max:255',
            'description' => 'nullable|string|max:500',
            'is_active' => 'boolean',
        ]);

        $this->actions->saveBureau(null, $validated);

        return back()->with('success', __(':unit berhasil ditambahkan.', ['unit' => OrgLabelHelper::level3()]));
    }

    public function updateBureau(Request $request, int $id): RedirectResponse
    {
        $validated = $request->validate([
            'department_id' => 'required|exists:departments,id',
            'code' => ['required', 'string', 'max:20', Rule::unique('bureaus', 'code')->ignore($id)],
            'name' => 'required|string|max:255',
            'description' => 'nullable|string|max:500',
            'is_active' => 'boolean',
        ]);

        $this->actions->saveBureau($id, $validated);

        return back()->with('success', __(':unit berhasil diperbarui.', ['unit' => OrgLabelHelper::level3()]));
    }

    public function destroyBureau(int $id): RedirectResponse
    {
        try {
            $this->actions->deleteBureau($id);
        } catch (\Throwable) {
            return back()->with('error', __('Gagal menghapus :unit. Pastikan tidak ada data terkait.', ['unit' => OrgLabelHelper::level3()]));
        }

        return back()->with('success', __(':unit berhasil dihapus.', ['unit' => OrgLabelHelper::level3()]));
    }

    public function updateLabels(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'level_1' => 'required|string|max:50',
            'level_2' => 'required|string|max:50',
            'level_3' => 'required|string|max:50',
        ]);

        $this->actions->saveOrgLabels($validated);

        return back()->with('success', __('Istilah struktur organisasi berhasil diperbarui.'));
    }

    public function resetLabels(): RedirectResponse
    {
        $this->actions->resetOrgLabels();

        return back()->with('success', __('Istilah struktur organisasi dikembalikan ke default (.env).'));
    }
}

<?php

namespace App\Http\Controllers\Settings;

use App\Actions\Settings\SettingsActions;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Queries\Settings\SettingsQuery;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

class UserManagementController extends Controller
{
    public function __construct(
        private readonly SettingsQuery $query,
        private readonly SettingsActions $actions,
    ) {}

    public function users(Request $request): Response
    {
        return Inertia::render('Settings/UserManagement', $this->query->users(
            (string) $request->query('search', '')
        ));
    }

    public function roles(Request $request): Response
    {
        return Inertia::render('Settings/UserManagement', $this->query->roles(
            (string) $request->query('search', '')
        ));
    }

    public function permissions(Request $request): Response
    {
        return Inertia::render('Settings/UserManagement', $this->query->permissions(
            (string) $request->query('search', '')
        ));
    }

    public function storeUser(Request $request): RedirectResponse
    {
        $ssoOnly = $request->boolean('sso_only');

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')],
            'sso_only' => 'sometimes|boolean',
            'password' => $ssoOnly
                ? ['nullable', 'string']
                : ['required', Password::min(8)->mixedCase()->numbers()],
            'roles' => 'nullable|array',
            'roles.*' => 'string|exists:roles,name',
            'organization_unit_id' => 'nullable|exists:organization_units,id',
            'organization_type' => 'nullable|in:bureau,department,directorate',
            'bureau_id' => 'nullable|exists:bureaus,id',
            'department_id' => 'nullable|exists:departments,id',
            'directorate_id' => 'nullable|exists:directorates,id',
            'position' => 'nullable|string|max:255',
        ]);

        $this->actions->saveUser(null, $validated, $request->user()?->id);

        return back()->with('success', __('User created successfully.'));
    }

    public function updateUser(Request $request, int $id): RedirectResponse
    {
        $ssoOnly = $request->boolean('sso_only');
        $targetUser = User::findOrFail($id);
        $needsInitialPassword = !$ssoOnly && !$targetUser->hasLocalPassword();

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($id)],
            'sso_only' => 'sometimes|boolean',
            'password' => $ssoOnly
                ? ['nullable', 'string']
                : [$needsInitialPassword ? 'required' : 'nullable', Password::min(8)->mixedCase()->numbers()],
            'roles' => 'nullable|array',
            'roles.*' => 'string|exists:roles,name',
            'organization_unit_id' => 'nullable|exists:organization_units,id',
            'organization_type' => 'nullable|in:bureau,department,directorate',
            'bureau_id' => 'nullable|exists:bureaus,id',
            'department_id' => 'nullable|exists:departments,id',
            'directorate_id' => 'nullable|exists:directorates,id',
            'position' => 'nullable|string|max:255',
        ]);

        $this->actions->saveUser($id, $validated, $request->user()?->id);

        return back()->with('success', __('User updated successfully.'));
    }

    public function destroyUser(Request $request, int $id): RedirectResponse
    {
        $this->actions->deleteUser($id, $request->user()?->id);

        return back()->with('success', __('User deleted successfully.'));
    }

    public function storeRole(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255', Rule::unique('roles', 'name')],
            'permissions' => 'nullable|array',
            'permissions.*' => 'string|exists:permissions,name',
        ]);

        $this->actions->saveRole(null, $validated['name'], $validated['permissions'] ?? []);

        return back()->with('success', __('Role created successfully.'));
    }

    public function updateRole(Request $request, int $id): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255', Rule::unique('roles', 'name')->ignore($id)],
            'permissions' => 'nullable|array',
            'permissions.*' => 'string|exists:permissions,name',
        ]);

        $this->actions->saveRole($id, $validated['name'], $validated['permissions'] ?? []);

        return back()->with('success', __('Role updated successfully.'));
    }

    public function destroyRole(int $id): RedirectResponse
    {
        $this->actions->deleteRole($id);

        return back()->with('success', __('Role deleted successfully.'));
    }

    public function storePermission(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255', Rule::unique('permissions', 'name')],
        ]);

        $this->actions->savePermission(null, $validated['name']);

        return back()->with('success', __('Permission created successfully.'));
    }

    public function updatePermission(Request $request, int $id): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255', Rule::unique('permissions', 'name')->ignore($id)],
        ]);

        $this->actions->savePermission($id, $validated['name']);

        return back()->with('success', __('Permission updated successfully.'));
    }

    public function destroyPermission(int $id): RedirectResponse
    {
        $this->actions->deletePermission($id);

        return back()->with('success', __('Permission deleted successfully.'));
    }
}

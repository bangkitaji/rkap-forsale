<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\OrgTreeService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class ProfileController extends Controller
{
    public function show(Request $request, string $tab = 'profile'): InertiaResponse
    {
        $activeTab = in_array($tab, ['profile', 'security'], true) ? $tab : 'profile';

        $user = $request->user();
        $user->loadMissing(['bureau', 'department', 'directorate', 'roles']);

        return Inertia::render('Auth/MyProfile', [
            'activeTab' => $activeTab,
            'profile' => [
                'name' => $user->name,
                'email' => $user->email,
                'position' => $user->position ?? '-',
                'bureau_name' => $user->bureau?->name ?? '-',
                'department_name' => $user->department?->name ?? '-',
                'directorate_name' => $user->directorate?->name ?? '-',
                'org_chain' => array_values(OrgTreeService::chainForUnit($user->resolvedOrganizationUnit())),
                'role_name' => $user->roles->pluck('name')->implode(', ') ?: 'User',
                'has_local_password' => $user->hasLocalPassword(),
                'google_linked' => !empty($user->google_id),
            ],
        ]);
    }

    public function updateProfile(Request $request): RedirectResponse
    {
        $user = $request->user();
        $isGoogleLinked = !empty($user->google_id);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => $isGoogleLinked
                ? ['nullable', 'string', 'email', 'max:255']
                : ['required', 'string', 'email', 'max:255', 'unique:users,email,' . $user->id],
        ]);

        $user->update([
            'name' => $validated['name'],
            'email' => $isGoogleLinked ? $user->email : $validated['email'],
        ]);

        return redirect()
            ->route('my-profile', ['tab' => 'profile'])
            ->with('message_profile', __('Profil berhasil diperbarui.'));
    }

    public function updatePassword(Request $request): RedirectResponse
    {
        $user = $request->user();
        $hasLocalPassword = $user->hasLocalPassword();

        $validated = $request->validate([
            'current_password' => $hasLocalPassword ? ['required', 'string'] : ['nullable', 'string'],
            'new_password' => ['required', 'string', 'confirmed', Password::min(8)],
        ]);

        if ($hasLocalPassword && !Hash::check((string) $validated['current_password'], (string) $user->password)) {
            throw ValidationException::withMessages([
                'current_password' => __('Password saat ini tidak cocok.'),
            ]);
        }

        $user->update([
            'password' => Hash::make($validated['new_password']),
            'must_change_password' => false,
        ]);

        return redirect()
            ->route('my-profile', ['tab' => 'security'])
            ->with('message_security', __('Password berhasil diperbarui.'));
    }
}

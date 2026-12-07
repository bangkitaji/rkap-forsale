<?php

namespace App\Http\Controllers\Auth;

use App\Helpers\SsoHelper;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Symfony\Component\HttpFoundation\Response;

class LoginController extends Controller
{
    public function show(): InertiaResponse|RedirectResponse
    {
        if (Auth::check()) {
            return redirect('/');
        }

        return Inertia::render('Auth/Login', [
            'googleSsoEnabled' => SsoHelper::isGoogleReady(),
            'googleWorkspaceDomains' => SsoHelper::allowedDomains(),
        ]);
    }

    public function store(Request $request): Response
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
            'remember' => ['sometimes', 'boolean'],
        ]);

        $throttleKey = Str::lower($credentials['email']) . '|' . $request->ip();

        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            $seconds = RateLimiter::availableIn($throttleKey);

            throw ValidationException::withMessages([
                'email' => "Terlalu banyak percobaan login. Silakan coba lagi dalam {$seconds} detik.",
            ]);
        }

        $existingUser = User::whereRaw('LOWER(email) = ?', [Str::lower($credentials['email'])])->first();
        if ($existingUser && !$existingUser->hasLocalPassword()) {
            throw ValidationException::withMessages([
                'email' => __('Akun ini menggunakan login Google Workspace. Silakan klik tombol Masuk dengan Google.'),
            ]);
        }

        $remember = (bool) ($credentials['remember'] ?? false);

        if (Auth::attempt(['email' => $credentials['email'], 'password' => $credentials['password']], $remember)) {
            RateLimiter::clear($throttleKey);
            $request->session()->regenerate();
            $request->session()->put('auth_method', 'password');
            Auth::logoutOtherDevices($credentials['password']);
            $request->user()?->forceFill(['last_login_at' => now()])->save();

            $intendedUrl = redirect()->intended('/')->getTargetUrl();

            // Coexistence: '/' is still a legacy Livewire page until Wave 3.
            // Inertia::location triggers clean browser visit for X-Inertia requests
            // and standard 302 redirect for regular HTTP / PHPUnit requests.
            return Inertia::location($intendedUrl);
        }

        RateLimiter::hit($throttleKey, 60);

        throw ValidationException::withMessages([
            'email' => __('The provided credentials do not match our records.'),
        ]);
    }
}

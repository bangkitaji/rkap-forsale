<?php

namespace App\Http\Controllers\Auth;

use App\Helpers\SsoHelper;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Laravel\Socialite\Facades\Socialite;
use Symfony\Component\HttpFoundation\RedirectResponse as SymfonyRedirectResponse;

class GoogleAuthController extends Controller
{
    public function redirect(): SymfonyRedirectResponse|RedirectResponse
    {
        if (!SsoHelper::isGoogleReady()) {
            return redirect()->route('login')->with(
                'error',
                __('Login Google Workspace belum diaktifkan atau belum dikonfigurasi.'),
            );
        }

        config(['services.google' => SsoHelper::socialiteConfig()]);

        $params = ['prompt' => 'select_account'];
        $allowedDomains = SsoHelper::allowedDomains();
        if (count($allowedDomains) === 1) {
            $params['hd'] = $allowedDomains[0];
        }

        /** @var \Laravel\Socialite\Two\GoogleProvider $driver */
        $driver = Socialite::driver('google');

        return $driver->with($params)->redirect();
    }

    public function callback(Request $request): RedirectResponse
    {
        if (!SsoHelper::isGoogleReady()) {
            return redirect()->route('login')->with(
                'error',
                __('Login Google Workspace belum diaktifkan atau belum dikonfigurasi.'),
            );
        }

        if ($request->filled('error')) {
            return redirect()->route('login')->with(
                'error',
                __('Autentikasi Google dibatalkan atau ditolak.'),
            );
        }

        config(['services.google' => SsoHelper::socialiteConfig()]);

        try {
            $googleUser = Socialite::driver('google')->user();
        } catch (\Throwable $e) {
            Log::warning('Google SSO callback failed', ['error' => $e->getMessage()]);

            return redirect()->route('login')->with(
                'error',
                __('Gagal memverifikasi login Google Workspace. Silakan coba lagi.'),
            );
        }

        $email = strtolower(trim((string) $googleUser->getEmail()));
        $rawUser = is_array($googleUser->user ?? null) ? $googleUser->user : [];
        $emailVerified = (bool) ($rawUser['email_verified'] ?? $rawUser['verified_email'] ?? false);

        if ($email === '' || !$emailVerified) {
            return redirect()->route('login')->with(
                'error',
                __('Email akun Google Anda belum terverifikasi.'),
            );
        }

        $hostedDomain = isset($rawUser['hd']) ? (string) $rawUser['hd'] : null;
        if (!SsoHelper::isDomainAllowed($hostedDomain, $email)) {
            Log::warning('Google SSO domain rejected', [
                'email' => $email,
                'hd' => $hostedDomain,
            ]);

            return redirect()->route('login')->with(
                'error',
                __('Domain akun Google Anda tidak diizinkan untuk mengakses aplikasi ini.'),
            );
        }

        $googleId = trim((string) $googleUser->getId());
        if ($googleId === '') {
            return redirect()->route('login')->with(
                'error',
                __('Identitas akun Google tidak valid.'),
            );
        }

        // Invite-only: user must already exist in the users table
        $user = User::where('google_id', $googleId)->first()
            ?? User::whereRaw('LOWER(email) = ?', [$email])->first();

        if (!$user) {
            Log::info('Google SSO login rejected (invite-only, user not found)', ['email' => $email]);

            return redirect()->route('login')->with(
                'error',
                __('Akun Google Anda (:email) belum terdaftar di sistem. Hubungi Administrator.', ['email' => $email]),
            );
        }

        if ($user->google_id && $user->google_id !== $googleId) {
            Log::warning('Google SSO ID mismatch for email', ['user_id' => $user->id, 'email' => $email]);

            return redirect()->route('login')->with(
                'error',
                __('Akun ini sudah tertaut ke identitas Google yang berbeda. Hubungi Administrator.'),
            );
        }

        $updates = [
            'last_login_at' => now(),
        ];
        if (!$user->google_id) {
            $updates['google_id'] = $googleId;
        }
        if ($googleUser->getAvatar()) {
            $updates['avatar'] = $googleUser->getAvatar();
        }
        if (!$user->email_verified_at) {
            $updates['email_verified_at'] = now();
        }
        if ($user->must_change_password && !$user->hasLocalPassword()) {
            $updates['must_change_password'] = false;
        }

        $user->forceFill($updates)->save();

        Auth::login($user, true);
        $request->session()->regenerate();
        $request->session()->put('auth_method', 'google');

        return redirect()->intended('/');
    }
}

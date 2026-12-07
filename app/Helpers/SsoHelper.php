<?php

namespace App\Helpers;

use App\Models\Setting;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;

class SsoHelper
{
    public const KEY_ENABLED = 'sso_google_enabled';
    public const KEY_CLIENT_ID = 'sso_google_client_id';
    public const KEY_CLIENT_SECRET = 'sso_google_client_secret';
    public const KEY_REDIRECT_URI = 'sso_google_redirect_uri';
    public const KEY_ALLOWED_DOMAINS = 'sso_google_allowed_domains';

    public static function isEnabledFlag(): bool
    {
        try {
            $fromDb = Setting::get(self::KEY_ENABLED);
            if ($fromDb !== null && $fromDb !== '') {
                return filter_var($fromDb, FILTER_VALIDATE_BOOLEAN);
            }
        } catch (\Throwable) {
            // Fallback to config when DB is unavailable
        }

        return (bool) config('rkap.sso.google_enabled', false);
    }

    public static function clientId(): string
    {
        return self::getStringSetting(self::KEY_CLIENT_ID, (string) config('services.google.client_id', ''));
    }

    public static function clientSecret(): string
    {
        try {
            $fromDb = Setting::get(self::KEY_CLIENT_SECRET);
            if (is_string($fromDb) && trim($fromDb) !== '') {
                try {
                    return Crypt::decryptString($fromDb);
                } catch (\Throwable) {
                    return trim($fromDb);
                }
            }
        } catch (\Throwable) {
            // Fallback to config when DB is unavailable
        }

        return trim((string) config('services.google.client_secret', ''));
    }

    public static function hasClientSecret(): bool
    {
        return self::clientSecret() !== '';
    }

    public static function redirectUri(): string
    {
        $raw = self::getStringSetting(self::KEY_REDIRECT_URI, (string) config('services.google.redirect', '/auth/google/callback'));
        if ($raw === '') {
            return url('/auth/google/callback');
        }

        if (str_starts_with($raw, 'http://') || str_starts_with($raw, 'https://')) {
            return $raw;
        }

        return url($raw);
    }

    public static function rawRedirectUri(): string
    {
        $raw = self::getStringSetting(self::KEY_REDIRECT_URI, (string) config('services.google.redirect', ''));

        return $raw;
    }

    public static function allowedDomainsRaw(): string
    {
        return self::getStringSetting(self::KEY_ALLOWED_DOMAINS, (string) config('rkap.sso.google_allowed_domains', ''));
    }

    /**
     * @return list<string>
     */
    public static function allowedDomains(): array
    {
        $raw = self::allowedDomainsRaw();
        if ($raw === '') {
            return [];
        }

        $parts = array_filter(array_map(
            fn (string $d) => strtolower(trim($d)),
            explode(',', $raw),
        ));

        return array_values(array_unique($parts));
    }

    public static function isGoogleReady(): bool
    {
        return self::isEnabledFlag()
            && self::clientId() !== ''
            && self::clientSecret() !== '';
    }

    public static function isCustom(): bool
    {
        try {
            foreach ([
                self::KEY_ENABLED,
                self::KEY_CLIENT_ID,
                self::KEY_CLIENT_SECRET,
                self::KEY_REDIRECT_URI,
                self::KEY_ALLOWED_DOMAINS,
            ] as $key) {
                $val = Setting::get($key);
                if ($val !== null && $val !== '') {
                    return true;
                }
            }
        } catch (\Throwable) {
            return false;
        }

        return false;
    }

    public static function isDomainAllowed(?string $hostedDomain, string $email): bool
    {
        $allowed = self::allowedDomains();
        if (empty($allowed)) {
            return true;
        }

        $emailDomain = strtolower(Str::after($email, '@'));
        if (!in_array($emailDomain, $allowed, true)) {
            return false;
        }

        if ($hostedDomain !== null && trim($hostedDomain) !== '') {
            return in_array(strtolower(trim($hostedDomain)), $allowed, true);
        }

        return true;
    }

    /**
     * @return array{client_id: string, client_secret: string, redirect: string}
     */
    public static function socialiteConfig(): array
    {
        return [
            'client_id' => self::clientId(),
            'client_secret' => self::clientSecret(),
            'redirect' => self::redirectUri(),
        ];
    }

    /**
     * @return array{
     *   google_enabled: bool,
     *   client_id: string,
     *   has_client_secret: bool,
     *   redirect_uri: string,
     *   default_callback_url: string,
     *   allowed_domains: string,
     *   is_ready: bool,
     *   is_custom: bool
     * }
     */
    public static function forSettingsUi(): array
    {
        return [
            'google_enabled' => self::isEnabledFlag(),
            'client_id' => self::clientId(),
            'has_client_secret' => self::hasClientSecret(),
            'redirect_uri' => self::rawRedirectUri(),
            'default_callback_url' => url('/auth/google/callback'),
            'allowed_domains' => self::allowedDomainsRaw(),
            'is_ready' => self::isGoogleReady(),
            'is_custom' => self::isCustom(),
        ];
    }

    public static function saveSettings(array $data): void
    {
        Setting::set(self::KEY_ENABLED, !empty($data['google_enabled']) ? '1' : '0');
        Setting::set(self::KEY_CLIENT_ID, trim((string) ($data['client_id'] ?? '')));

        $secret = trim((string) ($data['client_secret'] ?? ''));
        if ($secret !== '') {
            Setting::set(self::KEY_CLIENT_SECRET, Crypt::encryptString($secret));
        }

        $redirectUri = trim((string) ($data['redirect_uri'] ?? ''));
        if ($redirectUri !== '') {
            Setting::set(self::KEY_REDIRECT_URI, $redirectUri);
        } else {
            Setting::forget(self::KEY_REDIRECT_URI);
        }

        $domains = collect(explode(',', (string) ($data['allowed_domains'] ?? '')))
            ->map(fn (string $d) => strtolower(trim($d)))
            ->filter()
            ->unique()
            ->implode(', ');
        Setting::set(self::KEY_ALLOWED_DOMAINS, $domains);
        Setting::clearCache();
    }

    public static function resetToEnv(): void
    {
        Setting::whereIn('key', [
            self::KEY_ENABLED,
            self::KEY_CLIENT_ID,
            self::KEY_CLIENT_SECRET,
            self::KEY_REDIRECT_URI,
            self::KEY_ALLOWED_DOMAINS,
        ])->delete();
        Setting::clearCache();
    }

    private static function getStringSetting(string $key, string $fallback): string
    {
        try {
            $fromDb = Setting::get($key);
            if ($fromDb !== null && trim((string) $fromDb) !== '') {
                return trim((string) $fromDb);
            }
        } catch (\Throwable) {
            // Fallback to config when DB is unavailable
        }

        return trim($fallback);
    }
}

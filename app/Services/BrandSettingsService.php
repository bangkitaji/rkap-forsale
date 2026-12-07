<?php

namespace App\Services;

use App\Helpers\BrandHelper;

class BrandSettingsService
{
    /**
     * Build the complete white-label brand payload for Inertia & root HTML.
     * Relies on Setting::allCached() so it incurs zero DB queries on cache hit.
     *
     * @return array<string, mixed>
     */
    public function forFrontend(): array
    {
        $primary = BrandHelper::themePrimary();
        $dark = BrandHelper::themeDark();
        $accent = BrandHelper::themeAccent();

        return [
            'company_name' => BrandHelper::companyName(),
            'company_short_name' => BrandHelper::companyShortName(),
            'company_tagline' => BrandHelper::companyTagline(),
            'company_url' => (string) config('rkap.company_url', 'https://example.com'),
            'app_short_title' => (string) config('rkap.app_short_title', 'RKAP'),
            'email_domain' => (string) config('rkap.email_domain', 'example.com'),
            'theme_primary' => $primary,
            'theme_primary_rgb' => self::hexToRgb($primary, '150, 11, 16'),
            'theme_dark' => $dark,
            'theme_dark_rgb' => self::hexToRgb($dark, '26, 31, 94'),
            'theme_accent' => $accent,
            'theme_accent_rgb' => self::hexToRgb($accent, '185, 28, 28'),
            'logos' => [
                'sidebar' => BrandHelper::logo('sidebar'),
                'navbar' => BrandHelper::logo('navbar'),
                'login' => BrandHelper::logo('login'),
                'login_hero' => BrandHelper::logo('login_hero'),
                'avatar' => BrandHelper::logo('avatar'),
                'favicon' => BrandHelper::logo('favicon'),
            ],
        ];
    }

    public static function hexToRgb(string $hex, string $fallback = '150, 11, 16'): string
    {
        $clean = ltrim(trim($hex), '#');

        if (strlen($clean) === 3) {
            $r = hexdec($clean[0] . $clean[0]);
            $g = hexdec($clean[1] . $clean[1]);
            $b = hexdec($clean[2] . $clean[2]);

            return "{$r}, {$g}, {$b}";
        }

        if (strlen($clean) >= 6) {
            $r = hexdec(substr($clean, 0, 2));
            $g = hexdec(substr($clean, 2, 2));
            $b = hexdec(substr($clean, 4, 2));

            return "{$r}, {$g}, {$b}";
        }

        return $fallback;
    }
}

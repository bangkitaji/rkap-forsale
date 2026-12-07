<?php

namespace App\Helpers;

use App\Models\Setting;

class OrgLabelHelper
{
    public const KEY_LEVEL_1 = 'org_label_level_1';
    public const KEY_LEVEL_2 = 'org_label_level_2';
    public const KEY_LEVEL_3 = 'org_label_level_3';

    public static function level1(): string
    {
        return self::resolve(self::KEY_LEVEL_1, 'level_1', 'Direktorat');
    }

    public static function level2(): string
    {
        return self::resolve(self::KEY_LEVEL_2, 'level_2', 'Departemen');
    }

    public static function level3(): string
    {
        return self::resolve(self::KEY_LEVEL_3, 'level_3', 'Biro');
    }

    /**
     * @return array{level_1: string, level_2: string, level_3: string}
     */
    public static function all(): array
    {
        return [
            'level_1' => self::level1(),
            'level_2' => self::level2(),
            'level_3' => self::level3(),
        ];
    }

    /**
     * @return array{level_1: string, level_2: string, level_3: string}
     */
    public static function defaults(): array
    {
        return [
            'level_1' => (string) config('rkap.org_labels.level_1', 'Direktorat'),
            'level_2' => (string) config('rkap.org_labels.level_2', 'Departemen'),
            'level_3' => (string) config('rkap.org_labels.level_3', 'Biro'),
        ];
    }

    public static function isCustom(): bool
    {
        try {
            return !empty(Setting::get(self::KEY_LEVEL_1))
                || !empty(Setting::get(self::KEY_LEVEL_2))
                || !empty(Setting::get(self::KEY_LEVEL_3));
        } catch (\Throwable) {
            return false;
        }
    }

    private static function resolve(string $settingKey, string $configKey, string $fallback): string
    {
        try {
            $fromDb = trim((string) Setting::get($settingKey, ''));
            if ($fromDb !== '') {
                return $fromDb;
            }
        } catch (\Throwable) {
            // Fallback gracefully if settings table is unavailable (e.g. during early migrations).
        }

        $fromConfig = trim((string) config("rkap.org_labels.{$configKey}", ''));

        return $fromConfig !== '' ? $fromConfig : $fallback;
    }
}

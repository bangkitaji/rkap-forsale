<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;

class I18nVersionService
{
    public const SUPPORTED_LOCALES = ['id', 'en'];

    public function normalizeLocale(string $locale): string
    {
        return in_array($locale, self::SUPPORTED_LOCALES, true) ? $locale : 'id';
    }

    /**
     * Return a short content hash for cache-busting browser dictionary requests.
     */
    public function hash(string $locale): string
    {
        $locale = $this->normalizeLocale($locale);
        $path = lang_path("{$locale}.json");

        if (!is_file($path)) {
            return 'empty';
        }

        $mtime = @filemtime($path) ?: 0;

        return Cache::rememberForever("app:i18n:hash:{$locale}:{$mtime}", function () use ($path) {
            return substr((string) md5_file($path), 0, 12);
        });
    }

    /**
     * Return raw JSON dictionary string for the requested locale.
     */
    public function rawJson(string $locale): string
    {
        $locale = $this->normalizeLocale($locale);
        $path = lang_path("{$locale}.json");

        if (!is_file($path)) {
            return '{}';
        }

        $mtime = @filemtime($path) ?: 0;

        return Cache::rememberForever("app:i18n:raw:{$locale}:{$mtime}", function () use ($path) {
            $contents = file_get_contents($path);

            return is_string($contents) && $contents !== '' ? $contents : '{}';
        });
    }
}

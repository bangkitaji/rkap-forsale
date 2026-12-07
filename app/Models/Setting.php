<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class Setting extends Model
{
    public const CACHE_KEY = 'app:settings:all';

    protected $fillable = ['key', 'value'];

    protected static function booted(): void
    {
        static::saved(fn () => self::clearCache());
        static::deleted(fn () => self::clearCache());
    }

    /**
     * Load all settings from cache (single DB query on cache miss).
     * Never caches on DB failure so early migrations/commands remain safe.
     *
     * @return array<string, mixed>
     */
    public static function allCached(): array
    {
        $cached = Cache::get(self::CACHE_KEY);
        if (is_array($cached)) {
            return $cached;
        }

        try {
            $settings = self::query()->pluck('value', 'key')->all();
            Cache::forever(self::CACHE_KEY, $settings);

            return $settings;
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * Get a setting value by key (served from cache).
     */
    public static function get(string $key, $default = null)
    {
        $all = self::allCached();

        return array_key_exists($key, $all) ? $all[$key] : $default;
    }

    /**
     * Set a setting value by key and invalidate cache.
     */
    public static function set(string $key, $value): void
    {
        self::updateOrCreate(['key' => $key], ['value' => $value]);
        self::clearCache();
    }

    /**
     * Delete a setting by key and invalidate cache.
     */
    public static function forget(string $key): void
    {
        self::where('key', $key)->delete();
        self::clearCache();
    }

    /**
     * Clear the cached settings map.
     */
    public static function clearCache(): void
    {
        Cache::forget(self::CACHE_KEY);
    }
}

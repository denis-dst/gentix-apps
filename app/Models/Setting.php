<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class Setting extends Model
{
    public const CACHE_KEY = 'public_settings_map';

    protected static ?array $memoryCache = null;

    protected $fillable = ['key', 'value', 'group'];

    protected static function booted(): void
    {
        static::saved(fn () => self::clearCache());
        static::deleted(fn () => self::clearCache());
    }

    public static function getCachedAll(): array
    {
        if (self::$memoryCache !== null) {
            return self::$memoryCache;
        }

        return self::$memoryCache = Cache::remember(self::CACHE_KEY, 3600, function () {
            return self::pluck('value', 'key')->toArray();
        });
    }

    public static function clearCache(): void
    {
        self::$memoryCache = null;
        Cache::forget(self::CACHE_KEY);
        Cache::forget('setting.global_email_notifications_enabled');
        Cache::forget('setting.global_wa_notifications_enabled');
    }

    public static function get($key, $default = null)
    {
        $all = self::getCachedAll();
        return array_key_exists($key, $all) ? $all[$key] : $default;
    }
}

<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/** Site-wide settings the master changes from the panel, kept in the database and cached. */
class Settings
{
    public static function get(string $key, mixed $default = null): mixed
    {
        $value = Cache::rememberForever("settings:{$key}", fn () => [
            'value' => ($row = DB::table('settings')->where('key', $key)->value('value')) === null ? null : json_decode($row, true),
        ])['value'];

        return $value ?? $default;
    }

    public static function put(string $key, mixed $value): void
    {
        DB::table('settings')->upsert(
            [['key' => $key, 'value' => json_encode($value), 'created_at' => now(), 'updated_at' => now()]],
            ['key'],
            ['value', 'updated_at'],
        );

        Cache::forget("settings:{$key}");
    }
}

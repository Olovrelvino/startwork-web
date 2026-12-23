<?php

namespace App;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class Author
{
    public const DEFAULT = 'StartWork';

    public static function normalize(string $name): string
    {
        return trim(preg_replace('/\s+/u', ' ', $name));
    }

    public static function save(string $name): string
    {
        $name = self::normalize($name) ?: self::DEFAULT;

        DB::table('authors')->insertOrIgnore([
            'id' => (string) Str::uuid(),
            'name' => $name,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $name;
    }
}

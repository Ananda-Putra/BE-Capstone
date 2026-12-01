<?php

namespace App\Helpers;

use Illuminate\Support\Str;

class SlugHelper
{
    public static function unique(string $modelClass, string $title, string $fallback = 'item', bool $withTrashed = false): string
    {
        $base = Str::slug($title) ?: $fallback;
        $slug = $base;
        $i = 2;

        while (
            $withTrashed
                ? $modelClass::withTrashed()->where('slug', $slug)->exists()
                : $modelClass::where('slug', $slug)->exists()
        ) {
            $slug = $base . '-' . $i++;
        }

        return $slug;
    }
}

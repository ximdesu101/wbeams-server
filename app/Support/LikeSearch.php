<?php

namespace App\Support;

class LikeSearch
{
    /**
     * Escape user input for a SQL LIKE pattern and wrap with surrounding wildcards.
     */
    public static function wrap(string $term): string
    {
        $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $term);

        return "%{$escaped}%";
    }
}

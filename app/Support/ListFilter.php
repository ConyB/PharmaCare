<?php

namespace App\Support;

use App\Enums\RecordStatus;

/**
 * Reads list filters from the query string safely. A browser can send `?search[]=a`;
 * anything that is not plain text is treated as "no filter" instead of causing an error.
 */
class ListFilter
{
    public static function text(string $key, int $maxLength = 100): string
    {
        $value = request()->query($key);

        return is_string($value) ? mb_substr(trim($value), 0, $maxLength) : '';
    }

    public static function status(): ?RecordStatus
    {
        return RecordStatus::tryFrom(self::text('status'));
    }

    /**
     * A LIKE pattern that finds the text literally: `%`, `_` and `\` in the search do not act as wildcards.
     */
    public static function like(string $text): string
    {
        return '%'.addcslashes($text, '\%_').'%';
    }
}

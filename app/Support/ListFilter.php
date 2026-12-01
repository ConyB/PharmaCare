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
     * A date filter: the query value as "Y-m-d" when it is a real calendar date, else null (no filter). So `2026-02-30`,
     * `abc` and `?from[]=x` are all just "no filter", never an error.
     */
    public static function date(string $key): ?string
    {
        $value = self::text($key, 10);

        if (! preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/', $value)) {
            return null;
        }

        [$year, $month, $day] = array_map('intval', explode('-', $value));

        return $year >= 1000 && checkdate($month, $day, $year) ? $value : null;
    }

    /**
     * A LIKE pattern that finds the text literally: `%`, `_` and `\` in the search do not act as wildcards.
     */
    public static function like(string $text): string
    {
        return '%'.addcslashes($text, '\%_').'%';
    }
}

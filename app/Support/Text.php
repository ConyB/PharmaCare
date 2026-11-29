<?php

namespace App\Support;

/**
 * Cleans typed text the same way for the Add / Edit forms and for CSV rows, so a name or
 * description means the same thing wherever it came from. `\s` alone misses a non-breaking
 * space, so the Unicode separator class `\p{Z}` is added (the frozen JavaScript `\s` covers both).
 */
class Text
{
    private const WHITESPACE = '[\s\p{Z}]';

    /** Removes whitespace from both ends. */
    public static function trim(string $text): string
    {
        return preg_replace('/^'.self::WHITESPACE.'+|'.self::WHITESPACE.'+$/u', '', $text) ?? $text;
    }

    /** One line: trimmed, and every run of whitespace becomes a single space. */
    public static function singleLine(string $text): string
    {
        return self::trim(preg_replace('/'.self::WHITESPACE.'+/u', ' ', $text) ?? $text);
    }

    /**
     * Several lines: trimmed, and every line break becomes one "\n". Browsers send a typed line
     * break as "\r\n" (two characters), so without this the length would differ between the
     * form, the CSV file and the database.
     */
    public static function multiline(string $text): string
    {
        return self::trim(str_replace(["\r\n", "\r"], "\n", $text));
    }
}

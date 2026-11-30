<?php

namespace App\Support;

/**
 * "Phone B": the frozen phone check of Customers (customers.js) that Users (L8, with its own message), Profile (L18) and System Settings (L19)
 * repeat. It is NOT the Supplier or Branch pattern. Only digits, + ( ) - and whitespace are allowed, with at least
 * 7 digits (one message), then at most 30 characters (its own message), in that order, as the prototype checks them.
 *
 * Two details keep it identical to JavaScript:
 *  - `[0-9]`, never `\d`: with PHP's /u flag `\d` also accepts non-ASCII digits (Arabic-Indic, full-width), which the
 *    prototype refuses; the digits are counted with [0-9] too (JavaScript's `\D`);
 *  - PHP's `\s` is not JavaScript's, so the whitespace is listed out (Text::JS_SPACE), and `\z` replaces `$`.
 *
 * Use it in a rule list as `'phone' => PhoneRules::rules()` and add `PhoneRules::messages('phone')` to the messages.
 */
class PhoneRules
{
    public const MESSAGE = 'Enter a valid phone number with at least 7 digits.';

    public const LENGTH_MESSAGE = 'Phone must not exceed 30 characters.';

    /** Frozen: /^[0-9+()\-\s]+$/ */
    public const PATTERN = '/^[0-9+()\-'.Text::JS_SPACE.']+\z/u';

    public const MIN_DIGITS = 7;

    public const MAX_LENGTH = 30;

    /**
     * @param  string  $message  what the format check says; Customers use the default, Users say "Enter a valid phone number."
     * @return array<int, mixed>
     */
    public static function rules(string $message = self::MESSAGE): array
    {
        return [
            // `bail`: the first problem found is the one shown, as in the prototype.
            'bail', 'nullable', 'string',
            function (string $attribute, mixed $value, \Closure $fail) use ($message): void {
                if (! is_string($value) || preg_match(self::PATTERN, $value) !== 1 || preg_match_all('/[0-9]/', $value) < self::MIN_DIGITS) {
                    $fail($message);
                }
            },
            'max:'.self::MAX_LENGTH,
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function messages(string $field = 'phone', string $message = self::MESSAGE, string $lengthMessage = self::LENGTH_MESSAGE): array
    {
        return [
            // Not text at all (for example an array sent by hand): the format message.
            $field.'.string' => $message,
            $field.'.max' => $lengthMessage,
        ];
    }
}

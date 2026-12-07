<?php

namespace App\Support;

use Closure;

/**
 * The System Settings field rules and messages (L19, plan D28; FRONTEND_INVENTORY.md section 10.11 and settings.js),
 * written once and used by the four Form Requests. One method group per frozen form: each form posts and saves only its
 * own fields.
 *
 * Never read from any request (D28 decision 1): the currency (UGX only, plan section 65: nothing converts amounts, so
 * letting it change would only change a label), organization_id, logo_path (set by the upload only),
 * default_low_stock_threshold (stock status uses reorder_level only), the timezone (Africa/Kampala in config) and
 * organizations.name (the displayed name is pharmacy_name).
 *
 * Deliberate differences from the frozen form: the address has a 500-character limit (the frozen form had none), the logo
 * is checked on the server by its CONTENT and its extension (the frozen code trusted the browser-reported type), and a
 * logo is at most 2000 x 2000 pixels.
 */
class SettingFieldRules
{
    public const NAME_MAX = 180;

    public const EMAIL_MAX = 150;

    public const ADDRESS_MAX = 500;

    public const RECEIPT_TEXT_MAX = 300;

    public const MIN_WARNING_DAYS = 1;

    public const MAX_WARNING_DAYS = 365;

    /** 1 MB: the size rule counts kilobytes of 1024 bytes, so this allows exactly 1,048,576 bytes. */
    public const LOGO_MAX_KILOBYTES = 1024;

    public const LOGO_MAX_PIXELS = 2000;

    public const NAME_REQUIRED_MESSAGE = 'Pharmacy name is required.';

    public const NAME_LENGTH_MESSAGE = 'Pharmacy name must not exceed 180 characters.';

    public const PHONE_MESSAGE = 'Enter a valid phone number.';

    public const EMAIL_MESSAGE = 'Enter a valid email address.';

    public const ADDRESS_LENGTH_MESSAGE = 'Organization address must not exceed 500 characters.';

    public const HEADER_LENGTH_MESSAGE = 'Receipt header must not exceed 300 characters.';

    public const FOOTER_LENGTH_MESSAGE = 'Receipt footer must not exceed 300 characters.';

    public const WARNING_DAYS_MESSAGE = 'Enter a whole number from 1 to 365.';

    public const LOGO_REQUIRED_MESSAGE = 'Choose a logo image.';

    public const LOGO_MESSAGE = 'Use PNG, JPG or WEBP up to 1 MB.';

    public const LOGO_DIMENSIONS_MESSAGE = 'Use an image of at most 2000 × 2000 pixels.';

    /** The storage refused the file (full disk, unreachable bucket): nothing was changed. */
    public const LOGO_SAVE_FAILED_MESSAGE = 'The logo could not be saved. Please try again.';

    /** The settings row is missing (every organization is created with one, AGENTS.md section 48): a save is refused. */
    public const UNAVAILABLE_MESSAGE = 'System settings are not available for this organization.';

    /**
     * Frozen: /^\S+@\S+\.\S+$/. JavaScript's `\S` is "any character that is not JavaScript whitespace", and Text::JS_SPACE
     * lists exactly that whitespace, so [^JS_SPACE] is JavaScript's `\S` (PHP's own `\S` is a different set). Under /u
     * the class matches one whole character, and `\z` is the true end (`$` would allow a final "\n"). Like the frozen
     * pattern it is looser than the other modules' (it allows a second "@").
     */
    public const EMAIL_PATTERN = '/^[^'.Text::JS_SPACE.']+@[^'.Text::JS_SPACE.']+\.[^'.Text::JS_SPACE.']+\z/u';

    /** The fields of each form, in the order the service saves them. */
    public const PROFILE_FIELDS = ['pharmacy_name', 'phone', 'email', 'address'];

    public const RECEIPT_FIELDS = ['receipt_header', 'receipt_footer'];

    /**
     * Pharmacy Profile.
     *
     * @return array<string, array<int, mixed>>
     */
    public static function profileRules(): array
    {
        return [
            'pharmacy_name' => ['required', 'string', 'max:'.self::NAME_MAX],
            'phone' => PhoneRules::rules(self::PHONE_MESSAGE),
            'email' => ['bail', 'nullable', 'string', 'max:'.self::EMAIL_MAX, 'regex:'.self::EMAIL_PATTERN],
            'address' => ['nullable', 'string', 'max:'.self::ADDRESS_MAX],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function profileMessages(): array
    {
        return [
            'pharmacy_name.required' => self::NAME_REQUIRED_MESSAGE,
            'pharmacy_name.string' => self::NAME_REQUIRED_MESSAGE,
            'pharmacy_name.max' => self::NAME_LENGTH_MESSAGE,
            ...PhoneRules::messages('phone', self::PHONE_MESSAGE, self::PHONE_MESSAGE),
            // One message for a bad format and for too long, as in the other modules.
            'email.string' => self::EMAIL_MESSAGE,
            'email.max' => self::EMAIL_MESSAGE,
            'email.regex' => self::EMAIL_MESSAGE,
            'address.string' => self::ADDRESS_LENGTH_MESSAGE,
            'address.max' => self::ADDRESS_LENGTH_MESSAGE,
        ];
    }

    /**
     * The name on one line; phone trimmed; email trimmed and lower-cased with mb_strtolower (the frozen toLowerCase()
     * works on every alphabet, strtolower() only on A-Z); the address with single "\n" line breaks, so its length is
     * counted as the browser's maxlength counts it. An empty optional value becomes null. Bytes that are not valid UTF-8
     * (only a hand-made request can send them) become "?" first, because MySQL would refuse them. Anything that is not
     * text is left for the rules to reject. Only the four profile keys are returned.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public static function cleanProfile(array $input): array
    {
        $name = $input['pharmacy_name'] ?? null;

        return [
            // A required value stays '' when empty, so the `required` rule says "Pharmacy name is required.".
            'pharmacy_name' => is_string($name) ? Text::singleLine(mb_scrub($name, 'UTF-8')) : $name,
            'phone' => self::optional($input['phone'] ?? null, Text::trim(...)),
            'email' => self::optional($input['email'] ?? null, fn (string $email): string => mb_strtolower(Text::trim($email), 'UTF-8')),
            'address' => self::optional($input['address'] ?? null, Text::multiline(...)),
        ];
    }

    /**
     * Receipt Settings: plain text, line breaks kept (the receipt shows them through .receipt-text, always escaped).
     *
     * @return array<string, array<int, mixed>>
     */
    public static function receiptRules(): array
    {
        return [
            'receipt_header' => ['nullable', 'string', 'max:'.self::RECEIPT_TEXT_MAX],
            'receipt_footer' => ['nullable', 'string', 'max:'.self::RECEIPT_TEXT_MAX],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function receiptMessages(): array
    {
        return [
            'receipt_header.string' => self::HEADER_LENGTH_MESSAGE,
            'receipt_header.max' => self::HEADER_LENGTH_MESSAGE,
            'receipt_footer.string' => self::FOOTER_LENGTH_MESSAGE,
            'receipt_footer.max' => self::FOOTER_LENGTH_MESSAGE,
        ];
    }

    /**
     * Browsers send a typed line break as "\r\n"; Text::multiline makes it one "\n" BEFORE the length is checked, so 300
     * characters typed in the textarea (whose maxlength counts a line break as one) are accepted.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public static function cleanReceipt(array $input): array
    {
        return [
            'receipt_header' => self::optional($input['receipt_header'] ?? null, Text::multiline(...)),
            'receipt_footer' => self::optional($input['receipt_footer'] ?? null, Text::multiline(...)),
        ];
    }

    /**
     * Inventory & Expiry: one message for every wrong value (empty, 0, -1, 30.5, 1e2, text, an array), as frozen.
     *
     * @return array<string, array<int, mixed>>
     */
    public static function inventoryRules(): array
    {
        return [
            'expiry_warning_days' => ['required', function (string $attribute, mixed $value, Closure $fail): void {
                if (self::warningDays($value) === null) {
                    $fail(self::WARNING_DAYS_MESSAGE);
                }
            }],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function inventoryMessages(): array
    {
        return ['expiry_warning_days.required' => self::WARNING_DAYS_MESSAGE];
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public static function cleanInventory(array $input): array
    {
        $days = $input['expiry_warning_days'] ?? null;

        return ['expiry_warning_days' => is_string($days) ? Text::trim($days) : $days];
    }

    /**
     * The number of days, or null when the value is not a whole number from 1 to 365. Only digits are accepted, so
     * "30.5", "1e2", "-1" and "+5" are refused as the frozen Number.isInteger() check refuses them (leading zeros, as
     * Number("030"), are fine). At most six digits, so the number can never overflow.
     */
    public static function warningDays(mixed $value): ?int
    {
        $text = is_int($value) ? (string) $value : $value;

        if (! is_string($text) || preg_match('/\A[0-9]{1,6}\z/', $text) !== 1) {
            return null;
        }

        $days = (int) $text;

        return $days >= self::MIN_WARNING_DAYS && $days <= self::MAX_WARNING_DAYS ? $days : null;
    }

    /**
     * Branding: the logo file, checked in this order (`bail`: the first failure is the one shown).
     *  - max: the size in kilobytes, at most 1 MB;
     *  - mimes: the extension GUESSED FROM THE CONTENT (finfo), never the browser's type: a text file named .png fails,
     *    and SVG (which can carry script) and GIF are not in the list;
     *  - extensions: the extension of the file NAME, so a real PNG named .txt fails too;
     *  - dimensions: at most 2000 x 2000 pixels (deliberate addition), read from the image header.
     * A file larger than PHP's upload_max_filesize arrives as a failed upload; `required` makes the validator report it as
     * the `uploaded` rule, with the same message.
     *
     * @return array<string, array<int, string>>
     */
    public static function logoRules(): array
    {
        return [
            'logo_file' => [
                'bail', 'required', 'file',
                'max:'.self::LOGO_MAX_KILOBYTES,
                'mimes:png,jpg,webp',
                'extensions:png,jpg,jpeg,webp',
                'dimensions:max_width='.self::LOGO_MAX_PIXELS.',max_height='.self::LOGO_MAX_PIXELS,
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function logoMessages(): array
    {
        return [
            'logo_file.required' => self::LOGO_REQUIRED_MESSAGE,
            'logo_file.uploaded' => self::LOGO_MESSAGE,
            'logo_file.file' => self::LOGO_MESSAGE,
            'logo_file.max' => self::LOGO_MESSAGE,
            'logo_file.mimes' => self::LOGO_MESSAGE,
            'logo_file.extensions' => self::LOGO_MESSAGE,
            'logo_file.dimensions' => self::LOGO_DIMENSIONS_MESSAGE,
        ];
    }

    /** Cleans a text value with $cleaner (after mb_scrub); empty becomes null; anything else is left for the rules. */
    private static function optional(mixed $value, Closure $cleaner): mixed
    {
        if (! is_string($value)) {
            return $value;
        }

        $value = $cleaner(mb_scrub($value, 'UTF-8'));

        return $value === '' ? null : $value;
    }
}

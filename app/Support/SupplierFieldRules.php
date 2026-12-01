<?php

namespace App\Support;

use App\Enums\RecordStatus;
use App\Models\Supplier;
use Illuminate\Validation\Rule;

/**
 * The supplier field rules and messages (FRONTEND_INVENTORY.md section 10.5 and suppliers.js), written once and used by
 * the Add / Edit Form Requests, by the re-check under the lock (SupplierService) and by the CSV import, so a CSV row
 * and the Add form can never disagree.
 *
 * The phone and email patterns are the frozen JavaScript ones. Two details keep them identical to JavaScript:
 *  - PHP's `\d` with the /u flag also accepts non-ASCII digits (Arabic-Indic, full-width), which the prototype refuses,
 *    so the pattern says [0-9];
 *  - PHP's `\s` is not the same set as JavaScript's, so the spaces are listed out (Text::JS_SPACE).
 */
class SupplierFieldRules
{
    public const DUPLICATE_MESSAGE = 'A supplier with this name already exists.';

    /** Frozen: /^[+\d][\d\s-]{5,29}$/ (6 to 30 characters). `\z` is the true end of the text, `$` would allow a final "\n". */
    public const PHONE_PATTERN = '/^[+0-9][0-9'.Text::JS_SPACE.'-]{5,29}\z/u';

    /** Frozen: /^[^\s@]+@[^\s@]+\.[^\s@]+$/ */
    public const EMAIL_PATTERN = '/^[^'.Text::JS_SPACE.'@]+@[^'.Text::JS_SPACE.'@]+\.[^'.Text::JS_SPACE.'@]+\z/u';

    /**
     * @param  int  $organizationId  always the signed-in user's, never the request's
     * @param  int|null  $ignoreSupplierId  the supplier being edited: it is not its own duplicate
     * @return array<string, array<int, mixed>>
     */
    public static function rules(int $organizationId, ?int $ignoreSupplierId = null): array
    {
        return [
            // `bail`: do not ask the database about a name that is already invalid.
            'name' => ['bail', 'required', 'string', 'max:180', function (string $attribute, mixed $value, \Closure $fail) use ($organizationId, $ignoreSupplierId): void {
                if (Supplier::duplicateExists($organizationId, $value, $ignoreSupplierId)) {
                    $fail(self::DUPLICATE_MESSAGE);
                }
            }],
            'contact_person' => ['nullable', 'string', 'max:150'],
            'phone' => ['bail', 'nullable', 'string', 'max:30', 'regex:'.self::PHONE_PATTERN],
            'email' => ['bail', 'nullable', 'string', 'max:150', 'regex:'.self::EMAIL_PATTERN],
            'address' => ['nullable', 'string', 'max:1000'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'status' => ['required', Rule::in(array_column(RecordStatus::cases(), 'value'))],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function messages(): array
    {
        return [
            'name.required' => 'Supplier name is required.',
            'name.string' => 'Supplier name is required.',
            'name.max' => 'Supplier name must not exceed 180 characters.',
            'contact_person.string' => 'Contact person must not exceed 150 characters.',
            'contact_person.max' => 'Contact person must not exceed 150 characters.',
            'phone.string' => 'Enter a valid business phone number.',
            'phone.max' => 'Enter a valid business phone number.',
            'phone.regex' => 'Enter a valid business phone number.',
            'email.string' => 'Enter a valid email address.',
            'email.max' => 'Enter a valid email address.',
            'email.regex' => 'Enter a valid email address.',
            'address.string' => 'Address must not exceed 1000 characters.',
            'address.max' => 'Address must not exceed 1000 characters.',
            'notes.string' => 'Notes must not exceed 1000 characters.',
            'notes.max' => 'Notes must not exceed 1000 characters.',
            'status.required' => 'Choose a valid status.',
            'status.in' => 'Choose a valid status.',
        ];
    }

    /**
     * Cleans typed values the same way for the form and the CSV: name and contact person on one line, phone and
     * email trimmed (and kept as typed, capitals included), address and notes with single "\n" line breaks. An empty
     * optional value becomes null. Anything that is not text is left for the rules to reject.
     *
     * Every text value goes through mb_scrub first: bytes that are not valid UTF-8 (only a hand-made request can send
     * them) become "?", because MySQL would refuse them with a 500. It runs before the duplicate check too, so the name
     * that is checked is the name that is saved. A phone with a bad byte is still refused by its pattern; an email
     * with one is saved with a "?", as in Customers.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public static function clean(array $input): array
    {
        $optional = function (mixed $value, \Closure $cleaner): mixed {
            if (! is_string($value)) {
                return $value;
            }

            $value = $cleaner(mb_scrub($value, 'UTF-8'));

            return $value === '' ? null : $value;
        };

        $name = $input['name'] ?? null;

        return [
            // A required value stays '' when empty, so the `required` rule says "Supplier name is required.".
            'name' => is_string($name) ? Text::singleLine(mb_scrub($name, 'UTF-8')) : $name,
            'contact_person' => $optional($input['contact_person'] ?? null, Text::singleLine(...)),
            'phone' => $optional($input['phone'] ?? null, Text::trim(...)),
            'email' => $optional($input['email'] ?? null, Text::trim(...)),
            'address' => $optional($input['address'] ?? null, Text::multiline(...)),
            'notes' => $optional($input['notes'] ?? null, Text::multiline(...)),
            'status' => $input['status'] ?? null,
        ];
    }
}

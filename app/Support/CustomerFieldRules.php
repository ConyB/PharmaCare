<?php

namespace App\Support;

/**
 * The customer field rules and messages (FRONTEND_INVENTORY.md section 10.7 and customers.js), written once and used
 * by the Add / Edit Form Requests and by the CSV import, so a CSV row and the Add form can never disagree.
 *
 * `$withNotes` is the one switch for the Notes column: false (the Cashier) means there is no `notes` rule and no
 * `notes` key in the cleaned input, so Notes can never be validated, saved or reported back. The caller decides it
 * with CustomerPolicy::viewNotes, nowhere else.
 *
 * There is no uniqueness rule: two customers may share a name, phone or email.
 */
class CustomerFieldRules
{
    /** Frozen: /^[^\s@]+@[^\s@]+\.[^\s@]+$/ (the same as Suppliers). `\z` is the true end of the text. */
    public const EMAIL_PATTERN = SupplierFieldRules::EMAIL_PATTERN;

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function rules(bool $withNotes): array
    {
        $rules = [
            'name' => ['required', 'string', 'max:150'],
            'phone' => PhoneRules::rules(),
            'email' => ['bail', 'nullable', 'string', 'max:150', 'regex:'.self::EMAIL_PATTERN],
            'address' => ['nullable', 'string', 'max:1000'],
        ];

        if ($withNotes) {
            $rules['notes'] = ['nullable', 'string', 'max:1000'];
        }

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    public static function messages(): array
    {
        return [
            'name.required' => 'Customer name is required.',
            'name.string' => 'Customer name is required.',
            'name.max' => 'Customer name must not exceed 150 characters.',
            ...PhoneRules::messages('phone'),
            // One message for a bad format and for too long, as in the prototype.
            'email.string' => 'Enter a valid email address of up to 150 characters.',
            'email.max' => 'Enter a valid email address of up to 150 characters.',
            'email.regex' => 'Enter a valid email address of up to 150 characters.',
            'address.string' => 'Address must not exceed 1000 characters.',
            'address.max' => 'Address must not exceed 1000 characters.',
            'notes.string' => 'Notes must not exceed 1000 characters.',
            'notes.max' => 'Notes must not exceed 1000 characters.',
        ];
    }

    /**
     * Cleans typed values the same way for the form and the CSV: the name on one line, phone and email trimmed (and
     * kept as typed, capitals included), address and notes with single "\n" line breaks. An empty optional value
     * becomes null. Text that is not valid UTF-8 (only possible from a hand-made request) has its bad bytes replaced,
     * so the database never refuses it. Anything that is not text is left for the rules to reject.
     *
     * Only `name`, `phone`, `email` and `address` are returned, plus `notes` when `$withNotes`: a `status`,
     * `organization_id` or (without `$withNotes`) `notes` in the input is never carried over.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public static function clean(array $input, bool $withNotes): array
    {
        $optional = function (mixed $value, \Closure $cleaner): mixed {
            if (! is_string($value)) {
                return $value;
            }

            $value = $cleaner(mb_scrub($value, 'UTF-8'));

            return $value === '' ? null : $value;
        };

        $name = $input['name'] ?? null;

        $clean = [
            // A required value stays '' when empty, so the `required` rule says "Customer name is required.".
            'name' => is_string($name) ? Text::singleLine(mb_scrub($name, 'UTF-8')) : $name,
            'phone' => $optional($input['phone'] ?? null, Text::trim(...)),
            'email' => $optional($input['email'] ?? null, Text::trim(...)),
            'address' => $optional($input['address'] ?? null, Text::multiline(...)),
        ];

        if ($withNotes) {
            $clean['notes'] = $optional($input['notes'] ?? null, Text::multiline(...));
        }

        return $clean;
    }
}

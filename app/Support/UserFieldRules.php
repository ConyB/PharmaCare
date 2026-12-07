<?php

namespace App\Support;

use App\Enums\RecordStatus;
use App\Enums\RoleCode;
use App\Models\Branch;
use App\Models\Role;
use Closure;
use Illuminate\Validation\Rule;

/**
 * The user field rules and messages (FRONTEND_INVENTORY.md section 10.8 and users.js), written once and used by the
 * Add / Edit Form Requests.
 *
 * Choices the frozen screen did not make (plan decision D15):
 *  - a username may contain only ASCII letters, digits, dot, hyphen and underscore (so never "@", which would make it
 *    look like an email at sign-in, and never a look-alike letter);
 *  - email and username are unique across the whole table (the unique indexes decide, whatever the organization);
 *  - the password rules mirror what sign-in accepts, see passwordError().
 */
class UserFieldRules
{
    public const PHONE_MESSAGE = 'Enter a valid phone number.';

    public const EMAIL_MESSAGE = 'Enter a valid email address.';

    public const EMAIL_UNIQUE_MESSAGE = 'Email must be unique.';

    public const USERNAME_UNIQUE_MESSAGE = 'Username must be unique.';

    public const ROLE_MESSAGE = 'Choose an approved role.';

    public const BRANCH_MESSAGE = 'Choose an active branch for this staff role.';

    /** The branch was active when the form was checked but not any more when it was saved (a race). */
    public const BRANCH_GONE_MESSAGE = 'This branch is no longer active. Choose an active branch.';

    /** bcrypt only reads the first 72 bytes of a password, so anything longer would silently sign in with its prefix. */
    public const PASSWORD_MAX_BYTES = 72;

    /** Frozen: /^[^\s@]+@[^\s@]+\.[^\s@]+$/ (the same as Suppliers and Customers). */
    public const EMAIL_PATTERN = SupplierFieldRules::EMAIL_PATTERN;

    public const USERNAME_PATTERN = '/^[A-Za-z0-9._-]+\z/';

    /**
     * The fields a user may change on their own Profile (L18, plan D27). Role, branch, status and password are not here:
     * the Profile details form never reads them.
     */
    public const PERSONAL_FIELDS = ['name', 'email', 'phone', 'username'];

    // My Profile > Security (FRONTEND_INVENTORY.md section 10.10, the frozen profile.js changePassword() messages). The
    // new password's own rules are passwordError()'s, the same as Add / Edit User.
    public const CURRENT_PASSWORD_REQUIRED_MESSAGE = 'Enter your current password.';

    public const CURRENT_PASSWORD_INCORRECT_MESSAGE = 'Your current password is incorrect.';

    public const NEW_PASSWORD_REQUIRED_MESSAGE = 'Enter a new password.';

    public const NEW_PASSWORD_SAME_MESSAGE = 'Choose a password different from your current password.';

    public const CONFIRM_PASSWORD_REQUIRED_MESSAGE = 'Confirm your new password.';

    public const CONFIRM_PASSWORD_MISMATCH_MESSAGE = 'New passwords do not match.';

    /**
     * @param  int  $organizationId  always the signed-in Administrator's, never the request's
     * @param  int|null  $ignoreUserId  the user being edited: it is not its own duplicate
     * @param  bool  $creating  Add reads the status; Edit never does
     * @param  mixed  $roleInput  the submitted role, which decides whether a branch is needed
     * @return array<string, array<int, mixed>>
     */
    public static function rules(int $organizationId, ?int $ignoreUserId, bool $creating, mixed $roleInput): array
    {
        $rules = [
            ...self::personalRules($ignoreUserId),
            'role' => ['bail', 'required', 'string', self::approvedRole(...)],
            'branch_id' => self::branchRules($organizationId, $roleInput),
            // Only the rule list knows this key; the password itself is checked by passwordError().
            'password' => ['nullable', 'string'],
        ];

        if ($creating) {
            $rules['status'] = ['required', Rule::in(array_column(RecordStatus::cases(), 'value'))];
        }

        return $rules;
    }

    /**
     * Name, email, phone and username: used by Add / Edit User (through rules()) and by the Profile details form.
     * Email and username are unique across the whole table; the username ignores case because of the column's collation.
     *
     * @param  int|null  $ignoreUserId  the user being edited: it is not its own duplicate
     * @return array<string, array<int, mixed>>
     */
    public static function personalRules(?int $ignoreUserId): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            // `bail`: do not ask the database about an email that is already invalid.
            'email' => ['bail', 'required', 'string', 'max:150', 'regex:'.self::EMAIL_PATTERN, Rule::unique('users', 'email')->ignore($ignoreUserId)],
            'phone' => PhoneRules::rules(self::PHONE_MESSAGE),
            'username' => ['bail', 'nullable', 'string', 'max:100', 'not_regex:/@/', 'regex:'.self::USERNAME_PATTERN, Rule::unique('users', 'username')->ignore($ignoreUserId)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function messages(): array
    {
        return [
            'name.required' => 'Full name is required.',
            'name.string' => 'Full name is required.',
            'name.max' => 'Full name must not exceed 150 characters.',
            'email.required' => self::EMAIL_MESSAGE,
            'email.string' => self::EMAIL_MESSAGE,
            'email.max' => self::EMAIL_MESSAGE,
            'email.regex' => self::EMAIL_MESSAGE,
            'email.unique' => self::EMAIL_UNIQUE_MESSAGE,
            ...PhoneRules::messages('phone', self::PHONE_MESSAGE, self::PHONE_MESSAGE),
            'username.string' => 'Username may contain only letters, numbers, dots, hyphens and underscores.',
            'username.max' => 'Username must not exceed 100 characters.',
            'username.not_regex' => 'Username cannot contain the @ character.',
            'username.regex' => 'Username may contain only letters, numbers, dots, hyphens and underscores.',
            'username.unique' => self::USERNAME_UNIQUE_MESSAGE,
            'role.required' => self::ROLE_MESSAGE,
            'role.string' => self::ROLE_MESSAGE,
            'branch_id.required' => self::BRANCH_MESSAGE,
            'status.required' => 'Choose a valid status.',
            'status.in' => 'Choose a valid status.',
            'password.string' => 'Password must be text.',
        ];
    }

    /**
     * Cleans typed values: the name on one line, the email trimmed and lower-cased, phone and username trimmed (an
     * empty one becomes null). Text that is not valid UTF-8 (only possible from a hand-made request) has its bad bytes
     * replaced. Anything that is not text is left for the rules to reject. Only these keys are returned, so a
     * `organization_id`, `role_id` or `status` (on Edit) in the input is never carried over. The password is left
     * exactly as typed.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public static function clean(array $input, bool $creating): array
    {
        $text = fn (mixed $value, Closure $cleaner): mixed => is_string($value) ? $cleaner(mb_scrub($value, 'UTF-8')) : $value;
        $optional = function (mixed $value) use ($text): mixed {
            $value = $text($value, Text::trim(...));

            return $value === '' ? null : $value;
        };

        $clean = [
            // A required value stays '' when empty, so the `required` rule says "Full name is required.".
            'name' => $text($input['name'] ?? null, Text::singleLine(...)),
            'email' => $text($input['email'] ?? null, fn (string $email): string => mb_strtolower(Text::trim($email))),
            'phone' => $optional($input['phone'] ?? null),
            'username' => $optional($input['username'] ?? null),
            'role' => $text($input['role'] ?? null, Text::trim(...)),
            'branch_id' => $input['branch_id'] ?? null,
            'password' => $input['password'] ?? null,
        ];

        if ($creating) {
            $clean['status'] = $input['status'] ?? null;
        }

        return $clean;
    }

    /**
     * What is wrong with this password, as the message to show, or null when it is fine. It is written to match what
     * LoginRequest accepts, so whoever is saved as Active can sign in with exactly the password typed:
     *  - sign-in uses `required`, which refuses a password of only spaces (PHP trim()), so such a password is refused here;
     *  - a null character makes password_hash() throw, which would be a server error;
     *  - sign-in does not trim the password, and neither does this class: leading and trailing spaces are kept;
     *  - bcrypt reads only 72 bytes, so a longer password is refused instead of being silently cut.
     * Edit may leave the password empty (keep the current one); Add may not.
     */
    public static function passwordError(mixed $value, bool $creating): ?string
    {
        if ($value === null || $value === '') {
            return $creating ? self::tooShortMessage($creating) : null;
        }

        if (! is_string($value)) {
            return null; // the `string` rule already says so
        }

        return match (true) {
            str_contains($value, "\0") => 'Password cannot contain a null character.',
            ! mb_check_encoding($value, 'UTF-8') => 'Password contains characters that are not valid.',
            trim($value) === '' => 'Password cannot consist only of spaces.',
            mb_strlen($value) < 8 => self::tooShortMessage($creating),
            strlen($value) > self::PASSWORD_MAX_BYTES => 'Password must not exceed 72 bytes (accented and non-Latin letters count as more than one).',
            default => null,
        };
    }

    private static function tooShortMessage(bool $creating): string
    {
        return ($creating ? 'Initial' : 'New').' password must contain at least 8 characters.';
    }

    /**
     * The role must be one of the three approved codes AND an active row in `roles`.
     */
    private static function approvedRole(string $attribute, mixed $value, Closure $fail): void
    {
        $role = is_string($value) ? RoleCode::tryFrom($value) : null;

        if ($role === null || ! Role::query()->where('code', $role->value)->where('is_active', true)->exists()) {
            $fail(self::ROLE_MESSAGE);
        }
    }

    /**
     * An Administrator is organization-wide, so a submitted branch is ignored (the service saves NULL). A Pharmacist or
     * Cashier needs one ACTIVE branch of this organization. With no valid role yet the role error is the one shown.
     *
     * @return array<int, mixed>
     */
    private static function branchRules(int $organizationId, mixed $roleInput): array
    {
        $role = is_string($roleInput) ? RoleCode::tryFrom($roleInput) : null;

        if ($role === null || $role === RoleCode::Admin) {
            return ['nullable'];
        }

        return ['bail', 'required', function (string $attribute, mixed $value, Closure $fail) use ($organizationId): void {
            $active = (is_int($value) || (is_string($value) && ctype_digit($value)))
                && Branch::forOrganization($organizationId)->where('status', RecordStatus::Active)->whereKey((int) $value)->exists();

            if (! $active) {
                $fail(self::BRANCH_MESSAGE);
            }
        }];
    }
}

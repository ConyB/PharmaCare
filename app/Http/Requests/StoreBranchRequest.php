<?php

namespace App\Http\Requests;

use App\Models\Branch;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Add Branch. Field rules are decision D4 and the messages come from FRONTEND_INVENTORY.md section 10.3.
 * Only these fields are ever read: organization_id, status and is_main are decided by the server.
 */
class StoreBranchRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', Branch::class);
    }

    /**
     * Trim and collapse spaces like the prototype; the code is upper case and the email lower case.
     * Anything that is not text is left alone so the `string` rule rejects it.
     */
    protected function prepareForValidation(): void
    {
        $clean = fn (string $key): mixed => is_string($this->input($key))
            ? preg_replace('/\s+/u', ' ', trim($this->input($key)))
            : $this->input($key);

        $this->merge([
            'name' => $clean('name'),
            'code' => is_string($clean('code')) ? mb_strtoupper($clean('code')) : $clean('code'),
            'phone' => $clean('phone'),
            'email' => is_string($clean('email')) ? mb_strtolower($clean('email')) : $clean('email'),
            'address' => $clean('address'),
        ]);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'code' => ['required', 'string', 'max:20', $this->uniqueCode()],
            'phone' => ['nullable', 'string', 'max:30', 'regex:/^[+\d][\d\s-]{5,29}$/'],
            'email' => ['nullable', 'string', 'email', 'max:150'],
            'address' => ['required', 'string', 'max:500'],
            'is_main' => ['nullable', 'boolean'],
        ];
    }

    /**
     * Unique within the user's own organization (the same code may exist in another organization).
     * The organization comes from the signed-in user, never from the request.
     */
    protected function uniqueCode(): mixed
    {
        return Rule::unique('branches', 'code')->where('organization_id', $this->user()->organization_id);
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'Branch name is required.',
            'name.max' => 'Branch name must not exceed 150 characters.',
            'code.required' => 'Branch code is required.',
            'code.max' => 'Branch code must not exceed 20 characters.',
            'code.unique' => 'Branch code must be unique.',
            'phone.regex' => 'Enter a valid phone number.',
            'phone.max' => 'Enter a valid phone number.',
            'email.email' => 'Enter a valid email address.',
            'email.max' => 'Email must not exceed 150 characters.',
            'address.required' => 'Branch address is required.',
            'address.max' => 'Branch address must not exceed 500 characters.',
            'is_main.boolean' => 'Choose a valid option.',
        ];
    }

    /**
     * The validated text fields only.
     *
     * @return array{name: string, code: string, phone: ?string, email: ?string, address: string}
     */
    public function branchData(): array
    {
        $data = $this->safe()->only(['name', 'code', 'phone', 'email', 'address']);

        return [
            'name' => $data['name'],
            'code' => $data['code'],
            'phone' => $data['phone'] ?? null,
            'email' => $data['email'] ?? null,
            'address' => $data['address'],
        ];
    }

    /**
     * true / false when the box was submitted, null when it was absent (a disabled or unticked box).
     */
    public function isMain(): ?bool
    {
        return $this->input('is_main') === null ? null : $this->boolean('is_main');
    }
}

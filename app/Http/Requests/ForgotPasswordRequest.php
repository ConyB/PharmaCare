<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ForgotPasswordRequest extends FormRequest
{
    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'identity' => ['required', 'string', 'max:150'],
        ];
    }

    /**
     * An identity posted as a list (identity[]=x) or as anything else that is not text is treated as left empty, so
     * the frozen "Enter your email address or username." shows instead of the framework's "must be a string".
     *
     * This cleans only this form request's own copy of the input. The exception handler saves the ORIGINAL request's
     * input as old input, so the view guards what it prints (see forgot-password.blade.php).
     */
    protected function prepareForValidation(): void
    {
        if ($this->has('identity') && ! is_string($this->input('identity'))) {
            $this->merge(['identity' => null]);
        }
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'identity.required' => 'Enter your email address or username.',
        ];
    }
}

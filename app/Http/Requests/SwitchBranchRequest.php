<?php

namespace App\Http\Requests;

use App\Enums\RecordStatus;
use App\Models\Branch;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SwitchBranchRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user instanceof User && $user->isAdministrator();
    }

    /**
     * The branch must be an active branch of the Administrator's own organization.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'branch_id' => [
                'required',
                'integer',
                Rule::exists('branches', 'id')
                    ->where('organization_id', $this->user()->organization_id)
                    ->where('status', RecordStatus::Active->value),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'branch_id.required' => 'Choose a branch.',
            'branch_id.exists' => 'That branch is not available.',
        ];
    }

    public function branch(): Branch
    {
        return Branch::forOrganization($this->user()->organization_id)
            ->where('status', RecordStatus::Active)
            ->findOrFail($this->integer('branch_id'));
    }
}

<?php

namespace App\Http\Requests;

use App\Models\Branch;
use Illuminate\Validation\Rule;

/**
 * Edit Branch: the same fields as Add. The route's {branch} is already a branch of the user's
 * organization (a branch of another organization is a 404 before this request runs).
 */
class UpdateBranchRequest extends StoreBranchRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('branch'));
    }

    protected function uniqueCode(): mixed
    {
        /** @var Branch $branch */
        $branch = $this->route('branch');

        return Rule::unique('branches', 'code')
            ->where('organization_id', $this->user()->organization_id)
            ->ignore($branch->id);
    }
}

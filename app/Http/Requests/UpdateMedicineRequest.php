<?php

namespace App\Http\Requests;

use App\Models\Medicine;

/**
 * Edit Medicine: the same fields and rules as Add. The route's {medicine} is already a medicine of the user's
 * organization (another organization's medicine is a 404 before this request runs).
 */
class UpdateMedicineRequest extends StoreMedicineRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('medicine'));
    }

    protected function editedMedicine(): ?Medicine
    {
        return $this->route('medicine');
    }
}

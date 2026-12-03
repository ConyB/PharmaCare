<?php

namespace App\Http\Requests;

use App\Models\Prescription;
use App\Support\PrescriptionBranchGuard;

/**
 * Edit Prescription. Same rules as Add, except that the prescription's current customer and medicines stay allowed
 * (even if deactivated since), and the form carries the fingerprint it was opened with instead of a save token
 * (PrescriptionFieldRules::fingerprint). Whether the prescription is still Pending or Processing is decided by
 * PrescriptionService on the locked row.
 */
class UpdatePrescriptionRequest extends StorePrescriptionRequest
{
    public function authorize(): bool
    {
        // The branch is checked here, before anything about the prescription is validated or shown.
        return $this->user()->can('update', $this->route('prescription'))
            && app(PrescriptionBranchGuard::class)->sameBranch($this, $this->route('prescription')) !== null;
    }

    protected function markerRules(): array
    {
        return ['form_fingerprint' => ['required', 'string', 'regex:/^[0-9a-f]{64}$/']];
    }

    protected function editedPrescription(): ?Prescription
    {
        return $this->route('prescription');
    }

    public function fingerprint(): string
    {
        return (string) $this->input('form_fingerprint');
    }
}

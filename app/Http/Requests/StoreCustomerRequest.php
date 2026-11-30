<?php

namespace App\Http\Requests;

use App\Models\Customer;
use App\Support\CustomerFieldRules;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Add Customer. Only the contact fields (and, for a user who may see notes, the notes) are ever read: organization_id
 * is the signed-in user's and a new customer is always Active, whatever the browser sends. The rules are shared with
 * the CSV import (CustomerFieldRules).
 */
class StoreCustomerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', Customer::class);
    }

    /** The one role decision about Notes (CustomerPolicy::viewNotes): the Cashier has no notes field, rule or value. */
    protected function withNotes(): bool
    {
        return $this->user()->can('viewNotes', Customer::class);
    }

    protected function prepareForValidation(): void
    {
        $this->merge(CustomerFieldRules::clean($this->all(), $this->withNotes()));
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return CustomerFieldRules::rules($this->withNotes());
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return CustomerFieldRules::messages();
    }

    /**
     * The values to save. There is NO `notes` key at all unless the user may write notes, so an edit by a Cashier
     * cannot change (or clear) the stored notes, with or without a crafted `notes` value in the request.
     *
     * @return array{name: string, phone: ?string, email: ?string, address: ?string, notes?: ?string}
     */
    public function customerData(): array
    {
        $safe = $this->safe();

        $data = [
            'name' => $safe->input('name'),
            'phone' => $safe->input('phone'),
            'email' => $safe->input('email'),
            'address' => $safe->input('address'),
        ];

        if ($this->withNotes()) {
            $data['notes'] = $safe->input('notes');
        }

        return $data;
    }
}

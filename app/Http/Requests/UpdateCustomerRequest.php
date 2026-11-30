<?php

namespace App\Http\Requests;

/**
 * Edit Customer: the same fields and rules as Add. The route's {customer} is already a customer of the user's
 * organization (another organization's customer is a 404 before this request runs). The status is never read.
 */
class UpdateCustomerRequest extends StoreCustomerRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('customer'));
    }
}

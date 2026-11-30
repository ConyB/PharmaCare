<?php

namespace App\Http\Requests;

use App\Models\Supplier;

/**
 * Edit Supplier: the same fields and rules as Add. The route's {supplier} is already a supplier of the user's
 * organization (another organization's supplier is a 404 before this request runs).
 */
class UpdateSupplierRequest extends StoreSupplierRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('supplier'));
    }

    protected function ignoredSupplierId(): ?int
    {
        /** @var Supplier $supplier */
        $supplier = $this->route('supplier');

        return $supplier->id;
    }
}

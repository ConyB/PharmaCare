<?php

namespace App\Http\Requests;

use App\Models\Purchase;
use App\Support\PurchaseBranchGuard;

/**
 * Edit Draft. Same rules as New Purchase, except that the Draft's current supplier and medicines stay allowed, and the
 * form carries the version (`updated_at`) it was opened with instead of a save token. Whether the purchase is still a
 * Draft in this branch is decided by PurchaseService on the locked row.
 */
class UpdatePurchaseRequest extends StorePurchaseRequest
{
    public function authorize(): bool
    {
        // The branch is checked here, before anything about the purchase is validated or shown.
        return $this->user()->can('update', $this->route('purchase'))
            && app(PurchaseBranchGuard::class)->sameBranch($this, $this->route('purchase')) !== null;
    }

    protected function markerRules(): array
    {
        return ['form_version' => ['required', 'regex:/^[0-9]{1,12}$/']];
    }

    protected function editedPurchase(): ?Purchase
    {
        return $this->route('purchase');
    }

    public function purchaseVersion(): int
    {
        return (int) $this->input('form_version');
    }
}

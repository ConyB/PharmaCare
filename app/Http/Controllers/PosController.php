<?php

namespace App\Http\Controllers;

use App\Enums\RecordStatus;
use App\Exceptions\SaleRuleViolation;
use App\Http\Requests\StoreSaleRequest;
use App\Models\Customer;
use App\Models\Medicine;
use App\Models\MedicineCategory;
use App\Models\Receipt;
use App\Models\Sale;
use App\Services\SaleCheckoutService;
use App\Support\ActiveBranch;
use App\Support\CurrentStock;
use App\Support\SaleCheckoutToken;
use App\Support\SaleFieldRules;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Throwable;

/**
 * Sales > Point of Sale (L12, plan D20 decision 5): a full page in the ACTIVE branch for every role. The server renders
 * the catalog (Active medicines with their price and saleable units from CurrentStock); pos.js filters it and keeps the
 * cart in page memory; Complete Sale posts ONE normal form, and the answer is a redirect (Post/Redirect/Get). Every rule
 * is in SaleFieldRules and SaleCheckoutService.
 */
class PosController extends Controller
{
    public function index(Request $request): View
    {
        Gate::authorize('create', Sale::class);

        $stock = CurrentStock::forRequest($request);
        $organizationId = $stock->organizationId;

        // Every Active medicine, with the active branch's saleable units (the same figure as Current Stock). The browser
        // shows at most 60 matching tiles at a time (plan D20).
        $catalog = $stock->addTo(Medicine::forOrganization($organizationId)->where('medicines.status', RecordStatus::Active->value))
            ->orderBy('medicines.name')
            ->orderBy('medicines.id')
            ->get();

        return view('sales.pos', [
            'branch' => $stock->branch,
            'catalog' => $catalog,
            'categories' => MedicineCategory::forOrganization($organizationId)->where('status', RecordStatus::Active->value)->orderBy('name')->orderBy('id')->get(['id', 'name']),
            // Walk-in is customer_id NULL; only Active customers can be chosen (checked again under the lock).
            'customers' => Customer::forOrganization($organizationId)->where('status', RecordStatus::Active->value)->orderBy('name')->orderBy('id')->get(['id', 'name']),
            'token' => SaleCheckoutToken::issue(),
            'oldCart' => $this->oldCart($request, $catalog),
        ]);
    }

    public function checkout(StoreSaleRequest $request, SaleCheckoutService $service): RedirectResponse
    {
        $branch = app(ActiveBranch::class)->current($request);
        abort_if($branch === null, 403);

        // The cart belonged to the other branch's stock: nothing is sold and nothing is refilled (frozen app.js toast).
        if ($request->branchChanged()) {
            return redirect()->route('pos.index')->with('toast', ['type' => 'warning', 'message' => SaleFieldRules::BRANCH_CHANGED_MESSAGE]);
        }

        // Claimed only after the Form Request passed, released on every failure, remembered as used only after the
        // commit, so a refused cart can be corrected and sent again, and a double submit never sells twice.
        $token = new SaleCheckoutToken($request->user(), (string) $request->input('form_token'));

        if (! $token->claim()) {
            $saleId = $token->savedSaleId();

            return $saleId !== null
                ? $this->completed($request, $saleId, 'info', SaleFieldRules::ALREADY_COMPLETED_MESSAGE)
                : $this->refused($request, SaleFieldRules::IN_PROGRESS_MESSAGE);
        }

        try {
            $sale = $service->checkout($request->user(), $branch, $request->all());
        } catch (SaleRuleViolation $violation) {
            $token->release();

            return $this->refused($request, $violation->getMessage());
        } catch (Throwable $failure) {
            $token->release();

            throw $failure;
        }

        $token->markSaved($sale->id);

        return $this->completed($request, $sale->id, 'success', SaleFieldRules::SUCCESS_MESSAGE);
    }

    /**
     * After a completed sale: its receipt page (L13, plan D22; the frozen flow). The checkout always writes the receipt in
     * the same transaction, so Sale Details is only the fallback for a sale without one (broken data), never an error.
     */
    private function completed(Request $request, int $saleId, string $type, string $message): RedirectResponse
    {
        $receiptId = Receipt::forOrganization($request->user()->organization_id)->where('sale_id', $saleId)->value('id');

        return ($receiptId !== null ? redirect()->route('receipts.show', $receiptId) : redirect()->route('sales.show', $saleId))
            ->with('toast', ['type' => $type, 'message' => $message]);
    }

    /** Back to the Point of Sale with the cart, customer, payment and amount refilled, and the message in #posError. */
    private function refused(Request $request, string $message): RedirectResponse
    {
        return redirect()->route('pos.index')
            ->withInput($request->except(['form_token', 'form_branch_id']))
            ->withErrors(['checkout' => $message]);
    }

    /**
     * The cart of a refused checkout, from the old input, as [medicine id, quantity] pairs for pos.js. Only medicines of
     * the rendered catalog and whole quantities are kept (pos.js then caps each line at the saleable units shown).
     *
     * @param  Collection<int, Medicine>  $catalog
     * @return list<array{0: int, 1: int}>
     */
    private function oldCart(Request $request, Collection $catalog): array
    {
        $items = $request->old('items');

        if (! is_array($items)) {
            return [];
        }

        $offered = $catalog->modelKeys();
        $cart = [];

        foreach (array_slice(array_values($items), 0, SaleFieldRules::MAX_ITEMS) as $row) {
            $id = is_array($row) ? ($row['medicine_id'] ?? null) : null;
            $quantity = is_array($row) ? ($row['quantity'] ?? null) : null;

            if (is_string($id) && ctype_digit($id) && in_array((int) $id, $offered, true) && ! isset($cart[(int) $id])
                && is_string($quantity) && preg_match('/^[0-9]{1,5}$/', $quantity) === 1 && (int) $quantity >= 1 && (int) $quantity <= SaleFieldRules::MAX_QUANTITY) {
                $cart[(int) $id] = (int) $quantity;
            }
        }

        return array_map(fn (int $id, int $quantity): array => [$id, $quantity], array_keys($cart), array_values($cart));
    }
}

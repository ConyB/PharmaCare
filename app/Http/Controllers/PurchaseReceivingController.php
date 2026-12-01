<?php

namespace App\Http\Controllers;

use App\Enums\RecordStatus;
use App\Exceptions\PurchaseRuleViolation;
use App\Http\Requests\ReceivePurchaseRequest;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Services\PurchaseService;
use App\Support\PurchaseBranchGuard;
use App\Support\PurchaseSaveToken;
use App\Support\ReceivingFieldRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Throwable;

/**
 * Procurement > Purchases > Receive Stock (a full page, as in the frozen screen). The Administrator and the Pharmacist
 * receive a Draft of the ACTIVE branch. The controller authorizes, shows and answers; the receive itself (locks, batches,
 * movements, status) is PurchaseService::receive().
 */
class PurchaseReceivingController extends Controller
{
    /** The frozen screen's text when the purchase belongs to another branch (shown to an Administrator, with no data). */
    public const OTHER_BRANCH_MESSAGE = 'This purchase belongs to another branch. Switch to its branch before receiving.';

    public function __construct(private readonly PurchaseBranchGuard $guard) {}

    public function create(Request $request, Purchase $purchase): View|RedirectResponse
    {
        Gate::authorize('receive', $purchase);

        $branch = $this->guard->sameBranch($request, $purchase, self::OTHER_BRANCH_MESSAGE);

        if (! $purchase->isDraft()) {
            return redirect()->route('purchases.show', $purchase)->with('toast', ['type' => 'warning', 'message' => PurchaseService::NOT_RECEIVABLE_MESSAGE]);
        }

        $purchase->load('items.medicine');

        return view('procurement.purchases.receive', [
            'purchase' => $purchase,
            'branch' => $branch,
            'rows' => $this->rows($purchase),
            'token' => PurchaseSaveToken::issue(),
            // Warned before anything is typed; the server refuses the receive anyway (plan D17, decision 2).
            'inactiveMedicines' => $purchase->items->pluck('medicine')->filter(fn ($medicine): bool => $medicine?->status === RecordStatus::Inactive)->pluck('name')->all(),
        ]);
    }

    /**
     * The one-time token (the same PurchaseSaveToken as New Purchase) stops the same form from receiving twice. It is
     * claimed only after the Form Request passed, released on every failure, and remembered as used only after the
     * commit: a form that failed can be corrected and sent again. The Draft check under the lock is what stops two
     * DIFFERENT forms (two tabs, two users) from receiving the same purchase.
     */
    public function store(ReceivePurchaseRequest $request, Purchase $purchase, PurchaseService $service): RedirectResponse
    {
        $branch = $this->guard->sameBranch($request, $purchase, self::OTHER_BRANCH_MESSAGE);
        $token = new PurchaseSaveToken($request->user(), $request->saveToken());

        if (! $token->claim()) {
            return $this->repeated($purchase, $token);
        }

        try {
            $service->receive($request->user(), $branch, $purchase, $request->input());
        } catch (PurchaseRuleViolation $violation) {
            $token->release();

            return $this->rejected($purchase, $violation);
        } catch (Throwable $failure) {
            $token->release();

            throw $failure;
        }

        // Only now, after the commit, is the token remembered as used.
        $token->markSaved($purchase->id);

        return redirect()->route('purchases.show', $purchase)->with('toast', ['type' => 'success', 'message' => 'Stock received successfully.']);
    }

    /**
     * A rule refused the receive. A purchase that is no longer a receivable Draft of this branch is shown where it can
     * still be seen; anything else goes back to the form with every typed row: a message for one item shows under that
     * item and under the cards, any other at the top of the form.
     */
    private function rejected(Purchase $purchase, PurchaseRuleViolation $violation): RedirectResponse
    {
        $message = $violation->getMessage();

        if ($message === PurchaseService::NOT_RECEIVABLE_MESSAGE) {
            return redirect()->route('purchases.show', $purchase)->with('toast', ['type' => 'warning', 'message' => $message]);
        }

        if ($message === PurchaseService::OTHER_BRANCH_MESSAGE) {
            return redirect()->route('purchases.index')->with('toast', ['type' => 'warning', 'message' => self::OTHER_BRANCH_MESSAGE]);
        }

        $field = $violation->field ?? 'form';
        $errors = str_starts_with($field, 'items.') ? [$field => $message, 'receive' => $message] : [$field => $message];

        return back()->withInput()->withErrors($errors);
    }

    /**
     * The token was already claimed. If it received this purchase, go there; if the first request is still saving, say
     * so. Never a second receive.
     */
    private function repeated(Purchase $purchase, PurchaseSaveToken $token): RedirectResponse
    {
        if ($token->savedPurchaseId() === $purchase->id) {
            return redirect()->route('purchases.show', $purchase)->with('toast', ['type' => 'info', 'message' => 'This purchase was already received.']);
        }

        return back()->withInput()->withErrors(['form' => 'This delivery is already being received. Wait a moment, then open the purchase before trying again.']);
    }

    /**
     * The batch rows to show per item: what was typed when a save failed (only for items that still exist), else one row
     * with the ordered quantity and an EMPTY expiry date (plan D17, decision 3: no default expiry). Every value is plain
     * text: old input from a hand-made request is never printed as an array.
     *
     * @return array<int, list<array{batch_number: string, quantity_received: string, manufacture_date: string, expiry_date: string}>>
     */
    private function rows(Purchase $purchase): array
    {
        $old = old('items');
        $text = fn (mixed $row, string $key): string => is_array($row) && is_scalar($row[$key] ?? null) ? (string) $row[$key] : '';

        return $purchase->items->mapWithKeys(function (PurchaseItem $item) use ($old, $text): array {
            $typed = is_array($old) && is_array($old[$item->id] ?? null) && is_array($old[$item->id]['batches'] ?? null) ? $old[$item->id]['batches'] : null;

            if ($typed !== null && $typed !== []) {
                return [$item->id => array_map(fn (mixed $row): array => [
                    'batch_number' => $text($row, 'batch_number'),
                    'quantity_received' => $text($row, 'quantity_received'),
                    'manufacture_date' => $text($row, 'manufacture_date'),
                    'expiry_date' => $text($row, 'expiry_date'),
                ], array_slice(array_values($typed), 0, ReceivingFieldRules::MAX_BATCHES_PER_ITEM))];
            }

            return [$item->id => [['batch_number' => '', 'quantity_received' => (string) $item->quantity_ordered, 'manufacture_date' => '', 'expiry_date' => '']]];
        })->all();
    }
}

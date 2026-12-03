<?php

namespace App\Http\Controllers;

use App\Enums\RecordStatus;
use App\Exceptions\SaleRuleViolation;
use App\Http\Requests\DispensePrescriptionRequest;
use App\Models\Medicine;
use App\Models\Prescription;
use App\Models\Receipt;
use App\Services\SaleCheckoutService;
use App\Support\CurrentStock;
use App\Support\Money;
use App\Support\PrescriptionBranchGuard;
use App\Support\PrescriptionFieldRules;
use App\Support\SaleCheckoutToken;
use App\Support\SaleFieldRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Throwable;

/**
 * Dispense Prescription (L14, plan D23): the frozen prescriptionPos() page and its Complete Sale. Dispensing IS a sale:
 * the post goes to SaleCheckoutService::dispense(), the same checkout as the Point of Sale with the prescription's customer
 * and items as the cart, and ends on the receipt like any sale. Nothing here writes.
 */
class PrescriptionDispensingController extends Controller
{
    public function __construct(private readonly PrescriptionBranchGuard $guard) {}

    public function create(Request $request, Prescription $prescription): View|RedirectResponse
    {
        Gate::authorize('dispense', $prescription);

        $this->guard->sameBranch($request, $prescription);

        $prescription->load(['customer:id,name,status', 'items.medicine:id,name,strength,status,selling_price']);

        $problem = $this->unavailableReason($prescription);

        if ($problem !== null) {
            return redirect()->route('prescriptions.show', $prescription)->with('toast', ['type' => 'warning', 'message' => $problem]);
        }

        $stock = $this->saleableStock($request, $prescription);
        $lines = $prescription->items->map(fn ($item): array => [
            'name' => $item->medicine->name,
            'quantity' => $item->quantity,
            'price_cents' => Money::toCents($item->medicine->selling_price),
            'line_cents' => $item->quantity * Money::toCents($item->medicine->selling_price),
            'available' => $stock[$item->medicine_id] ?? 0,
        ]);

        return view('prescriptions.dispense', [
            'prescription' => $prescription,
            'lines' => $lines,
            'totalCents' => $lines->sum('line_cents'),
            'short' => $lines->contains(fn (array $line): bool => $line['available'] < $line['quantity']),
            'fingerprint' => PrescriptionFieldRules::fingerprint($prescription->customer_id, $prescription->items),
            'token' => SaleCheckoutToken::issue(),
        ]);
    }

    public function store(DispensePrescriptionRequest $request, Prescription $prescription, SaleCheckoutService $service): RedirectResponse
    {
        $branch = $this->guard->sameBranch($request, $prescription);

        // The same one-time token as the Point of Sale: a double submit never sells twice.
        $token = new SaleCheckoutToken($request->user(), (string) $request->input('form_token'));

        if (! $token->claim()) {
            $saleId = $token->savedSaleId();

            return $saleId !== null
                ? $this->completed($request, $saleId, 'info', SaleFieldRules::ALREADY_COMPLETED_MESSAGE)
                : $this->refused($request, $prescription, SaleFieldRules::IN_PROGRESS_MESSAGE);
        }

        try {
            $sale = $service->dispense($request->user(), $branch, $prescription, $request->all());
        } catch (SaleRuleViolation $violation) {
            $token->release();

            return $this->refused($request, $prescription, $violation->getMessage());
        } catch (Throwable $failure) {
            $token->release();

            throw $failure;
        }

        $token->markSaved($sale->id);

        return $this->completed($request, $sale->id, 'success', SaleFieldRules::SUCCESS_MESSAGE);
    }

    /**
     * The frozen preparePrescriptionDispensing() checks, in its order, on plain reads (the checkout checks them again
     * on locked rows). Another branch's prescription never gets here (the branch guard).
     */
    private function unavailableReason(Prescription $prescription): ?string
    {
        return match (true) {
            ! $prescription->isOpen() => PrescriptionFieldRules::NOT_DISPENSABLE_MESSAGE,
            $prescription->completedSale()->exists() => PrescriptionFieldRules::ALREADY_DISPENSED_MESSAGE,
            $prescription->items->isEmpty() => PrescriptionFieldRules::NOTHING_TO_DISPENSE_MESSAGE,
            $prescription->customer_id !== null && $prescription->customer?->status !== RecordStatus::Active => PrescriptionFieldRules::DISPENSE_CUSTOMER_MESSAGE,
            $prescription->items->contains(fn ($item): bool => $item->medicine?->status !== RecordStatus::Active) => PrescriptionFieldRules::DISPENSE_MEDICINE_MESSAGE,
            default => null,
        };
    }

    /**
     * Saleable units per prescribed medicine in the active branch (the Current Stock figure).
     *
     * @return array<int, int>
     */
    private function saleableStock(Request $request, Prescription $prescription): array
    {
        $stock = CurrentStock::forRequest($request);

        return $stock->addTo(Medicine::forOrganization($stock->organizationId)->whereIn('medicines.id', $prescription->items->pluck('medicine_id')->all()))
            ->get()
            ->mapWithKeys(fn (Medicine $medicine): array => [$medicine->id => (int) $medicine->saleable_stock])
            ->all();
    }

    /** After the sale: its receipt page, as after any checkout (Sale Details only if a sale has no receipt row). */
    private function completed(Request $request, int $saleId, string $type, string $message): RedirectResponse
    {
        $receiptId = Receipt::forOrganization($request->user()->organization_id)->where('sale_id', $saleId)->value('id');

        return ($receiptId !== null ? redirect()->route('receipts.show', $receiptId) : redirect()->route('sales.show', $saleId))
            ->with('toast', ['type' => $type, 'message' => $message]);
    }

    /** Back to the dispensing page with the payment refilled and the one message in #posError. */
    private function refused(Request $request, Prescription $prescription, string $message): RedirectResponse
    {
        return redirect()->route('prescriptions.dispense', $prescription)
            ->withInput($request->only(['payment_method', 'amount_paid']))
            ->withErrors(['checkout' => $message]);
    }
}

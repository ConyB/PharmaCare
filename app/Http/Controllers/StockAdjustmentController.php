<?php

namespace App\Http\Controllers;

use App\Enums\MovementType;
use App\Exceptions\StockAdjustmentRuleViolation;
use App\Http\Requests\StoreOpeningStockRequest;
use App\Http\Requests\StoreStockAdjustmentRequest;
use App\Models\Branch;
use App\Models\Medicine;
use App\Models\StockMovement;
use App\Services\StockAdjustmentService;
use App\Support\ActiveBranch;
use App\Support\StockAdjustmentFieldRules;
use App\Support\StockAdjustmentToken;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Throwable;

/**
 * The Stock Details modals (L11B): Adjust / Write Off and Record Opening Stock. Administrator only (role middleware, then the policy in the Form
 * Request). The controller claims the one-time token, calls StockAdjustmentService and answers; every rule is in
 * StockAdjustmentFieldRules and the service.
 */
class StockAdjustmentController extends Controller
{
    public function store(StoreStockAdjustmentRequest $request, Medicine $medicine, StockAdjustmentService $service): RedirectResponse
    {
        return $this->save($request, $medicine, fn () => $service->adjust($request->user(), $this->branch($request), $medicine, $request->input()), function (StockMovement $movement): string {
            $batch = $movement->batch->batch_number;
            $units = StockAdjustmentFieldRules::units($movement->quantity);

            return match ($movement->movement_type) {
                MovementType::AdjustmentIn => 'Adjustment In recorded: batch '.$batch.', +'.$units.' ('.$movement->reference_number.').',
                MovementType::AdjustmentOut => 'Adjustment Out recorded: batch '.$batch.', −'.$units.' ('.$movement->reference_number.').',
                MovementType::Expired => 'Expired stock written off: batch '.$batch.', '.$units.' ('.$movement->reference_number.').',
                default => 'Damaged stock written off: batch '.$batch.', '.$units.' ('.$movement->reference_number.').',
            };
        });
    }

    public function storeOpeningStock(StoreOpeningStockRequest $request, Medicine $medicine, StockAdjustmentService $service): RedirectResponse
    {
        return $this->save($request, $medicine, fn () => $service->recordOpeningStock($request->user(), $this->branch($request), $medicine, $request->input()),
            fn (StockMovement $movement): string => 'Opening stock recorded: batch '.$movement->batch->batch_number.', '.StockAdjustmentFieldRules::units($movement->quantity).' ('.$movement->reference_number.').');
    }

    /**
     * The token stops the same form from saving twice: claimed only after the Form Request passed, released on every
     * failure, remembered as used only after the commit (so a refused form can be corrected and sent again).
     *
     * @param  Closure(): StockMovement  $work
     * @param  Closure(StockMovement): string  $message
     */
    private function save(Request $request, Medicine $medicine, Closure $work, Closure $message): RedirectResponse
    {
        $token = new StockAdjustmentToken($request->user(), (string) $request->input('form_token'));

        if (! $token->claim()) {
            return $token->savedMovementId() !== null
                ? $this->toDetails($request, $medicine, 'info', 'This stock change was already saved.')
                : back()->withInput()->withErrors(['form' => StockAdjustmentFieldRules::IN_PROGRESS_MESSAGE]);
        }

        try {
            $movement = $work();
        } catch (StockAdjustmentRuleViolation $violation) {
            $token->release();

            return back()->withInput()->withErrors([$violation->field ?? 'form' => $violation->getMessage()]);
        } catch (Throwable $failure) {
            $token->release();

            throw $failure;
        }

        $token->markSaved($movement->id);

        return $this->toDetails($request, $medicine, 'success', $message($movement));
    }

    /** Back to Stock Details on the batch page the form was opened from (a page past the end goes to the last one). */
    private function toDetails(Request $request, Medicine $medicine, string $type, string $message): RedirectResponse
    {
        $page = $request->input('page');
        $parameters = is_string($page) && preg_match('/^[2-9]$|^[1-9][0-9]{1,5}$/', $page) === 1 ? ['medicine' => $medicine, 'page' => $page] : ['medicine' => $medicine];

        return redirect()->route('stock.show', $parameters)->with('toast', ['type' => $type, 'message' => $message]);
    }

    private function branch(Request $request): Branch
    {
        $branch = app(ActiveBranch::class)->current($request);
        abort_if($branch === null, 403);

        return $branch;
    }
}

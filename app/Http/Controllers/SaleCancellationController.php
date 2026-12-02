<?php

namespace App\Http\Controllers;

use App\Exceptions\SaleCancellationRuleViolation;
use App\Http\Requests\CancelSaleRequest;
use App\Models\Sale;
use App\Services\SaleCancellationService;
use App\Support\SaleBranchGuard;
use App\Support\SaleCancellationFieldRules;
use Illuminate\Http\RedirectResponse;

/**
 * Cancel Sale on Sale Details (L12B, plan D21): the Administrator only (role middleware, then SalePolicy::cancel and the
 * branch in the Form Request). The controller calls SaleCancellationService and answers with a redirect to Sale Details
 * (Post/Redirect/Get); every rule is in SaleCancellationFieldRules and the service.
 */
class SaleCancellationController extends Controller
{
    public function store(CancelSaleRequest $request, Sale $sale, SaleBranchGuard $guard, SaleCancellationService $service): RedirectResponse
    {
        $branch = $guard->sameBranch($request, $sale);

        try {
            $service->cancel($request->user(), $branch, $sale, $request->only(['reason', 'note', 'form_complete']));
        } catch (SaleCancellationRuleViolation $violation) {
            // "Already cancelled" and "not today": the page has no modal any more, so a warning toast says why.
            if ($violation->toast) {
                return redirect()->route('sales.show', $sale)->with('toast', ['type' => 'warning', 'message' => $violation->getMessage()]);
            }

            // Anything else reopens the modal with what was typed and the message (forms.js, the shared toast partial).
            return back()->withInput()->withErrors([$violation->field ?? 'form' => $violation->getMessage()]);
        }

        return redirect()->route('sales.show', $sale)->with('toast', ['type' => 'success', 'message' => SaleCancellationFieldRules::SUCCESS_MESSAGE]);
    }
}

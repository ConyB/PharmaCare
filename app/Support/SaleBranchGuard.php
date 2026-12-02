<?php

namespace App\Support;

use App\Models\Branch;
use App\Models\Sale;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;

/**
 * Sales are branch-owned (plan D20 decision 7): Sales History and Sale Details work in the ACTIVE branch only, for every
 * role (ActiveBranch decides it, never the browser). The PurchaseBranchGuard pattern: another branch's sale is a 404; an
 * Administrator, who can switch branch, is told it belongs to another branch, with no data of the sale.
 */
class SaleBranchGuard
{
    public const OTHER_BRANCH_MESSAGE = 'This sale belongs to another branch. Switch branch context to view it.';

    public function __construct(private readonly ActiveBranch $activeBranch) {}

    /** The active branch (EnsureUserIsActive already signs out a user without one; the 403 is only a guard). */
    public function branch(Request $request): Branch
    {
        $branch = $this->activeBranch->current($request);

        abort_if($branch === null, 403);

        return $branch;
    }

    /**
     * A sale may only be opened in its own branch. Another organization's sale never gets here (binding 404). For a
     * Pharmacist or Cashier another branch's sale looks exactly like one that does not exist.
     */
    public function sameBranch(Request $request, Sale $sale): Branch
    {
        $branch = $this->branch($request);

        if ($sale->branch_id !== $branch->id) {
            if ($request->user()->isAdministrator()) {
                throw new HttpResponseException(response()->view('sales.unavailable', [
                    'icon' => 'file-question',
                    'heading' => 'Sale unavailable.',
                    'message' => self::OTHER_BRANCH_MESSAGE,
                ], 404));
            }

            abort(404);
        }

        return $branch;
    }
}

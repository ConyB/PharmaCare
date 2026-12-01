<?php

namespace App\Support;

use App\Models\Branch;
use App\Models\Purchase;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;

/**
 * Purchases are branch-owned: a purchase page works in the ACTIVE branch only (ActiveBranch decides it, never the browser).
 * Used by the controller and by the Edit Form Request, so a purchase of another branch is refused before anything about
 * it is validated or shown.
 */
class PurchaseBranchGuard
{
    public function __construct(private readonly ActiveBranch $activeBranch) {}

    /**
     * The active branch. EnsureUserIsActive already signs out a user whose organization has no active branch, so the 403
     * below is only a guard that a later change to that middleware must not silently remove.
     */
    public function branch(Request $request): Branch
    {
        $branch = $this->activeBranch->current($request);

        abort_if($branch === null, 403);

        return $branch;
    }

    /**
     * A purchase may only be used in its own branch. Another branch's purchase is a plain 404 for a Pharmacist. An
     * Administrator (who can switch branch) is told that it belongs to another branch, with no data of the record: not
     * its reference, supplier, branch name or amounts. Another organization's purchase never gets here (binding 404).
     */
    public function sameBranch(Request $request, Purchase $purchase, string $message = 'This purchase belongs to another branch. Switch branch context to view it.'): Branch
    {
        $branch = $this->branch($request);

        if ($purchase->branch_id !== $branch->id) {
            if ($request->user()->isAdministrator()) {
                throw new HttpResponseException(response()->view('procurement.purchases.unavailable', [
                    'message' => $message,
                ], 404));
            }

            abort(404);
        }

        return $branch;
    }
}

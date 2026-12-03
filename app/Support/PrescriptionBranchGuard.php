<?php

namespace App\Support;

use App\Models\Branch;
use App\Models\Prescription;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;

/**
 * Prescriptions are branch-owned (L14, plan D23): every prescription page works in the ACTIVE branch only (ActiveBranch
 * decides it, never the browser). The SaleBranchGuard pattern: another branch's prescription is a 404; an Administrator,
 * who can switch branch, is told it belongs to another branch, with no data of the prescription. Used by the controllers
 * and by the Edit and Dispense Form Requests, so another branch's prescription is refused before anything is validated.
 */
class PrescriptionBranchGuard
{
    public const OTHER_BRANCH_MESSAGE = 'This prescription belongs to another branch. Switch branch context to view it.';

    public function __construct(private readonly ActiveBranch $activeBranch) {}

    /** The active branch (EnsureUserIsActive already signs out a user without one; the 403 is only a guard). */
    public function branch(Request $request): Branch
    {
        $branch = $this->activeBranch->current($request);

        abort_if($branch === null, 403);

        return $branch;
    }

    /** A prescription may only be used in its own branch. Another organization's never gets here (binding 404). */
    public function sameBranch(Request $request, Prescription $prescription): Branch
    {
        $branch = $this->branch($request);

        if ($prescription->branch_id !== $branch->id) {
            if ($request->user()->isAdministrator()) {
                throw new HttpResponseException(response()->view('sales.unavailable', [
                    'icon' => 'file-question',
                    'heading' => 'Prescription unavailable.',
                    'message' => self::OTHER_BRANCH_MESSAGE,
                    'backRoute' => 'prescriptions.index',
                    'backLabel' => 'Back to Prescriptions',
                    'title' => 'Prescriptions',
                ], 404));
            }

            abort(404);
        }

        return $branch;
    }
}

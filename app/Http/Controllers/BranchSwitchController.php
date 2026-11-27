<?php

namespace App\Http\Controllers;

use App\Http\Requests\SwitchBranchRequest;
use App\Support\ActiveBranch;
use Illuminate\Http\RedirectResponse;

class BranchSwitchController extends Controller
{
    public function update(SwitchBranchRequest $request, ActiveBranch $activeBranch): RedirectResponse
    {
        $branch = $request->branch();

        $activeBranch->switchTo($request, $branch);

        return back()->with('toast', [
            'type' => 'success',
            'message' => 'Now working in '.$branch->name.'.',
        ]);
    }
}

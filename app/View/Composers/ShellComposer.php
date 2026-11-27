<?php

namespace App\View\Composers;

use App\Support\ActiveBranch;
use App\Support\Brand;
use App\Support\Navigation;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Gives the shared layout everything it shows: the brand, the role's sidebar,
 * the current user and the active branch.
 */
class ShellComposer
{
    public function __construct(
        private Request $request,
        private ActiveBranch $activeBranch,
    ) {}

    public function compose(View $view): void
    {
        $user = $this->request->user();

        $view->with([
            'currentUser' => $user,
            'brand' => Brand::forOrganization($user->organization_id),
            'navigationGroups' => Navigation::forRole($user->roleCode()),
            'activeBranch' => $this->activeBranch->current($this->request),
            'switchableBranches' => $this->activeBranch->switchable($user),
        ]);
    }
}

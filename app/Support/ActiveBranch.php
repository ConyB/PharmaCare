<?php

namespace App\Support;

use App\Enums\RecordStatus;
use App\Models\Branch;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * Decides which branch the signed-in user is working in. Every later module asks
 * this class and never reads a branch from the browser.
 *
 * - Pharmacist and Cashier: always their assigned branch.
 * - Administrator: the branch chosen in the session if it is still an active branch
 *   of their own organization, else their assigned branch if active, else the
 *   organization's active main branch.
 *
 * "All Branches" is a reporting scope, not a branch, and never comes from here.
 */
class ActiveBranch
{
    public const SESSION_KEY = 'active_branch_id';

    public function current(Request $request): ?Branch
    {
        $user = $request->user();

        if (! $user instanceof User) {
            return null;
        }

        if (! $request->attributes->has('active_branch')) {
            $chosen = $request->hasSession() ? $request->session()->get(self::SESSION_KEY) : null;
            $request->attributes->set('active_branch', $this->branchFor($user, $chosen));
        }

        return $request->attributes->get('active_branch');
    }

    /**
     * The branches an Administrator may switch to: active branches of their organization.
     *
     * @return Collection<int, Branch>
     */
    public function switchable(User $user): Collection
    {
        if (! $user->isAdministrator()) {
            return new Collection;
        }

        return Branch::forOrganization($user->organization_id)
            ->where('status', RecordStatus::Active)
            ->orderByDesc('is_main')
            ->orderBy('name')
            ->get();
    }

    /**
     * Store an Administrator's choice. The caller has already validated it.
     */
    public function switchTo(Request $request, Branch $branch): void
    {
        $request->session()->put(self::SESSION_KEY, $branch->getKey());
        $request->attributes->remove('active_branch');
    }

    public function forget(Request $request): void
    {
        $request->session()->forget(self::SESSION_KEY);
        $request->attributes->remove('active_branch');
    }

    /**
     * The branch this user works in, given the Administrator's session choice (if any).
     * Null means the user has no usable branch.
     */
    public function branchFor(User $user, mixed $chosenBranchId = null): ?Branch
    {
        if (! $user->isAdministrator()) {
            return $this->activeBranchOf($user, $user->branch_id);
        }

        return $this->activeBranchOf($user, $chosenBranchId)
            ?? $this->activeBranchOf($user, $user->branch_id)
            ?? Branch::forOrganization($user->organization_id)
                ->where('status', RecordStatus::Active)
                ->where('is_main', true)
                ->first();
    }

    private function activeBranchOf(User $user, mixed $branchId): ?Branch
    {
        if (! is_numeric($branchId)) {
            return null;
        }

        return Branch::forOrganization($user->organization_id)
            ->where('status', RecordStatus::Active)
            ->find((int) $branchId);
    }
}

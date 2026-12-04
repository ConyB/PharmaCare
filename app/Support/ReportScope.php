<?php

namespace App\Support;

use App\Enums\RecordStatus;
use App\Models\Branch;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * The branches a report covers (L17, plan D26 decision 3), decided in ONE place: "Current Branch" (the active branch, for
 * every role) or "All Branches" (the Administrator only). "All Branches" is a reporting scope, never a branch: it is a list
 * of real branches, each measured by its own CurrentStock, and it never changes the active branch in the top bar.
 */
class ReportScope
{
    /**
     * @param  Collection<int, Branch>  $branches  the branches of the scope, ordered by name then id
     */
    private function __construct(
        public readonly CurrentStock $stock,
        public readonly bool $allBranches,
        public readonly Collection $branches,
    ) {}

    /**
     * The scope of this request. $stock is the request's one CurrentStock (the active branch and the one "today").
     */
    public static function fromRequest(Request $request, CurrentStock $stock): self
    {
        // Only the Administrator may widen a report. A Pharmacist's (or anyone else's) `scope=all` is ignored like any
        // unknown filter value: a user restricted to one branch must never see branches combined (AGENTS.md section 40,
        // ROLE_PERMISSION_MATRIX.md section 25). It is not an error, just the current branch.
        $allBranches = $request->user()->isAdministrator() && ListFilter::text('scope') === 'all';

        // All Branches = EVERY branch of the organization, Active and Inactive (an inactive branch may still hold stock),
        // so its totals always equal the sum of the branch reports. Another organization's branches never appear.
        $branches = $allBranches
            ? Branch::forOrganization($stock->organizationId)->orderBy('name')->orderBy('id')->get()
            : collect([$stock->branch]);

        return new self($stock, $allBranches, $branches);
    }

    /**
     * One CurrentStock per branch of the scope, keyed like $branches (0, 1, 2...). They all share the request's "today" and
     * warning days (CurrentStock::forBranch()), so a report built across midnight never mixes two dates.
     *
     * @return Collection<int, CurrentStock>
     */
    public function stocks(): Collection
    {
        return $this->branches->map(fn (Branch $branch): CurrentStock => $branch->is($this->stock->branch) ? $this->stock : $this->stock->forBranch($branch));
    }

    /** The print header's Scope: "All Branches" or the branch name. */
    public function label(): string
    {
        return $this->allBranches ? 'All Branches' : $this->stock->branch->name;
    }

    /** A branch's name in a report row, with "(Inactive)" for an inactive branch. */
    public function branchLabel(int $branchId): string
    {
        $branch = $this->branches->firstWhere('id', $branchId);

        return $branch->name.($branch->status === RecordStatus::Inactive ? ' (Inactive)' : '');
    }

    /** Whether a row belongs to the active branch (the only branch whose Stock Details page can be opened). */
    public function isActiveBranch(int $branchId): bool
    {
        return $branchId === $this->stock->branch->id;
    }

    /**
     * The query value that keeps the scope on the tabs (the filters and the pager keep it through the query string).
     *
     * @return array<string, string>
     */
    public function query(): array
    {
        return $this->allBranches ? ['scope' => 'all'] : [];
    }
}

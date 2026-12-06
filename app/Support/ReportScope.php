<?php

namespace App\Support;

use App\Enums\RecordStatus;
use App\Models\Branch;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * The branches a report covers (L17, plan D26 decision 3), decided in ONE place: "Current Branch" (the active branch, for
 * every role) or "All Branches" (the Administrator only). "All Branches" is a reporting scope, never a branch: it is a list
 * of real branches, each measured by its own CurrentStock, and it never changes the active branch in the top bar.
 */
class ReportScope
{
    /** The frozen reports.js PAGE_SIZE. */
    public const PER_PAGE = 8;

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

    /**
     * The Branch cell of an export row (L17C). Branch is ALWAYS the first column of a file, Current Branch included
     * (deliberate difference, D26): a file opened later, or pasted next to another branch's file, still says whose rows
     * these are.
     */
    public function branchOf(Model $row): string
    {
        return $this->branchLabel((int) $row->report_branch_id);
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

    /** The scope in an export's file name (L17C): never a branch name, which can hold any character. */
    public function slug(): string
    {
        return $this->allBranches ? 'all-branches' : 'current-branch';
    }

    /**
     * One page of a report's rows (a combined() query), sorted and paged by MySQL: 8 rows, the query string kept.
     *
     * @param  Builder  $rows  a report's ...Rows() query
     */
    public function page(Builder $rows): LengthAwarePaginator
    {
        return $rows->paginate(self::PER_PAGE)->withQueryString();
    }

    /**
     * Every row of the scope as ONE sorted query, not paged: a report's page reads 8 of them (page()), its CSV export
     * (L17C) reads them all. Each branch's query is marked with its branch and the branch's place in the scope (name, then id), the
     * queries are combined with UNION ALL inside FROM (...) AS report_rows, and the outer query sorts by $order, then the
     * branch. PHP never receives more than it asks for.
     *
     * Combining drops each branch query's own ORDER BY (an ORDER BY inside a UNION part has no effect), so $order must
     * repeat the module page's order; each caller names the method or page it copies, and the reports' order tests compare
     * with the module pages row for row.
     *
     * @param  Collection<int, Builder>  $parts  one query per branch, in the order of the scope's branches
     * @param  Builder  $outer  an empty query of the rows' model, with its casts and eager loads
     * @param  list<string>  $order  the columns of the module page's order
     * @param  'asc'|'desc'  $direction  the direction of those columns
     */
    public function combined(Collection $parts, Builder $outer, array $order, string $direction = 'asc'): Builder
    {
        $union = null;

        foreach ($parts->values() as $position => $part) {
            $part->reorder()->selectRaw('? AS report_branch_id, ? AS report_branch_position', [$this->branches[$position]->id, $position]);
            $union = $union === null ? $part : $union->unionAll($part);
        }

        // Current Branch goes through the same wrapper on purpose: with one part MySQL merges report_rows into the outer
        // query, so the plan is the module page's own (EXPLAIN in plan D26).
        $outer->fromSub($union, 'report_rows');

        foreach ($order as $column) {
            $outer->orderBy($column, $direction);
        }

        // The branch position is ALWAYS ascending, whatever $direction is: it only puts equal rows of different branches in
        // the scope's branch order (name, then id), the order of the Branch column everywhere else.
        return $outer->orderBy('report_branch_position');
    }
}

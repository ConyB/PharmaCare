<?php

namespace App\Http\Controllers;

use App\Enums\RecordStatus;
use App\Exceptions\BranchRuleViolation;
use App\Http\Requests\StoreBranchRequest;
use App\Http\Requests\UpdateBranchRequest;
use App\Models\Branch;
use App\Services\BranchService;
use App\Support\ListFilter;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Administration > Branches. The controller only authorizes, calls the service and answers;
 * the business rules (one main branch, deactivation guards) live in BranchService.
 */
class BranchController extends Controller
{
    private const PER_PAGE = 5;

    public function index(Request $request): View|RedirectResponse
    {
        Gate::authorize('viewAny', Branch::class);

        $organizationId = $request->user()->organization_id;
        $search = ListFilter::text('search');
        $status = ListFilter::status();

        $branches = Branch::forOrganization($organizationId)
            ->withCount([
                'users', // every assigned user, as the Details modal says
                'users as active_users_count' => fn (Builder $users) => $users->where('status', RecordStatus::Active),
            ])
            ->when($search !== '', function (Builder $query) use ($search) {
                $like = ListFilter::like($search);
                $query->where(fn (Builder $match) => $match
                    ->where('name', 'like', $like)
                    ->orWhere('code', 'like', $like)
                    ->orWhere('address', 'like', $like)
                    ->orWhere('phone', 'like', $like));
            })
            ->when($status, fn (Builder $query, RecordStatus $wanted) => $query->where('status', $wanted))
            ->orderByDesc('is_main')
            ->orderBy('name')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        // A page number past the end (for example after filtering) goes to the last real page.
        if ($branches->isEmpty() && $branches->total() > 0) {
            // Keep the flashed toast (and old input) alive for the page we are redirected to.
            $request->session()->reflash();

            return redirect()->to($branches->url($branches->lastPage()));
        }

        return view('administration.branches.index', [
            'branches' => $branches,
            'hasAnyBranch' => $this->hasAnyBranch($branches, $organizationId),
            'failedBranch' => $this->failedEditBranch($organizationId),
        ]);
    }

    public function store(StoreBranchRequest $request, BranchService $service): RedirectResponse
    {
        try {
            $service->create($request->user()->organization_id, $request->branchData(), $request->isMain() ?? false);
        } catch (BranchRuleViolation $violation) {
            return $this->refuseForm($violation);
        }

        return $this->done('Branch added successfully.');
    }

    public function update(UpdateBranchRequest $request, Branch $branch, BranchService $service): RedirectResponse
    {
        try {
            $saved = $service->update($branch, $request->branchData(), $request->isMain());
        } catch (BranchRuleViolation $violation) {
            return $this->refuseForm($violation);
        }

        return $this->done($saved->wasChanged('is_main') ? 'Main branch updated successfully.' : 'Branch updated successfully.');
    }

    public function deactivate(Branch $branch, BranchService $service): RedirectResponse
    {
        Gate::authorize('changeStatus', $branch);

        try {
            $changed = $service->deactivate($branch);
        } catch (BranchRuleViolation $violation) {
            // A refusal by a business rule is a warning (the frozen screen does this; plan decision D10).
            return back()->with('toast', ['type' => 'warning', 'message' => $violation->getMessage()]);
        }

        return $changed
            ? $this->done('Branch deactivated successfully.')
            : back()->with('toast', ['type' => 'info', 'message' => 'This branch is already inactive.']);
    }

    public function activate(Branch $branch, BranchService $service): RedirectResponse
    {
        Gate::authorize('changeStatus', $branch);

        try {
            $changed = $service->activate($branch);
        } catch (BranchRuleViolation $violation) {
            return back()->with('toast', ['type' => 'warning', 'message' => $violation->getMessage()]);
        }

        return $changed
            ? $this->done('Branch activated successfully.')
            : back()->with('toast', ['type' => 'info', 'message' => 'This branch is already active.']);
    }

    /**
     * Success: the toast is flashed only now, after the service has committed.
     */
    private function done(string $message): RedirectResponse
    {
        return back()->with('toast', ['type' => 'success', 'message' => $message]);
    }

    /**
     * A rule refused an Add / Edit form: go back to the same modal with the message under its field and the typed values.
     */
    private function refuseForm(BranchRuleViolation $violation): RedirectResponse
    {
        return back()->withInput()->withErrors([$violation->field => $violation->getMessage()]);
    }

    /**
     * "No branches at all" and "no match for the filters" are different empty states.
     *
     * @param  LengthAwarePaginator<int, Branch>  $branches
     */
    private function hasAnyBranch(LengthAwarePaginator $branches, int $organizationId): bool
    {
        return $branches->isNotEmpty() || Branch::forOrganization($organizationId)->exists();
    }

    /**
     * After a failed Edit the page reopens the edit modal; its display-only state (status, main lock)
     * must come from the saved record, not from what the browser sent back.
     */
    private function failedEditBranch(int $organizationId): ?Branch
    {
        if (old('_modal') !== 'branch-edit' || ! is_numeric(old('_record'))) {
            return null;
        }

        return Branch::forOrganization($organizationId)->find((int) old('_record'));
    }
}

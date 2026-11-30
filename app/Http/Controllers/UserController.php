<?php

namespace App\Http\Controllers;

use App\Enums\RoleCode;
use App\Models\Branch;
use App\Models\Role;
use App\Models\User;
use App\Support\ListFilter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Administration > Users & Staff. The list is one page; Details, Add and Edit are modals on it (as in the frozen
 * screen). The controller authorizes, reads and answers; the rules that need a transaction live in UserService.
 */
class UserController extends Controller
{
    private const PER_PAGE = 6;

    public function index(Request $request): View|RedirectResponse
    {
        Gate::authorize('viewAny', User::class);

        $organizationId = $request->user()->organization_id;

        $roles = Role::query()->get()->sortBy(fn (Role $role): int => array_search($role->code, RoleCode::cases(), true))->values();
        $branches = Branch::forOrganization($organizationId)->orderByDesc('is_main')->orderBy('name')->get();

        // Anything that is not a real role code or one of this organization's branches counts as "all".
        $search = ListFilter::text('search');
        $status = ListFilter::status();
        $role = $roles->firstWhere('code', RoleCode::tryFrom(ListFilter::text('role')));
        $branch = $this->branchFilter($branches);

        $users = User::forOrganization($organizationId)
            ->with(['role', 'branch'])
            ->when($search !== '', function (Builder $query) use ($search) {
                $like = ListFilter::like($search);
                $query->where(fn (Builder $match) => $match
                    ->where('name', 'like', $like)
                    ->orWhere('email', 'like', $like)
                    ->orWhere('username', 'like', $like));
            })
            ->when($role, fn (Builder $query, Role $wanted) => $query->where('role_id', $wanted->id))
            // An Administrator is organization-wide, so a branch filter lists only the staff assigned to that branch.
            ->when($branch, fn (Builder $query, Branch $wanted) => $query
                ->where('branch_id', $wanted->id)
                ->where('role_id', '!=', $roles->firstWhere('code', RoleCode::Admin)?->id))
            ->when($status, fn (Builder $query, $wanted) => $query->where('status', $wanted))
            ->orderBy('name')
            ->orderBy('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        // A page number past the end (for example after filtering) goes to the last real page.
        if ($users->isEmpty() && $users->total() > 0) {
            $request->session()->reflash();

            return redirect()->to($users->url($users->lastPage()));
        }

        return view('administration.users.index', [
            'users' => $users,
            'roles' => $roles,
            'branches' => $branches,
            'selectedRole' => $role?->code->value ?? 'all',
            'selectedBranch' => $branch?->id ?? 'all',
            // The Reset Filters button shows only while a filter really narrows the list.
            'filtersActive' => $search !== '' || $role !== null || $branch !== null || $status !== null,
        ]);
    }

    /**
     * @param  Collection<int, Branch>  $branches  the organization's branches
     */
    private function branchFilter(Collection $branches): ?Branch
    {
        $value = ListFilter::text('branch');

        return ctype_digit($value) ? $branches->firstWhere('id', (int) $value) : null;
    }
}

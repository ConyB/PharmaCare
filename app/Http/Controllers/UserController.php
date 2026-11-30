<?php

namespace App\Http\Controllers;

use App\Enums\RoleCode;
use App\Exceptions\UserRuleViolation;
use App\Http\Requests\StoreUserRequest;
use App\Http\Requests\UpdateUserRequest;
use App\Models\Branch;
use App\Models\Role;
use App\Models\User;
use App\Services\UserService;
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
            'failedUser' => $this->failedEditUser($organizationId),
        ]);
    }

    public function store(StoreUserRequest $request, UserService $service): RedirectResponse
    {
        try {
            $service->create(
                $request->user(), $request->userData(), $request->roleCode(), $request->branchId(), (string) $request->newPassword(), $request->status(),
            );
        } catch (UserRuleViolation $violation) {
            return $this->refuseForm($request, $violation);
        }

        return $this->done('User added successfully.');
    }

    public function update(UpdateUserRequest $request, User $user, UserService $service): RedirectResponse
    {
        try {
            $service->update($request->user(), $user, $request->userData(), $request->roleCode(), $request->branchId(), $request->newPassword());
        } catch (UserRuleViolation $violation) {
            return $this->refuseForm($request, $violation);
        }

        return $this->done('User updated successfully.');
    }

    public function deactivate(User $user, UserService $service): RedirectResponse
    {
        return $this->changeStatus($user, fn () => $service->deactivate(request()->user(), $user), 'User deactivated successfully.', 'This user is already inactive.');
    }

    public function activate(User $user, UserService $service): RedirectResponse
    {
        return $this->changeStatus($user, fn () => $service->activate(request()->user(), $user), 'User activated successfully.', 'This user is already active.');
    }

    /**
     * A refusal by a business rule is a warning toast (the frozen screen does this; plan decision D10). Repeating a
     * request is safe: the service answers false and nothing changes.
     *
     * @param  callable(): bool  $change
     */
    private function changeStatus(User $user, callable $change, string $success, string $already): RedirectResponse
    {
        Gate::authorize('changeStatus', $user);

        try {
            $changed = $change();
        } catch (UserRuleViolation $violation) {
            return back()->with('toast', ['type' => 'warning', 'message' => $violation->getMessage()]);
        }

        return $changed
            ? $this->done($success)
            : back()->with('toast', ['type' => 'info', 'message' => $already]);
    }

    /** Success: the toast is flashed only now, after the service has committed. */
    private function done(string $message): RedirectResponse
    {
        return back()->with('toast', ['type' => 'success', 'message' => $message]);
    }

    /**
     * A rule refused an Add / Edit form: go back to the same modal with what was typed (NEVER the password; a plain
     * withInput() would flash it). A rule about a field shows under that field; a guard (last Administrator, own
     * account) is a warning toast, as the frozen screen does (plan decision D10).
     */
    private function refuseForm(Request $request, UserRuleViolation $violation): RedirectResponse
    {
        $back = back()->withInput($request->except('password'));

        return $violation->field !== null
            ? $back->withErrors([$violation->field => $violation->getMessage()])
            : $back->with('toast', ['type' => 'warning', 'message' => $violation->getMessage()]);
    }

    /**
     * After a failed Edit the page reopens the edit modal; its display-only status must come from the saved record,
     * not from what the browser sent back.
     */
    private function failedEditUser(int $organizationId): ?User
    {
        if (old('_modal') !== 'user-edit' || ! is_numeric(old('_record'))) {
            return null;
        }

        return User::forOrganization($organizationId)->find((int) old('_record'));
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

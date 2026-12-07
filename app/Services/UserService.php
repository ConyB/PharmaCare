<?php

namespace App\Services;

use App\Enums\RecordStatus;
use App\Enums\RoleCode;
use App\Exceptions\UserRuleViolation;
use App\Models\Branch;
use App\Models\Role;
use App\Models\User;
use App\Support\UserFieldRules;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * The user rules that must hold even if two requests arrive at once. Every change runs in ONE transaction that takes
 * the same locks in the same order, so two requests cannot lock in opposite orders (no deadlock):
 *
 *   1. all of the organization's branch rows              (Branch::lockAllOf, the same lock as BranchService, so a
 *                                                            branch cannot be deactivated while a user is being
 *                                                            assigned to it; locked in (organization_id, code) index order)
 *   2. all of the organization's Administrator rows, by id (the acting Administrator is one of them, and the
 *                                                            last-Administrator count is made on exactly these rows)
 *   3. the target user's row, if it is not an Administrator
 *
 * The first statement of the transaction must be the branch lock: MySQL's REPEATABLE READ takes its snapshot at the
 * first plain SELECT, and every later check must see what the previous lock holder committed. With the locks held the
 * rules are checked against the current data, never against what the controller loaded earlier. BranchService locks
 * only branches (the same Branch::lockAllOf, in the same index order) and never user rows, so the two cannot wait for each other in a circle.
 *
 * The Profile methods (L18, plan D27: updateOwnProfile and, for the password, changeOwnPassword) are the exception: they
 * lock ONLY the signed-in user's own row (see updateOwnProfile for why that cannot deadlock with the order above).
 *
 * The Form Requests have validated the field values; this class never trusts the controller for the rules below.
 * It never touches any past record: a user's role, branch or status is not stored anywhere else.
 */
class UserService
{
    public const LAST_ADMINISTRATOR_MESSAGE = 'At least one active Administrator must remain.';

    public const OWN_ACCOUNT_EDIT_MESSAGE = 'You cannot deactivate or change the role of your current account.';

    public const OWN_ACCOUNT_DEACTIVATE_MESSAGE = 'You cannot deactivate your current account.';

    public const ACTIVATE_NEEDS_BRANCH_MESSAGE = 'Assign an active branch before activating this user.';

    /** Profile: the account was deactivated while the form was open (the same words as EnsureUserIsActive). */
    public const OWN_ACCOUNT_UNAVAILABLE_MESSAGE = 'Your account is not available. Contact an administrator.';

    /**
     * @param  array{name: string, email: string, phone: ?string, username: ?string}  $values
     *
     * @throws UserRuleViolation
     * @throws AuthorizationException when the acting Administrator may no longer act
     */
    public function create(User $actor, array $values, RoleCode $role, ?int $branchId, string $password, RecordStatus $status): User
    {
        try {
            return DB::transaction(function () use ($actor, $values, $role, $branchId, $password, $status): User {
                ['branches' => $branches] = $this->lockAndCheckActor($actor);

                $user = new User($values);
                $user->password = $password;
                $user->organization_id = $actor->organization_id;
                $user->role_id = $this->roleId($role);
                $user->branch_id = $this->branchIdFor($role, $branchId, $branches);
                $user->status = $status;
                $user->save();

                return $user;
            });
        } catch (UniqueConstraintViolationException) {
            throw $this->duplicateViolation($values['email']);
        }
    }

    /**
     * Saves only what changed. The status is never read here, so an edit cannot undo a deactivation made while the
     * form was open. $password null keeps the current one.
     *
     * @param  array{name: string, email: string, phone: ?string, username: ?string}  $values
     *
     * @throws UserRuleViolation
     * @throws AuthorizationException when the acting Administrator may no longer act
     */
    public function update(User $actor, User $target, array $values, RoleCode $role, ?int $branchId, ?string $password): User
    {
        try {
            return DB::transaction(function () use ($actor, $target, $values, $role, $branchId, $password): User {
                ['branches' => $branches, 'admins' => $admins, 'target' => $locked] = $this->lockAndCheckActor($actor, $target->id);

                // The prototype's order: the last Administrator first, then the own account.
                if ($locked->isAdministrator() && $role !== RoleCode::Admin) {
                    $this->ensureAnotherActiveAdministrator($admins, $locked, self::LAST_ADMINISTRATOR_MESSAGE);
                }

                if ($locked->is($actor) && $role !== $locked->roleCode()) {
                    throw new UserRuleViolation(self::OWN_ACCOUNT_EDIT_MESSAGE);
                }

                // A password is changed from Profile (L18); the frozen screen let anyone reset their own without the old one.
                if ($locked->is($actor) && $password !== null) {
                    throw new UserRuleViolation('Change your own password from your Profile page.', 'password');
                }

                $locked->fill($values);
                $locked->role_id = $this->roleId($role);
                $locked->branch_id = $this->branchIdFor($role, $branchId, $branches);

                if ($password !== null) {
                    $locked->password = $password;
                    $this->endSessions($locked);
                }

                $locked->save();

                return $locked;
            });
        } catch (UniqueConstraintViolationException) {
            // The target is not its own duplicate: its unchanged email must not be mistaken for the clash (plan D27 fix to D15).
            throw $this->duplicateViolation($values['email'], $target->id);
        }
    }

    /**
     * Profile (L18, plan D27): the signed-in user saves their own name, email, phone and username. Role, branch and
     * status are never passed in, so they can never change here.
     *
     * ONE lock, the user's own row, as the first statement. Nothing else is locked: the role and status do not change,
     * so the last-Administrator count (the reason the other methods lock every Administrator) is not affected. This
     * cannot deadlock with the branches -> Administrators -> target order above: a transaction that holds a single row
     * and then waits for nothing else cannot be part of a circle. Only name, email, phone and username can change, never
     * a foreign key, so InnoDB checks no branch, role or organization row on the save either.
     *
     * Only the columns that differ from the LOCKED row are written (Eloquent's dirty check), so a profile save never
     * touches a role, branch, status, password or remember token an Administrator changed meanwhile. Name, email, phone
     * and username are on both forms: between this form and the Users edit the last save wins (plan D27).
     *
     * @param  array{name: string, email: string, phone: ?string, username: ?string}  $values
     *
     * @throws UserRuleViolation
     */
    public function updateOwnProfile(User $user, array $values): User
    {
        try {
            return DB::transaction(function () use ($user, $values): User {
                $locked = $this->lockOwnRow($user);

                $locked->fill($values);
                $locked->save(); // no query at all when nothing changed

                return $locked;
            }, 3);
        } catch (UniqueConstraintViolationException) {
            throw $this->duplicateViolation($values['email'], $user->id);
        }
    }

    /**
     * Profile > Security (L18, plan D27): the signed-in user changes their own password. The same single lock as
     * updateOwnProfile (and the same reason it cannot deadlock). The session delete below comes after that lock, and
     * deactivate() / update() reach the same rows only after waiting for this user's row, so the two never cross.
     *
     * The current password is checked AGAIN on the locked row: the Form Request checked it before the lock, and an
     * Administrator's reset in between makes the typed one wrong.
     *
     * In the same transaction every OTHER stored session of the user is deleted and the remember-me token changes, so
     * a stolen or forgotten session elsewhere stops working at once. $keepSessionId (this browser's session) is kept; the
     * controller then regenerates its id. Remember-me cookies on every device, this one included, stop working.
     *
     * @throws UserRuleViolation
     */
    public function changeOwnPassword(User $user, string $currentPassword, string $newPassword, string $keepSessionId): void
    {
        DB::transaction(function () use ($user, $currentPassword, $newPassword, $keepSessionId): void {
            $locked = $this->lockOwnRow($user);

            if (! Hash::check($currentPassword, $locked->password)) {
                throw new UserRuleViolation(UserFieldRules::CURRENT_PASSWORD_INCORRECT_MESSAGE, 'current_password');
            }

            $locked->password = $newPassword; // hashed by the model's cast
            $this->endSessions($locked, $keepSessionId);
            $locked->save();
        }, 3);
    }

    /**
     * Activating is safe to repeat: an already active user is left alone (false). Staff come back only onto an
     * ACTIVE branch (read from the rows locked above); an Administrator needs none.
     *
     * @return bool true when the status changed
     *
     * @throws UserRuleViolation
     * @throws AuthorizationException when the acting Administrator may no longer act
     */
    public function activate(User $actor, User $target): bool
    {
        return DB::transaction(function () use ($actor, $target): bool {
            ['branches' => $branches, 'target' => $locked] = $this->lockAndCheckActor($actor, $target->id);

            if ($locked->isActive()) {
                return false;
            }

            if (! $locked->isAdministrator()) {
                $branch = $locked->branch_id === null ? null : $branches->firstWhere('id', $locked->branch_id);

                if ($branch === null || $branch->status !== RecordStatus::Active) {
                    throw new UserRuleViolation(self::ACTIVATE_NEEDS_BRANCH_MESSAGE);
                }
            }

            $locked->status = RecordStatus::Active;
            $locked->save();

            return true;
        });
    }

    /**
     * Deactivating is safe to repeat. The own-account guard comes first, then the last-Administrator guard (which is
     * kept here even though the first one normally stops the only request that could reach it). The user's stored
     * sessions and remember-me token are ended in the same transaction, so reactivating later does not bring back an
     * old session.
     *
     * @return bool true when the status changed
     *
     * @throws UserRuleViolation
     * @throws AuthorizationException when the acting Administrator may no longer act
     */
    public function deactivate(User $actor, User $target): bool
    {
        return DB::transaction(function () use ($actor, $target): bool {
            ['admins' => $admins, 'target' => $locked] = $this->lockAndCheckActor($actor, $target->id);

            if (! $locked->isActive()) {
                return false;
            }

            if ($locked->is($actor)) {
                throw new UserRuleViolation(self::OWN_ACCOUNT_DEACTIVATE_MESSAGE);
            }

            if ($locked->isAdministrator()) {
                $this->ensureAnotherActiveAdministrator($admins, $locked, self::LAST_ADMINISTRATOR_MESSAGE);
            }

            $locked->status = RecordStatus::Inactive;
            $this->endSessions($locked);
            $locked->save();

            return true;
        });
    }

    /**
     * The last-Administrator rule: refuses when no OTHER active Administrator would remain. Public because both
     * Edit (demotion) and Deactivate use it, and it is tested on its own.
     *
     * @param  Collection<int, User>  $admins  every Administrator row of the organization, read under the lock
     *
     * @throws UserRuleViolation
     */
    public function ensureAnotherActiveAdministrator(Collection $admins, User $target, string $message): void
    {
        if (! $target->isActive()) {
            return; // an inactive Administrator does not count, so changing it cannot lower the count
        }

        $others = $admins->filter(fn (User $admin): bool => $admin->isActive() && $admin->isNot($target));

        if ($others->isEmpty()) {
            throw new UserRuleViolation($message);
        }
    }

    /**
     * Takes the three locks (see the class comment) and checks that the acting Administrator may still act: still in
     * this organization, still an Administrator and still Active. The request passed these checks when it started; a
     * second Administrator may have deactivated or demoted them since.
     *
     * @return array{branches: Collection<int, Branch>, admins: Collection<int, User>, target: ?User}
     *
     * @throws AuthorizationException
     */
    private function lockAndCheckActor(User $actor, ?int $targetId = null): array
    {
        $organizationId = $actor->organization_id;

        $branches = Branch::lockAllOf($organizationId);

        $adminRoleId = Role::query()->where('code', RoleCode::Admin->value)->value('id');

        $admins = User::forOrganization($organizationId)->where('role_id', $adminRoleId)->orderBy('id')->lockForUpdate()->get();

        $current = $admins->firstWhere('id', $actor->id);

        if ($current === null || ! $current->isActive()) {
            throw new AuthorizationException('This action is no longer allowed for your account.');
        }

        $target = null;

        if ($targetId !== null) {
            $target = $admins->firstWhere('id', $targetId)
                ?? User::forOrganization($organizationId)->whereKey($targetId)->lockForUpdate()->firstOrFail();
        }

        return ['branches' => $branches, 'admins' => $admins, 'target' => $target];
    }

    private function roleId(RoleCode $role): int
    {
        $id = Role::query()->where('code', $role->value)->where('is_active', true)->value('id');

        return $id ?? throw new UserRuleViolation(UserFieldRules::ROLE_MESSAGE, 'role');
    }

    /**
     * An Administrator is organization-wide (NULL, never "all"). A Pharmacist or Cashier needs one branch that is
     * ACTIVE right now, read from the rows locked above.
     *
     * @param  Collection<int, Branch>  $branches
     */
    private function branchIdFor(RoleCode $role, ?int $branchId, Collection $branches): ?int
    {
        if ($role === RoleCode::Admin) {
            return null;
        }

        $branch = $branchId === null ? null : $branches->firstWhere('id', $branchId);

        if ($branch === null || $branch->status !== RecordStatus::Active) {
            throw new UserRuleViolation(UserFieldRules::BRANCH_GONE_MESSAGE, 'branch_id');
        }

        return $branch->id;
    }

    /**
     * The Profile transaction's only lock: the signed-in user's own row, re-read under the lock. A user deactivated since
     * the request started is refused (EnsureUserIsActive signs them out on the next page).
     *
     * @throws UserRuleViolation
     */
    private function lockOwnRow(User $user): User
    {
        $locked = User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();

        if (! $locked->isActive()) {
            throw new UserRuleViolation(self::OWN_ACCOUNT_UNAVAILABLE_MESSAGE);
        }

        return $locked;
    }

    /**
     * Another request used the same email or username a moment ago; the unique index decided. The transaction is
     * already rolled back when this runs, so it can ask which one it was. The user being saved is left out: their own
     * unchanged email is not the clash.
     */
    private function duplicateViolation(string $email, ?int $ignoreUserId = null): UserRuleViolation
    {
        return User::query()->where('email', $email)->when($ignoreUserId !== null, fn ($query) => $query->whereKeyNot($ignoreUserId))->exists()
            ? new UserRuleViolation(UserFieldRules::EMAIL_UNIQUE_MESSAGE, 'email')
            : new UserRuleViolation(UserFieldRules::USERNAME_UNIQUE_MESSAGE, 'username');
    }

    /**
     * Ends every other way the user could still be signed in: their stored sessions (database sessions only, on the
     * configured session connection and table) and their remember-me token. The token is changed on the model, so
     * the caller's save writes it. $keepSessionId (Profile's password change) keeps the browser that made the change.
     *
     * Why rows are deleted instead of Laravel's Auth::logoutOtherDevices(): that method only works together with the
     * AuthenticateSession middleware, which this application does not register (plan D15 item 8), and it saves the
     * password itself. A session stores only the user id, so deleting the row is what really ends it.
     */
    private function endSessions(User $user, ?string $keepSessionId = null): void
    {
        $user->setRememberToken(str()->random(60));

        if (config('session.driver') === 'database') {
            DB::connection(config('session.connection'))
                ->table(config('session.table', 'sessions'))
                ->where('user_id', $user->id)
                ->when($keepSessionId !== null, fn ($query) => $query->where('id', '!=', $keepSessionId))
                ->delete();
        }
    }
}

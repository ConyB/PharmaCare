<?php

namespace App\Services;

use App\Enums\RecordStatus;
use App\Exceptions\BranchRuleViolation;
use App\Models\Branch;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The branch rules that must hold even if two requests arrive at once.
 *
 * Every change runs in one transaction that first locks ALL of the organization's branch rows
 * (Branch::lockAllOf: the rows are LOCKED in (organization_id, code) index order, so two requests cannot lock them in
 * opposite orders; its orderBy('id') only orders the rows it returns). With the locks held
 * the rules are checked against the current data, so:
 *  - there is always exactly one main branch;
 *  - the main branch, or a branch with active staff, is never deactivated.
 * The Form Request has already validated the field values; this class never trusts the controller
 * for the rules below. It never touches `users.branch_id` or any past record.
 */
class BranchService
{
    /**
     * @param  array{name: string, code: string, phone?: ?string, email?: ?string, address: string}  $attributes
     */
    public function create(int $organizationId, array $attributes, bool $makeMain): Branch
    {
        try {
            return DB::transaction(function () use ($organizationId, $attributes, $makeMain): Branch {
                $branches = $this->lockBranchesOf($organizationId);

                // An organization must never be left without a main branch.
                $makeMain = $makeMain || ! $branches->contains('is_main', true);

                if ($makeMain) {
                    Branch::forOrganization($organizationId)->where('is_main', true)->update(['is_main' => false]);
                }

                $branch = new Branch($attributes);
                $branch->organization_id = $organizationId;
                $branch->status = RecordStatus::Active;
                $branch->is_main = $makeMain;
                $branch->save();

                return $branch;
            });
        } catch (UniqueConstraintViolationException) {
            // Two requests used the same code at the same moment; the database index decided.
            throw new BranchRuleViolation('Branch code must be unique.', 'code');
        }
    }

    /**
     * $isMain: true = make this the main branch; false = an explicit un-tick (refused for the main
     * branch); null = the box was not submitted (a disabled box), which changes nothing.
     *
     * @param  array{name: string, code: string, phone?: ?string, email?: ?string, address: string}  $attributes
     */
    public function update(Branch $branch, array $attributes, ?bool $isMain): Branch
    {
        try {
            return DB::transaction(function () use ($branch, $attributes, $isMain): Branch {
                $locked = $this->lockedCopyOf($branch);

                if ($isMain === false && $locked->is_main) {
                    throw new BranchRuleViolation('Designate another active branch as Main instead of unsetting the only Main Branch.');
                }

                if ($isMain === true && ! $locked->is_main) {
                    if ($locked->status !== RecordStatus::Active) {
                        throw new BranchRuleViolation('The Main Branch must remain active.');
                    }

                    Branch::forOrganization($locked->organization_id)->where('is_main', true)->update(['is_main' => false]);
                    $locked->is_main = true;
                }

                $locked->fill($attributes)->save();

                return $locked;
            });
        } catch (UniqueConstraintViolationException) {
            throw new BranchRuleViolation('Branch code must be unique.', 'code');
        }
    }

    /**
     * @return bool true when the status changed, false when the branch was already inactive
     */
    public function deactivate(Branch $branch): bool
    {
        return DB::transaction(function () use ($branch): bool {
            $locked = $this->lockedCopyOf($branch);

            if ($locked->status === RecordStatus::Inactive) {
                return false;
            }

            if ($locked->is_main) {
                throw new BranchRuleViolation('Assign another active branch as the Main Branch before deactivating this branch.');
            }

            $hasActiveStaff = User::forOrganization($locked->organization_id)
                ->where('branch_id', $locked->id)
                ->where('status', RecordStatus::Active)
                ->exists();

            if ($hasActiveStaff) {
                throw new BranchRuleViolation('Reassign active staff before deactivating this branch.');
            }

            $locked->status = RecordStatus::Inactive;
            $locked->save();

            return true;
        });
    }

    /**
     * @return bool true when the status changed, false when the branch was already active
     */
    public function activate(Branch $branch): bool
    {
        return DB::transaction(function () use ($branch): bool {
            $locked = $this->lockedCopyOf($branch);

            if ($locked->status === RecordStatus::Active) {
                return false;
            }

            $locked->status = RecordStatus::Active;
            $locked->save();

            return true;
        });
    }

    /**
     * Lock every branch row of the organization and return them.
     *
     * @return Collection<int, Branch>
     */
    private function lockBranchesOf(int $organizationId): Collection
    {
        return Branch::lockAllOf($organizationId);
    }

    /**
     * Lock the organization's branches, then return the current copy of this one.
     * The data passed in by the caller may be stale; this one is read under the lock.
     */
    private function lockedCopyOf(Branch $branch): Branch
    {
        return $this->lockBranchesOf($branch->organization_id)->firstWhere('id', $branch->id)
            ?? throw new BranchRuleViolation('The selected branch is no longer available.');
    }
}

<?php

namespace App\Services;

use App\Enums\RecordStatus;
use App\Models\Organization;
use App\Models\Supplier;
use App\Support\SupplierFieldRules;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Creates and edits suppliers. There is no unique index for "the same supplier name" (the design asks for validation
 * only), so two requests at once could both pass validation and both save. The rule is therefore checked AGAIN here,
 * inside a transaction that first locks the organization's row. The reasoning is the same as MedicineService (read its
 * class comment): the lock must be the FIRST read of the transaction, because MySQL's REPEATABLE READ takes its
 * snapshot at the first plain SELECT, and only then does the duplicate check see what the previous lock holder committed.
 *
 * The lock lines are repeated here on purpose (not shared with MedicineService): they are two lines, and each module
 * stays readable on its own. It is the same row, so a supplier write and a medicine write of one organization wait for
 * each other, which is harmless. The CSV import takes the same lock (lockSuppliers) at the start of every row's check.
 */
class SupplierService
{
    /**
     * @param  array{name: string, contact_person: ?string, phone: ?string, email: ?string, address: ?string, notes: ?string}  $values
     *
     * @throws ValidationException when a duplicate slipped past the Form Request
     */
    public function create(int $organizationId, array $values, RecordStatus $status): Supplier
    {
        return DB::transaction(function () use ($organizationId, $values, $status): Supplier {
            $this->lockSuppliers($organizationId);
            $this->assertNotDuplicate($organizationId, $values['name'], null);

            return Supplier::addTo($organizationId, $values, $status);
        });
    }

    /**
     * @param  array{name: string, contact_person: ?string, phone: ?string, email: ?string, address: ?string, notes: ?string}  $values
     *
     * @throws ValidationException
     */
    public function update(Supplier $supplier, array $values, RecordStatus $status): Supplier
    {
        return DB::transaction(function () use ($supplier, $values, $status): Supplier {
            $this->lockSuppliers($supplier->organization_id);

            // Read again under the lock, so the edit is applied to what is saved now.
            $current = Supplier::forOrganization($supplier->organization_id)->whereKey($supplier->id)->firstOrFail();

            $this->assertNotDuplicate($current->organization_id, $values['name'], $current->id);

            $current->fill($values);
            $current->status = $status;
            $current->save();

            return $current;
        });
    }

    /**
     * Takes the organization's row lock for the rest of the transaction (it must be inside one). Calling it again
     * in the same transaction is harmless. This must be the first read of the transaction (see the class comment).
     */
    public function lockSuppliers(int $organizationId): void
    {
        Organization::query()->whereKey($organizationId)->lockForUpdate()->first(['id']);
    }

    private function assertNotDuplicate(int $organizationId, string $name, ?int $ignoreId): void
    {
        if (Supplier::duplicateExists($organizationId, $name, $ignoreId)) {
            throw ValidationException::withMessages(['name' => SupplierFieldRules::DUPLICATE_MESSAGE]);
        }
    }
}

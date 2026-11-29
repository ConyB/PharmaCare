<?php

namespace App\Services;

use App\Enums\RecordStatus;
use App\Models\Medicine;
use App\Models\Organization;
use App\Support\MedicineFieldRules;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Creates and edits medicines. There is no unique index for "same name, strength and dosage form" (the design asks for
 * validation only), so two requests at once could both pass validation and both save. The rule is therefore checked
 * AGAIN here, inside a transaction that first locks the organization's row:
 *
 *  1. SELECT ... FOR UPDATE on the organization row. Another medicine write for the same organization waits here.
 *  2. Only then the duplicate check. MySQL's default isolation (REPEATABLE READ) takes its snapshot at the first
 *     plain SELECT of the transaction, and a locking read does not take one, so this check sees everything the
 *     previous lock holder committed. The lock must therefore come BEFORE any other read.
 *  3. The insert or update, then the commit releases the lock.
 *
 * The CSV import takes the same lock (lockCatalog) at the start of every row's check, inside its own transaction.
 */
class MedicineService
{
    /**
     * @param  array{name: string, generic_name: ?string, dosage_form: string, strength: string, unit: string, selling_price: string, reorder_level: int|string, description: ?string}  $values
     *
     * @throws ValidationException when a duplicate or an unusable category slipped past the Form Request
     */
    public function create(int $organizationId, int $categoryId, array $values, RecordStatus $status): Medicine
    {
        return DB::transaction(function () use ($organizationId, $categoryId, $values, $status): Medicine {
            $this->lockCatalog($organizationId);
            $this->assertAllowed($organizationId, $categoryId, $values, null, null);

            return Medicine::addTo($organizationId, $categoryId, $values, $status);
        });
    }

    /**
     * @param  array{name: string, generic_name: ?string, dosage_form: string, strength: string, unit: string, selling_price: string, reorder_level: int|string, description: ?string}  $values
     * @param  RecordStatus|null  $status  null leaves the status alone (a Pharmacist never changes it)
     *
     * @throws ValidationException
     */
    public function update(Medicine $medicine, int $categoryId, array $values, ?RecordStatus $status): Medicine
    {
        return DB::transaction(function () use ($medicine, $categoryId, $values, $status): Medicine {
            $this->lockCatalog($medicine->organization_id);

            // Read again under the lock: its category may have been changed by a request that just finished.
            $current = Medicine::forOrganization($medicine->organization_id)->whereKey($medicine->id)->firstOrFail();

            $this->assertAllowed($current->organization_id, $categoryId, $values, $current->id, $current->medicine_category_id);

            $current->fill($values);
            $current->medicine_category_id = $categoryId;
            if ($status !== null) {
                $current->status = $status;
            }
            $current->save();

            return $current;
        });
    }

    /**
     * Takes the organization's row lock for the rest of the transaction (it must be inside one). Calling it again
     * in the same transaction is harmless. This must be the first read of the transaction (see the class comment).
     */
    public function lockCatalog(int $organizationId): void
    {
        Organization::query()->whereKey($organizationId)->lockForUpdate()->first(['id']);
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private function assertAllowed(int $organizationId, int $categoryId, array $values, ?int $ignoreId, ?int $currentCategoryId): void
    {
        if (Medicine::duplicateExists($organizationId, $values['name'], $values['strength'], $values['dosage_form'], $ignoreId)) {
            throw ValidationException::withMessages(['name' => MedicineFieldRules::DUPLICATE_MESSAGE]);
        }

        if (! MedicineFieldRules::categoryIsUsable($organizationId, $categoryId, $currentCategoryId)) {
            throw ValidationException::withMessages(['medicine_category_id' => MedicineFieldRules::CATEGORY_MESSAGE]);
        }
    }
}

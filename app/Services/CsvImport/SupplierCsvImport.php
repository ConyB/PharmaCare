<?php

namespace App\Services\CsvImport;

use App\Enums\RecordStatus;
use App\Models\Supplier;
use App\Models\User;
use App\Services\SupplierService;
use App\Support\SupplierFieldRules;
use Illuminate\Support\Facades\Validator;

/**
 * CSV import for Suppliers (Administrator only, like Add Supplier). The row rules are the Add form's rules
 * (SupplierFieldRules). A duplicate name is found against saved suppliers and against the rows created before it in
 * the same file, because the import creates each valid row before it checks the next one.
 */
class SupplierCsvImport implements CsvImportModule
{
    public function __construct(private readonly SupplierService $suppliers) {}

    public function slug(): string
    {
        return 'suppliers';
    }

    public function title(): string
    {
        return 'Suppliers';
    }

    public function singular(): string
    {
        return 'supplier';
    }

    public function columns(): array
    {
        return ['name' => true, 'contact_person' => false, 'phone' => false, 'email' => false, 'address' => false, 'notes' => false, 'status' => false];
    }

    public function previewColumns(): array
    {
        return ['name', 'contact_person', 'phone'];
    }

    public function helpText(): string
    {
        return 'Status: Active or Inactive. Blank status becomes Active.';
    }

    public function indexRoute(): string
    {
        return 'suppliers.index';
    }

    public function authorize(User $user): bool
    {
        return $user->can('create', Supplier::class);
    }

    public function validateRow(array $cells, User $user): array
    {
        // The organization's lock FIRST, before any other read of this transaction: the duplicate check below must see
        // everything another supplier write committed (see SupplierService). The preview and the confirm both run this
        // inside their transaction, and the lock is held until it ends.
        $this->suppliers->lockSuppliers($user->organization_id);

        $input = SupplierFieldRules::clean([...$cells, 'status' => $this->status($cells['status'])]);

        $validator = Validator::make($input, SupplierFieldRules::rules($user->organization_id), SupplierFieldRules::messages());

        return $validator->fails()
            ? ['values' => [], 'error' => $validator->errors()->first()]
            : ['values' => $input, 'error' => null];
    }

    public function createRecord(array $values, User $user): void
    {
        Supplier::addTo($user->organization_id, [
            'name' => $values['name'],
            'contact_person' => $values['contact_person'],
            'phone' => $values['phone'],
            'email' => $values['email'],
            'address' => $values['address'],
            'notes' => $values['notes'],
        ], RecordStatus::from($values['status']));
    }

    public function duplicateMessage(): string
    {
        // There is no unique index, so this is only reached if the database ever gains one.
        return SupplierFieldRules::DUPLICATE_MESSAGE;
    }

    /**
     * A blank status means Active, and the words may be in any case ("inactive"). Anything else is passed on
     * unchanged so the shared rule rejects it with the usual message.
     */
    private function status(string $cell): string
    {
        if ($cell === '') {
            return RecordStatus::Active->value;
        }

        foreach (RecordStatus::cases() as $status) {
            if (mb_strtolower($cell) === mb_strtolower($status->value)) {
                return $status->value;
            }
        }

        return $cell;
    }
}

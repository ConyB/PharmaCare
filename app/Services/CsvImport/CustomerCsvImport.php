<?php

namespace App\Services\CsvImport;

use App\Models\Customer;
use App\Models\User;
use App\Support\CustomerFieldRules;
use Illuminate\Support\Facades\Validator;

/**
 * CSV import for Customers (all three roles, like Add Customer). The row rules are the Add form's rules
 * (CustomerFieldRules). There is no status column (every imported customer is Active) and no duplicate check, against
 * saved customers or inside the file: two customers may share a name, phone or email.
 *
 * Notes: the template is the same for every role, but a user without CustomerPolicy::viewNotes (the Cashier) has the
 * notes cell dropped BEFORE validation, so even an over-long value does not make the row invalid and nothing is saved.
 */
class CustomerCsvImport implements CsvImportModule
{
    public function slug(): string
    {
        return 'customers';
    }

    public function title(): string
    {
        return 'Customers';
    }

    public function singular(): string
    {
        return 'customer';
    }

    public function columns(): array
    {
        return ['name' => true, 'phone' => false, 'email' => false, 'address' => false, 'notes' => false];
    }

    public function previewColumns(): array
    {
        return ['name', 'phone', 'email'];
    }

    public function helpText(): string
    {
        return 'New customers are Active. Phone and email are optional.';
    }

    public function indexRoute(): string
    {
        return 'customers.index';
    }

    public function authorize(User $user): bool
    {
        return $user->can('create', Customer::class);
    }

    public function validateRow(array $cells, User $user): array
    {
        $withNotes = $user->can('viewNotes', Customer::class);

        if (! $withNotes) {
            $cells['notes'] = '';
        }

        $input = CustomerFieldRules::clean($cells, $withNotes);

        $validator = Validator::make($input, CustomerFieldRules::rules($withNotes), CustomerFieldRules::messages());

        return $validator->fails()
            ? ['values' => [], 'error' => $validator->errors()->first()]
            : ['values' => $input, 'error' => null];
    }

    public function createRecord(array $values, User $user): void
    {
        // The values hold only name, phone, email and address (and notes for a user who may see notes); the
        // organization is the user's and the status is Active (Customer::addTo).
        Customer::addTo($user->organization_id, $values);
    }

    public function duplicateMessage(): string
    {
        // There is no unique index and no duplicate rule, so this is never reached.
        return 'This customer could not be imported.';
    }
}

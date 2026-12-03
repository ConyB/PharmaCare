<?php

use App\Enums\PrescriptionStatus;
use App\Enums\ReferenceType;
use App\Enums\RoleCode;
use App\Enums\SaleStatus;
use App\Models\Customer;
use App\Models\Organization;
use App\Models\Prescription;
use App\Models\PrescriptionItem;
use App\Models\Sale;
use App\Services\ReferenceNumberService;
use Illuminate\Database\Eloquent\MassAssignmentException;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

test('the prescription tables have exactly the columns of DATABASE_DESIGN.md sections 22 and 23', function () {
    expect(Schema::getColumnListing('prescriptions'))->toBe([
        'id', 'organization_id', 'branch_id', 'customer_id', 'created_by', 'prescription_reference', 'prescriber_name',
        'prescription_date', 'status', 'notes', 'created_at', 'updated_at',
    ])
        ->and(Schema::getColumnListing('prescription_items'))->toBe([
            'id', 'prescription_id', 'medicine_id', 'quantity', 'dosage_instructions', 'duration', 'notes', 'created_at', 'updated_at',
        ]);
});

test('the column types and sizes follow the design', function () {
    $columns = fn (string $table): array => collect(Schema::getColumns($table))->mapWithKeys(fn (array $column): array => [$column['name'] => [$column['type'], $column['nullable']]])->all();

    expect($columns('prescriptions'))->toMatchArray([
        'customer_id' => ['bigint unsigned', true],
        'prescription_reference' => ['varchar(80)', false],
        'prescriber_name' => ['varchar(150)', false],
        'prescription_date' => ['date', false],
        'status' => ['varchar(30)', false],
        'notes' => ['text', true],
    ])
        ->and($columns('prescription_items'))->toMatchArray([
            'quantity' => ['int unsigned', false],
            'dosage_instructions' => ['varchar(255)', true],
            'duration' => ['varchar(100)', true],
            'notes' => ['text', true],
        ])
        ->and($columns('sales'))->toMatchArray(['prescription_id' => ['bigint unsigned', true]]);
});

test('every foreign key of the prescription tables is restrictive', function (string $table, array $parents) {
    $foreignKeys = collect(Schema::getForeignKeys($table));

    expect($foreignKeys)->toHaveCount(count($parents));

    foreach ($parents as $column => $parent) {
        $foreignKey = $foreignKeys->firstWhere('columns', [$column]);

        expect($foreignKey['foreign_table'])->toBe($parent)
            ->and($foreignKey['on_delete'])->toBe('restrict');
    }
})->with([
    'prescriptions' => ['prescriptions', ['organization_id' => 'organizations', 'branch_id' => 'branches', 'customer_id' => 'customers', 'created_by' => 'users']],
    'prescription_items' => ['prescription_items', ['prescription_id' => 'prescriptions', 'medicine_id' => 'medicines']],
]);

test('the indexes serve the reference, the list, the customer history and one medicine per prescription, with no status index yet', function () {
    $prescriptions = collect(Schema::getIndexes('prescriptions'))->keyBy('name');
    $items = collect(Schema::getIndexes('prescription_items'))->keyBy('name');

    expect($prescriptions['prescriptions_reference_unique'])->toMatchArray(['columns' => ['organization_id', 'prescription_reference'], 'unique' => true])
        ->and($prescriptions['prescriptions_list_index'])->toMatchArray(['columns' => ['organization_id', 'branch_id', 'prescription_date'], 'unique' => false])
        ->and($prescriptions['prescriptions_customer_index'])->toMatchArray(['columns' => ['customer_id', 'prescription_date'], 'unique' => false])
        ->and($prescriptions->contains(fn (array $index): bool => in_array('status', $index['columns'], true)))->toBeFalse()
        ->and($items['prescription_items_medicine_unique'])->toMatchArray(['columns' => ['prescription_id', 'medicine_id'], 'unique' => true]);
});

test('a PRE reference is unique within an organization only', function () {
    $prescription = Prescription::factory()->create(['prescription_reference' => 'PRE-2026-000001']);
    Prescription::factory()->create(['prescription_reference' => 'PRE-2026-000001']);

    expect(fn () => Prescription::factory()->create([
        'organization_id' => $prescription->organization_id,
        'branch_id' => $prescription->branch_id,
        'prescription_reference' => 'PRE-2026-000001',
    ]))->toThrow(UniqueConstraintViolationException::class);
});

test('a medicine appears once per prescription, and a quantity is never negative', function () {
    $item = PrescriptionItem::factory()->create();

    expect(fn () => PrescriptionItem::factory()->create(['prescription_id' => $item->prescription_id, 'medicine_id' => $item->medicine_id]))->toThrow(UniqueConstraintViolationException::class)
        ->and(fn () => DB::table('prescription_items')->where('id', $item->id)->update(['quantity' => -1]))->toThrow(QueryException::class)
        ->and(PrescriptionItem::query()->where('prescription_id', $item->prescription_id)->count())->toBe(1);
});

test('a customer, medicine or user with a prescription, and a prescription with items or a sale, cannot be deleted', function () {
    $customer = Customer::factory()->create();
    $prescription = Prescription::factory()->withItems([3])->create(['organization_id' => $customer->organization_id, 'customer_id' => $customer->id]);
    $other = Prescription::factory()->create();
    Sale::factory()->create(['organization_id' => $other->organization_id, 'branch_id' => $other->branch_id, 'prescription_id' => $other->id]);

    expect(fn () => DB::table('customers')->where('id', $customer->id)->delete())->toThrow(QueryException::class)
        ->and(fn () => DB::table('medicines')->where('id', $prescription->items->first()->medicine_id)->delete())->toThrow(QueryException::class)
        ->and(fn () => DB::table('users')->where('id', $prescription->created_by)->delete())->toThrow(QueryException::class)
        ->and(fn () => DB::table('prescriptions')->where('id', $prescription->id)->delete())->toThrow(QueryException::class)
        ->and(fn () => DB::table('prescriptions')->where('id', $other->id)->delete())->toThrow(QueryException::class);
});

test('nothing on a prescription or an item is mass assignable', function (string $class) {
    expect(fn () => new $class(['organization_id' => 1, 'status' => 'Pending', 'quantity' => 1]))->toThrow(MassAssignmentException::class)
        ->and((new $class)->getFillable())->toBe([]);
})->with([Prescription::class, PrescriptionItem::class]);

test('the statuses are exactly the approved four, with the frozen badge colours and icons', function () {
    expect(array_map(fn (PrescriptionStatus $status): string => $status->value, PrescriptionStatus::cases()))->toBe(['Pending', 'Processing', 'Dispensed', 'Cancelled'])
        ->and(array_map(fn (PrescriptionStatus $status): string => $status->badgeClass(), PrescriptionStatus::cases()))->toBe(['warning', 'info', 'success', 'danger'])
        ->and(array_map(fn (PrescriptionStatus $status): string => $status->icon(), PrescriptionStatus::cases()))->toBe(['clock-3', 'loader-circle', 'circle-check', 'circle-x'])
        ->and(array_map(fn (PrescriptionStatus $status): bool => $status->isOpen(), PrescriptionStatus::cases()))->toBe([true, true, false, false]);
});

test('each named method makes exactly its one transition', function (string $from, string $method, string $to) {
    $prescription = Prescription::factory()->create(['status' => $from]);

    $prescription->{$method}();

    expect($prescription->fresh()->status)->toBe(PrescriptionStatus::from($to));
})->with([
    'process' => ['Pending', 'markProcessing', 'Processing'],
    'cancel a pending one' => ['Pending', 'cancelBeforeDispensing', 'Cancelled'],
    'cancel a processing one' => ['Processing', 'cancelBeforeDispensing', 'Cancelled'],
    'dispense a pending one' => ['Pending', 'markDispensed', 'Dispensed'],
    'dispense a processing one' => ['Processing', 'markDispensed', 'Dispensed'],
    'sale cancelled' => ['Dispensed', 'returnToPending', 'Pending'],
]);

test('a named method refuses any other starting state and writes nothing', function (string $from, string $method) {
    $prescription = Prescription::factory()->create(['status' => $from]);

    expect(fn () => $prescription->{$method}())->toThrow(LogicException::class)
        ->and($prescription->fresh()->status)->toBe(PrescriptionStatus::from($from));
})->with([
    'process a processing one' => ['Processing', 'markProcessing'],
    'process a dispensed one' => ['Dispensed', 'markProcessing'],
    'cancel a dispensed one' => ['Dispensed', 'cancelBeforeDispensing'],
    'cancel a cancelled one' => ['Cancelled', 'cancelBeforeDispensing'],
    'dispense twice' => ['Dispensed', 'markDispensed'],
    'dispense a cancelled one' => ['Cancelled', 'markDispensed'],
    'return a pending one' => ['Pending', 'returnToPending'],
    'return a cancelled one' => ['Cancelled', 'returnToPending'],
]);

test('a named status change refuses to carry any other change with it', function () {
    $prescription = Prescription::factory()->create();
    $prescription->prescriber_name = 'Someone Else';

    expect(fn () => $prescription->markProcessing())->toThrow(LogicException::class)
        ->and($prescription->fresh()->status)->toBe(PrescriptionStatus::Pending)
        ->and($prescription->fresh()->prescriber_name)->not->toBe('Someone Else');
});

test('the status never changes through a plain save, and the fixed columns never change at all', function () {
    $prescription = Prescription::factory()->create();

    expect(fn () => $prescription->forceFill(['status' => PrescriptionStatus::Dispensed])->save())->toThrow(LogicException::class)
        ->and(fn () => $prescription->fresh()->forceFill(['branch_id' => Prescription::factory()->create()->branch_id])->save())->toThrow(LogicException::class)
        ->and(fn () => $prescription->fresh()->forceFill(['prescription_reference' => 'PRE-2026-999999'])->save())->toThrow(LogicException::class)
        ->and(fn () => $prescription->fresh()->forceFill(['created_by' => null])->save())->toThrow(LogicException::class)
        ->and(fn () => $prescription->fresh()->delete())->toThrow(LogicException::class)
        ->and($prescription->fresh()->status)->toBe(PrescriptionStatus::Pending);
});

test('the header of an open prescription can be saved; a dispensed or cancelled one is history', function () {
    $open = Prescription::factory()->processing()->create();
    $dispensed = Prescription::factory()->dispensed()->create();
    $cancelled = Prescription::factory()->cancelled()->create();

    $open->forceFill(['prescriber_name' => 'Dr. Changed', 'notes' => 'changed'])->save();

    expect($open->fresh()->prescriber_name)->toBe('Dr. Changed')
        ->and(fn () => $dispensed->forceFill(['notes' => 'changed'])->save())->toThrow(LogicException::class)
        ->and(fn () => $cancelled->forceFill(['prescriber_name' => 'Dr. Changed'])->save())->toThrow(LogicException::class)
        ->and($dispensed->fresh()->notes)->toBeNull();
});

test('an item is never changed or deleted through Eloquent', function () {
    $item = PrescriptionItem::factory()->create();

    expect(fn () => $item->forceFill(['quantity' => 9])->save())->toThrow(LogicException::class)
        ->and(fn () => $item->delete())->toThrow(LogicException::class)
        ->and($item->fresh()->quantity)->toBe(2);
});

test('the factories keep one organization and branch, and the relations and casts read back', function () {
    $customer = Customer::factory()->create();
    $prescription = Prescription::factory()->withItems([3, 5])->create(['organization_id' => $customer->organization_id, 'customer_id' => $customer->id]);
    $cancelledSale = Sale::factory()->cancelled()->create(['organization_id' => $prescription->organization_id, 'branch_id' => $prescription->branch_id, 'prescription_id' => $prescription->id]);
    $completedSale = Sale::factory()->create(['organization_id' => $prescription->organization_id, 'branch_id' => $prescription->branch_id, 'prescription_id' => $prescription->id]);
    $fresh = $prescription->fresh();

    expect($fresh->creator->hasRole(RoleCode::Pharmacist))->toBeTrue()
        ->and($fresh->creator->branch_id)->toBe($fresh->branch_id)
        ->and($fresh->branch->organization_id)->toBe($fresh->organization_id)
        ->and($fresh->customerName())->toBe($customer->name)
        ->and($fresh->status)->toBe(PrescriptionStatus::Pending)
        ->and($fresh->prescription_date->toDateString())->toBe(now('Africa/Kampala')->toDateString())
        ->and($fresh->items->pluck('quantity')->all())->toBe([3, 5])
        ->and($fresh->items->every(fn (PrescriptionItem $item): bool => $item->medicine->organization_id === $fresh->organization_id))->toBeTrue()
        ->and($fresh->sales->pluck('id')->all())->toBe([$cancelledSale->id, $completedSale->id])
        ->and($fresh->completedSale->is($completedSale))->toBeTrue()
        ->and($completedSale->prescription->is($fresh))->toBeTrue()
        ->and($cancelledSale->status)->toBe(SaleStatus::Cancelled)
        ->and(Prescription::factory()->create()->customerName())->toBe('Walk-in / unlinked');
});

test('the scopes limit prescriptions to an organization and a branch', function () {
    $mine = Prescription::factory()->create();
    Prescription::factory()->create();
    $otherBranch = Prescription::factory()->create(['organization_id' => $mine->organization_id]);

    expect(Prescription::forOrganization($mine->organization_id)->orderBy('id')->pluck('id')->all())->toBe([$mine->id, $otherBranch->id])
        ->and(Prescription::forOrganization($mine->organization_id)->inBranch($mine->branch_id)->pluck('id')->all())->toBe([$mine->id]);
});

test('each named status change is called by its one service only, and only PrescriptionService deletes prescription items', function () {
    $callers = [];

    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(app_path(), FilesystemIterator::SKIP_DOTS)) as $file) {
        $code = collect(token_get_all(file_get_contents($file->getPathname())))
            ->reject(fn (array|string $token): bool => is_array($token) && in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true))
            ->map(fn (array|string $token): string => is_array($token) ? $token[1] : $token)
            ->implode('');

        foreach (['markProcessing', 'cancelBeforeDispensing', 'markDispensed', 'returnToPending'] as $method) {
            if (preg_match('/->'.$method.'\(/', $code)) {
                $callers[$method][] = $file->getFilename();
            }
        }
        if (preg_match('/(PrescriptionItem::|[\'"]prescription_items[\'"]|->items\(\))[^;]*->(delete|forceDelete|truncate)\(/s', $code)
            && ! str_contains($code, 'class PrescriptionService')) {
            $callers['item deletes'][] = $file->getFilename();
        }
        if (preg_match('/(Prescription::|[\'"]prescriptions[\'"])[^;]*->(delete|forceDelete|truncate)\(/s', $code)) {
            $callers['prescription deletes'][] = $file->getFilename();
        }
    }

    // L14 commit 3: the sale cancellation (returnToPending) is not written yet.
    ksort($callers);
    expect($callers)->toBe([
        'cancelBeforeDispensing' => ['PrescriptionService.php'],
        'markDispensed' => ['SaleCheckoutService.php'],
        'markProcessing' => ['PrescriptionService.php'],
    ]);
});

test('PRE numbers have their own sequence per organization and year, read from prescriptions', function () {
    $prescription = Prescription::factory()->create(['prescription_reference' => 'PRE-2026-000041']);
    Sale::factory()->create(['sale_reference' => 'SAL-2026-000099', 'organization_id' => $prescription->organization_id, 'branch_id' => $prescription->branch_id]);
    $at = Carbon::parse('2026-06-15 10:00:00');

    $numbers = DB::transaction(fn (): array => [
        app(ReferenceNumberService::class)->next($prescription->organization_id, ReferenceType::Prescription, $at),
        app(ReferenceNumberService::class)->next($prescription->organization_id, ReferenceType::Prescription, Carbon::parse('2027-01-01 00:00:00')),
        app(ReferenceNumberService::class)->next(Organization::factory()->create()->id, ReferenceType::Prescription, $at),
    ]);

    expect($numbers)->toBe(['PRE-2026-000042', 'PRE-2027-000001', 'PRE-2026-000001']);
});

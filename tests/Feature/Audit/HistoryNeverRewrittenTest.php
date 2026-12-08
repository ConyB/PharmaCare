<?php

use App\Models\Medicine;
use App\Models\Receipt;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/*
 * L20A (plan D29): history is never rewritten. A price change, a user's role change and deactivation, and renaming a
 * branch, a medicine and a customer, each through the real page, leave every transaction row exactly as it was (the
 * snapshots of sale_items.unit_price and purchase_items.unit_cost, the sale's user and branch, the movements' user), and
 * the audit stays clean. Already covered elsewhere and not repeated here: the receipt keeps its prices and shows live
 * names (Sales/ReceiptContentTest), the sale_items price snapshot (SaleCheckoutServiceTest), the purchase cost snapshot
 * (PurchaseCreateTest), a seller moved to another branch (ReceiptContentTest), and no other user row changing on a user
 * edit or deactivation (UserRulesTest, UserStatusTest).
 */

/**
 * Every row of every transaction table, as stored.
 *
 * @return array<string, list<array<string, mixed>>>
 */
function transactionRows(): array
{
    return collect(['purchases', 'purchase_items', 'medicine_batches', 'stock_movements', 'sales', 'sale_items', 'sale_item_batches', 'receipts', 'prescriptions', 'prescription_items'])
        ->mapWithKeys(fn (string $table): array => [$table => DB::table($table)->orderBy('id')->get()->map(fn (object $row): array => (array) $row)->all()])
        ->all();
}

/** Edit Medicine as the full-page form posts it: the medicine's saved values, with the overrides. */
function editMedicinePayload(Medicine $medicine, array $overrides): array
{
    return [
        'name' => $medicine->name, 'generic_name' => $medicine->generic_name, 'medicine_category_id' => $medicine->medicine_category_id,
        'dosage_form' => $medicine->dosage_form, 'strength' => $medicine->strength, 'unit' => $medicine->unit,
        'selling_price' => $medicine->selling_price, 'reorder_level' => (string) $medicine->reorder_level, 'description' => $medicine->description,
        'status' => $medicine->status->value, '_page_form' => 'medicine', ...$overrides,
    ];
}

function receiptCardOf(object $test, int $saleId): string
{
    preg_match('/<article class="app-card receipt">.*?<\/article>/s', $test->get(route('receipts.show', Receipt::query()->where('sale_id', $saleId)->sole()))->assertOk()->getContent(), $card);

    return $card[0];
}

beforeEach(function () {
    $this->f = auditFixture();
    $this->main = $this->f['main'];   // userPayload() reads the test's main branch
    $this->actingAs($this->f['admin']);
});

it('keeps every sale\'s price and money after a price change; the POS and the next sale use the new price', function () {
    $medicine = $this->f['m1'];
    $rows = transactionRows();
    $report = rowsOfEveryPage('reports.sales');

    $this->put(route('medicines.update', $medicine), editMedicinePayload($medicine, ['selling_price' => '1234.50']))->assertRedirect()->assertSessionHasNoErrors();

    expect($medicine->fresh()->selling_price)->toBe('1234.50')
        ->and(transactionRows())->toBe($rows)
        ->and(rowsOfEveryPage('reports.sales'))->toBe($report)
        ->and($this->get(route('pos.index'))->assertOk()->getContent())->toContain('data-price-cents="123450"')
        ->and(completedSale($this->f['cashier'], $this->f['main'], [[$medicine->fresh(), 1]])->items()->sole()->unit_price)->toBe('1234.50');
    expectAudit($this->f['organization']->id);
});

it('keeps a user\'s sales, movements and receipts after their role changes and they are deactivated', function () {
    $pharmacist = $this->f['pharmacist'];
    $sale = $this->f['mobileSale'];
    $rows = transactionRows();
    $report = rowsOfEveryPage('reports.sales');
    $movements = rowsOfEveryPage('stock-movements.index');
    $processedBy = '<span>Processed By</span><strong>'.e($pharmacist->name).'</strong>';
    expect(receiptCardOf($this, $sale->id))->toContain($processedBy);

    $this->from(route('users.index'))->put(route('users.update', $pharmacist), userPayload([
        '_modal' => 'user-edit', '_record' => $pharmacist->id, 'name' => $pharmacist->name, 'email' => $pharmacist->email, 'phone' => $pharmacist->phone,
        'username' => $pharmacist->username, 'role' => 'CASHIER', 'branch_id' => $this->f['main']->id, 'password' => null,
    ]))->assertRedirect()->assertSessionHasNoErrors();
    $this->patch(route('users.deactivate', $pharmacist))->assertSessionHas('toast.type', 'success');

    expect(User::findOrFail($pharmacist->id)->role->code->value)->toBe('CASHIER')
        ->and(User::findOrFail($pharmacist->id)->status->value)->toBe('Inactive')
        ->and(transactionRows())->toBe($rows)
        ->and(rowsOfEveryPage('reports.sales'))->toBe($report)
        ->and(rowsOfEveryPage('stock-movements.index'))->toBe($movements)
        ->and(receiptCardOf($this, $sale->id))->toContain($processedBy);
    expectAudit($this->f['organization']->id);
});

it('keeps every number, amount, quantity and allocation after a branch, a medicine and a customer are renamed; the receipt shows the new names', function () {
    $sale = $this->f['customerSale'];
    $main = $this->f['main'];
    $medicine = $this->f['m2'];
    $customer = $this->f['customer'];
    $rows = transactionRows();

    $this->from(route('branches.index'))->put(route('branches.update', $main), ['_modal' => 'branch-edit', '_record' => $main->id, ...branchPayload(['name' => 'Renamed Main', 'code' => $main->code])])
        ->assertRedirect()->assertSessionHasNoErrors();
    $this->put(route('medicines.update', $medicine), editMedicinePayload($medicine, ['name' => 'Renamed Medicine']))->assertRedirect()->assertSessionHasNoErrors();
    $this->put(route('customers.update', $customer), customerPayload(['name' => 'Renamed Customer']))->assertRedirect()->assertSessionHasNoErrors();

    expect($main->fresh()->name)->toBe('Renamed Main')
        ->and(transactionRows())->toBe($rows)
        ->and(receiptCardOf($this, $sale->id))->toContain('<strong>Renamed Main</strong>')->toContain('Renamed Medicine &times; 1')->toContain('<strong>Renamed Customer</strong>');
    expectAudit($this->f['organization']->id);
});

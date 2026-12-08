<?php

use App\Models\Medicine;
use App\Models\MedicineCategory;
use App\Models\Receipt;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Support\IntegrityAudit;
use Illuminate\Support\Facades\DB;

/*
 * L20A (plan D29): the reference numbers, organization links and settings checks, clean data, organization isolation and
 * the source scan. Breaks are plain queries on the audit fixture (real services only); each test asserts the WHOLE audit.
 */

it('finds nothing in two organizations where every workflow went through the real services', function () {
    $first = auditFixture();
    test()->travelBack();
    $second = auditFixture();

    expectAudit($first['organization']->id);
    expectAudit($second['organization']->id);
});

// --- Reference numbers ----------------------------------------------------------------------------------------------

it('reports a reference number that is not in its form, letter case included', function (string $type, string $bad) {
    $f = auditFixture();
    $org = $f['organization']->id;
    $expected = [];

    switch ($type) {
        case 'PUR':
            DB::table('purchases')->where('id', $f['draft']->id)->update(['purchase_reference' => $bad]);
            $expected['Reference numbers'] = ["purchases {$f['draft']->id}: reference $bad is not in the form PUR-YYYY-NNNNNN"];
            break;
        case 'ADJ':
            DB::table('stock_movements')->where('id', $f['adjustmentOut']->id)->update(['reference_number' => $bad]);
            $expected['Reference numbers'] = ["stock_movements {$f['adjustmentOut']->id}: reference $bad is not in the form ADJ-YYYY-NNNNNN"];
            break;
        case 'SAL':
            // The sale's SALE movements copied its number: they now name another number than the sale's.
            $sale = $f['sale'];
            DB::table('sales')->where('id', $sale->id)->update(['sale_reference' => $bad]);
            $expected['Movements'] = StockMovement::query()->where('reference_type', 'Sale')->where('reference_id', $sale->id)->orderBy('id')->pluck('id')
                ->map(fn (int $id): string => "movement $id: reference number {$sale->sale_reference} is not sale {$sale->id}'s number $bad")->all();
            $expected['Reference numbers'] = ["sales {$sale->id}: reference $bad is not in the form SAL-YYYY-NNNNNN"];
            break;
        case 'RCP':
            $receipt = Receipt::query()->where('sale_id', $f['sale']->id)->sole();
            DB::table('receipts')->where('id', $receipt->id)->update(['receipt_number' => $bad]);
            $expected['Reference numbers'] = ["receipts {$receipt->id}: reference $bad is not in the form RCP-YYYY-NNNNNN"];
            break;
        case 'PRE':
            DB::table('prescriptions')->where('id', $f['pending']->id)->update(['prescription_reference' => $bad]);
            $expected['Reference numbers'] = ["prescriptions {$f['pending']->id}: reference $bad is not in the form PRE-YYYY-NNNNNN"];
            break;
    }

    expectAudit($org, $expected);
})->with([
    'PUR malformed' => ['PUR', 'PUR-26-1'], 'PUR lower case' => ['PUR', 'pur-2026-777777'],
    'ADJ malformed' => ['ADJ', 'ADJ-2026-0001'], 'ADJ lower case' => ['ADJ', 'adj-2026-777777'],
    'SAL malformed' => ['SAL', 'SAL2026000001'], 'SAL lower case' => ['SAL', 'sal-2026-777777'],
    'RCP malformed' => ['RCP', 'RCP-2026-0000001'], 'RCP lower case' => ['RCP', 'rcp-2026-777777'],
    'PRE malformed' => ['PRE', 'PRE-2026-00000A'], 'PRE lower case' => ['PRE', 'pre-2026-777777'],
]);

it('reports an adjustment movement without its ADJ number', function () {
    $f = auditFixture();
    DB::table('stock_movements')->where('id', $f['damaged']->id)->update(['reference_number' => null]);

    expectAudit($f['organization']->id, ['Reference numbers' => ["stock_movements {$f['damaged']->id}: reference (none) is not in the form ADJ-YYYY-NNNNNN"]]);
});

it('reports an ADJ number given to two adjustments', function () {
    $f = auditFixture();
    DB::table('stock_movements')->where('id', $f['adjustmentIn']->id)->update(['reference_number' => $f['adjustmentOut']->reference_number]);

    expectAudit($f['organization']->id, ['Reference numbers' => ["duplicate ADJ number {$f['adjustmentOut']->reference_number} (2 movements)"]]);
});

// --- Organization links ---------------------------------------------------------------------------------------------

it('has a test case for every organization link it checks', function () {
    expect(array_map(fn (array $link): string => $link[0].'.'.$link[1], IntegrityAudit::LINKS))->toBe([
        'users.branch_id', 'medicines.medicine_category_id', 'purchases.branch_id', 'purchases.supplier_id', 'purchases.created_by',
        'purchases.received_by', 'purchase_items.medicine_id', 'medicine_batches.branch_id', 'medicine_batches.medicine_id',
        'medicine_batches.supplier_id', 'stock_movements.user_id', 'sales.branch_id', 'sales.cancelled_by', 'receipts.issued_by',
        'prescriptions.branch_id', 'prescriptions.created_by',
    ]);
});

it('reports a row that points at another organization\'s row', function (string $link) {
    $f = auditFixture();
    $org = $f['organization']->id;
    [$other, $otherBranch] = organizationWithMainBranch('Other Branch');
    $otherUser = userWithRole('admin', $other, $otherBranch);
    $otherSupplier = Supplier::factory()->create(['organization_id' => $other->id]);
    $otherMedicine = Medicine::factory()->create(['organization_id' => $other->id]);
    $otherCategory = MedicineCategory::factory()->create(['organization_id' => $other->id]);
    $batchMovements = fn (int $batchId): array => StockMovement::query()->where('medicine_batch_id', $batchId)->orderBy('id')->pluck('id')
        ->map(fn (int $id): string => "movement $id: its organization, branch or medicine is not its batch {$batchId}'s")->all();

    [$table, $column] = explode('.', $link);
    [$rowId, $parentId, $others] = match ($link) {
        'users.branch_id' => [$f['cashier']->id, $otherBranch->id, []],
        'medicines.medicine_category_id' => [$f['m4']->id, $otherCategory->id, []],
        'purchases.branch_id' => [$f['draft']->id, $otherBranch->id, []],
        'purchases.supplier_id' => [$f['draft']->id, $otherSupplier->id, []],
        'purchases.created_by' => [$f['draft']->id, $otherUser->id, []],
        'purchases.received_by' => [$f['received']->id, $otherUser->id, []],
        'purchase_items.medicine_id' => [$f['draft']->items()->sole()->id, $otherMedicine->id, []],
        'medicine_batches.branch_id' => [$f['shortM4']->id, $otherBranch->id, ['Movements' => $batchMovements($f['shortM4']->id)]],
        'medicine_batches.medicine_id' => [$f['shortM4']->id, $otherMedicine->id, ['Movements' => $batchMovements($f['shortM4']->id)]],
        'medicine_batches.supplier_id' => [$f['shortM4']->id, $otherSupplier->id, []],
        'stock_movements.user_id' => [$f['expired']->id, $otherUser->id, []],
        'sales.branch_id' => [$f['mobileSale']->id, $otherBranch->id, (function () use ($f): array {
            $sale = $f['mobileSale'];
            $movement = StockMovement::query()->where('reference_type', 'Sale')->where('reference_id', $sale->id)->sole();

            return [
                'Movements' => ["movement {$movement->id}: refers to sale {$sale->id}, which is not a sale of its organization and branch"],
                'Sales' => [
                    'receipt '.Receipt::query()->where('sale_id', $sale->id)->value('receipt_number').": its organization or branch is not sale {$sale->sale_reference}'s",
                    "sale {$sale->sale_reference}: batch {$movement->medicine_batch_id} is in another branch",
                ],
            ];
        })()],
        'sales.cancelled_by' => [$f['cancelledSale']->id, $otherUser->id, []],
        'receipts.issued_by' => [Receipt::query()->where('sale_id', $f['sale']->id)->value('id'), $otherUser->id, []],
        'prescriptions.branch_id' => [$f['pending']->id, $otherBranch->id, []],
        'prescriptions.created_by' => [$f['pending']->id, $otherUser->id, []],
    };
    DB::table($table)->where('id', $rowId)->update([$column => $parentId]);

    expectAudit($org, [...$others, 'Organization links' => ["$table $rowId: $column $parentId belongs to another organization"]]);
})->with(array_map(fn (array $link): string => $link[0].'.'.$link[1], IntegrityAudit::LINKS));

// --- Settings -------------------------------------------------------------------------------------------------------

it('reports an organization without its settings row', function () {
    $f = auditFixture();
    DB::table('system_settings')->where('organization_id', $f['organization']->id)->delete();

    expectAudit($f['organization']->id, ['Settings' => ['no system_settings row']]);
});

it('accepts a logo inside the organization\'s folder and reports one outside it', function (string $path, bool $inside) {
    $f = auditFixture();
    $org = $f['organization']->id;
    DB::table('system_settings')->where('organization_id', $org)->update(['logo_path' => str_replace('{org}', (string) $org, $path)]);

    expectAudit($org, $inside ? [] : ['Settings' => ["the logo path is not inside logos/$org/"]]);
})->with([
    'its own folder' => ['logos/{org}/abc123.png', true],
    'another organization\'s folder' => ['logos/999999/abc123.png', false],
    'a folder that only starts with its id' => ['logos/{org}0/abc123.png', false],
    'out of its folder with ..' => ['logos/{org}/../999999/abc123.png', false],
    'outside logos/' => ['abc123.png', false],
]);

// --- Isolation ------------------------------------------------------------------------------------------------------

it('reports broken references, links and settings of another organization only under that organization', function () {
    $f = auditFixture();
    test()->travelBack();
    $other = auditFixture();
    DB::table('prescriptions')->where('id', $other['pending']->id)->update(['prescription_reference' => 'PRE-1']);
    DB::table('purchases')->where('id', $other['draft']->id)->update(['branch_id' => $f['main']->id]);
    DB::table('system_settings')->where('organization_id', $other['organization']->id)->delete();

    expectAudit($f['organization']->id);
    expect(collect(app(IntegrityAudit::class)->run($other['organization']->id))->filter()->keys()->all())->toBe(['Reference numbers', 'Organization links', 'Settings']);
});

// --- Source scan ----------------------------------------------------------------------------------------------------

it('never writes, locks or caches', function () {
    expect(auditSourceProblems(file_get_contents(app_path('Support/IntegrityAudit.php'))))->toBe([]);
});

it('has a source scan that finds a write, a lock and a cache call', function (string $added, string $found) {
    $code = str_replace('public function organizationIds(): array'."\n    {", 'public function organizationIds(): array'."\n    {\n        $added", file_get_contents(app_path('Support/IntegrityAudit.php')));

    expect($code)->toContain($added)
        ->and(auditSourceProblems($code))->toBe([$found]);
})->with([
    'an update' => ["DB::table('organizations')->update(['name' => 'x']);", 'a write'],
    'a raw insert' => ["DB::select('INSERT INTO organizations (name) VALUES (1)');", 'a write'],
    'a row lock' => ["DB::table('organizations')->lockForUpdate()->get();", 'a lock'],
    'a raw FOR SHARE' => ["DB::select('SELECT id FROM organizations FOR SHARE');", 'a lock'],
    'a cache call' => ["Cache::remember('audit', 60, fn () => 1);", 'a cache call'],
]);

<?php

use App\Models\Branch;
use App\Models\Medicine;
use App\Models\MedicineBatch;
use App\Models\MedicineCategory;
use App\Models\Organization;
use App\Models\Prescription;
use App\Models\Purchase;
use App\Models\Receipt;
use App\Models\Sale;
use App\Models\User;
use App\Support\Money;
use App\Support\PrescriptionFieldRules;
use Dom\HTMLDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Testing\File;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind a different classes or traits.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

/**
 * A fresh organization with its main branch.
 *
 * @return array{0: Organization, 1: Branch}
 */
function organizationWithMainBranch(string $branchName = 'Main Branch'): array
{
    $organization = Organization::factory()->create();
    $branch = Branch::factory()->main()->create(['organization_id' => $organization->id, 'name' => $branchName]);

    return [$organization, $branch];
}

/**
 * A user of the given role ('admin', 'pharmacist' or 'cashier') in an organization and branch.
 *
 * @param  array<string, mixed>  $attributes
 */
function userWithRole(string $role, Organization $organization, ?Branch $branch, array $attributes = []): User
{
    return User::factory()->{$role}()->create([
        'organization_id' => $organization->id,
        'branch_id' => $branch?->id,
        ...$attributes,
    ]);
}

/**
 * A valid Add / Edit Branch form body.
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function branchPayload(array $overrides = []): array
{
    return [
        'name' => 'Test Branch',
        'code' => 'tb1',
        'phone' => '+256 700 000000',
        'email' => 'Test@Example.test',
        'address' => 'Plot 1, Test Road',
        ...$overrides,
    ];
}

/**
 * An Administrator signed in to a fresh organization that has only its main branch.
 *
 * @return array{0: User, 1: Organization, 2: Branch}
 */
function signedInAdministrator(): array
{
    [$organization, $main] = organizationWithMainBranch();
    $admin = userWithRole('admin', $organization, $main);
    test()->actingAs($admin);

    return [$admin, $organization, $main];
}

/**
 * A valid Add / Edit Category form body.
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function categoryPayload(array $overrides = []): array
{
    return [
        'name' => 'Antibiotics',
        'description' => 'Medicines that fight bacteria.',
        'status' => 'Active',
        ...$overrides,
    ];
}

/**
 * A fake uploaded CSV file with this content.
 */
function csvUpload(string $content, string $name = 'categories.csv'): File
{
    return UploadedFile::fake()->createWithContent($name, $content);
}

/**
 * A user of the given role signed in to a fresh organization with its main branch.
 *
 * @return array{0: User, 1: Organization, 2: Branch}
 */
function signedInAs(string $role): array
{
    [$organization, $main] = organizationWithMainBranch();
    $user = userWithRole($role, $organization, $main);
    test()->actingAs($user);

    return [$user, $organization, $main];
}

/**
 * A valid Add / Edit Supplier form body.
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function supplierPayload(array $overrides = []): array
{
    return [
        'name' => 'Acme Pharma Supplies',
        'contact_person' => 'Jane Doe',
        'phone' => '+256 700 000000',
        'email' => 'info@acme.test',
        'address' => 'Plot 1, Test Road',
        'notes' => 'Delivers on Mondays.',
        'status' => 'Active',
        ...$overrides,
    ];
}

/**
 * A valid Add / Edit Customer form body, with the hidden marker the real form posts (so a failed save shows the shared
 * error toast). `notes` is only read for a user who may see notes.
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function customerPayload(array $overrides = []): array
{
    return [
        'name' => 'Grace Nakato',
        'phone' => '+256 700 111222',
        'email' => 'grace@mail.test',
        'address' => 'Plot 4, Test Road',
        'notes' => 'Prefers morning visits.',
        '_page_form' => 'customer',
        ...$overrides,
    ];
}

/**
 * A valid Add User form body, with the hidden marker the real modal posts. `branch_id` is the test's main branch when
 * the test has set `$this->main`. The password is a throw-away test value.
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function userPayload(array $overrides = []): array
{
    return [
        'name' => 'New Person',
        'email' => 'new.person@example.test',
        'phone' => '+256 700 000000',
        'username' => 'newperson',
        'role' => 'CASHIER',
        'branch_id' => test()->main->id ?? null,
        'status' => 'Active',
        'password' => 'correct-horse-9',
        '_modal' => 'user-add',
        ...$overrides,
    ];
}

/**
 * A purchase in this organization and branch (its supplier and creator are made for the same organization).
 *
 * @param  array<string, mixed>  $attributes
 */
function makePurchase(Organization $organization, Branch $branch, array $attributes = []): Purchase
{
    return Purchase::factory()->create(['organization_id' => $organization->id, 'branch_id' => $branch->id, ...$attributes]);
}

/**
 * A valid New Purchase form body, with the hidden markers the real form posts. $items: [medicine id, quantity, unit cost] rows.
 *
 * @param  list<array{0: int, 1: int|string, 2: string}>  $items
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function purchasePayload(int $supplierId, array $items, int $branchId, array $overrides = []): array
{
    return [
        '_page_form' => 'purchase',
        'form_token' => Str::random(40),
        'form_branch_id' => (string) $branchId,
        'supplier_id' => (string) $supplierId,
        'purchase_date' => now()->toDateString(),
        'supplier_invoice_number' => 'INV-1',
        'notes' => 'A note',
        'items' => array_map(fn (array $row): array => ['medicine_id' => (string) $row[0], 'quantity' => (string) $row[1], 'unit_cost' => (string) $row[2]], $items),
        'form_complete' => '1',
        ...$overrides,
    ];
}

/**
 * A Draft in this organization and branch with one line per quantity (each a new Active medicine at UGX 1,000.50).
 *
 * @param  list<int>  $quantities
 */
function draftToReceive(Organization $organization, Branch $branch, array $quantities = [10, 4]): Purchase
{
    return Purchase::factory()
        ->withItems(array_map(fn (int $quantity): array => [$quantity, '1000.50'], $quantities))
        ->create(['organization_id' => $organization->id, 'branch_id' => $branch->id])
        ->load('items');
}

/**
 * A valid Receive Stock form body for a Draft: by default one batch row per item with the ordered quantity and an expiry a
 * year away. $rows replaces an item's rows: [item id => list of [batch number, quantity, manufacture date, expiry date]].
 *
 * @param  array<int, list<array{0: string, 1: int|string, 2: ?string, 3: string}>>  $rows
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function receivePayload(Purchase $purchase, array $rows = [], array $overrides = []): array
{
    $items = [];

    foreach ($purchase->items()->get() as $item) {
        $batches = $rows[$item->id] ?? [['LOT-'.$item->id, $item->quantity_ordered, null, now()->addYear()->toDateString()]];
        $items[$item->id] = ['batches' => array_map(fn (array $row): array => [
            'batch_number' => $row[0], 'quantity_received' => (string) $row[1], 'manufacture_date' => $row[2] ?? '', 'expiry_date' => $row[3],
        ], $batches)];
    }

    return [
        '_page_form' => 'receive',
        'form_token' => Str::random(40),
        'items' => $items,
        'form_complete' => '1',
        ...$overrides,
    ];
}

/**
 * A batch of this medicine in this branch (L11A stock tests), with what was received equal to what remains unless given.
 *
 * @param  array<string, mixed>  $attributes
 */
function stockBatch(Medicine $medicine, Branch $branch, int $remaining, string $expiry, array $attributes = []): MedicineBatch
{
    return MedicineBatch::factory()->create([
        'organization_id' => $medicine->organization_id, 'branch_id' => $branch->id, 'medicine_id' => $medicine->id,
        'quantity_received' => max($remaining, 1), 'quantity_remaining' => $remaining, 'expiry_date' => $expiry,
        ...$attributes,
    ]);
}

/**
 * A valid Adjust / Write Off modal body (L11B) for this batch, with the hidden fields the real modal posts: the page showed
 * the batch's current balance, in the batch's branch.
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function stockAdjustPayload(MedicineBatch $batch, string $type, int|string $quantity, array $overrides = []): array
{
    return [
        '_modal' => 'stock-adjust',
        'form_token' => Str::random(40),
        'form_branch_id' => (string) $batch->branch_id,
        'page' => '1',
        'type' => $type,
        'batch_id' => (string) $batch->id,
        'quantity' => (string) $quantity,
        'reason' => 'Count Correction',
        'notes' => 'Shelf count',
        'shown_remaining' => (string) $batch->quantity_remaining,
        ...$overrides,
    ];
}

/**
 * A valid Record Opening Stock modal body (L11B), opened in this branch: 50 units at UGX 2,500.50, expiring a year from now.
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function openingStockPayload(Branch $branch, array $overrides = []): array
{
    return [
        '_modal' => 'stock-opening',
        'form_token' => Str::random(40),
        'form_branch_id' => (string) $branch->id,
        'page' => '1',
        'batch_number' => 'OPEN-1',
        'quantity' => '50',
        'manufacture_date' => '',
        'expiry_date' => now()->addYear()->toDateString(),
        'unit_cost' => '2500.50',
        'notes' => '',
        ...$overrides,
    ];
}

/**
 * A valid Point of Sale checkout body (L12) for the active branch, with the hidden fields the real page posts.
 * $lines: [medicine, quantity] pairs; the shown total is worked out from the medicines' CURRENT prices (what the page
 * showed), and a Cash payment pays exactly that unless amount_paid is overridden.
 *
 * @param  list<array{0: Medicine, 1: int|string}>  $lines
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function salePayload(Branch $branch, array $lines, array $overrides = []): array
{
    $total = 0;
    foreach ($lines as [$medicine, $quantity]) {
        // selling_price is always "digits.two digits", so removing the point gives exact cents (no float). A deliberately
        // malformed quantity (a validation test) adds nothing.
        $whole = preg_match('/^[0-9]{1,5}$/', (string) $quantity) === 1 ? (int) $quantity : 0;
        $total += (int) str_replace('.', '', $medicine->fresh()->selling_price) * $whole;
    }

    return [
        'form_token' => Str::random(40),
        'form_branch_id' => (string) $branch->id,
        'customer_id' => '',
        'payment_method' => 'Cash',
        'amount_paid' => (string) intdiv($total, 100).($total % 100 ? '.'.str_pad((string) ($total % 100), 2, '0', STR_PAD_LEFT) : ''),
        'items' => array_map(fn (array $line): array => ['medicine_id' => (string) $line[0]->id, 'quantity' => (string) $line[1]], $lines),
        'shown_total_cents' => (string) $total,
        'form_complete' => '1',
        ...$overrides,
    ];
}

/**
 * An Active medicine of this organization at this selling price (L12 sale tests).
 *
 * @param  array<string, mixed>  $attributes
 */
function saleMedicine(Organization $organization, string $price = '1000.00', array $attributes = []): Medicine
{
    return Medicine::factory()->create(['organization_id' => $organization->id, 'selling_price' => $price, ...$attributes]);
}

/**
 * A sale with its receipt (L13 receipt tests) in this user's organization and working branch, made by $by (default: the
 * user). The receipt takes the sale's organization, branch, time and user, as the checkout writes them; a Cancelled sale's
 * receipt is voided at the cancellation time (the factories).
 *
 * @param  array<string, mixed>  $saleAttributes
 * @param  array<string, mixed>  $receiptAttributes
 */
function saleWithReceipt(User $user, array $saleAttributes = [], ?User $by = null, array $receiptAttributes = []): Receipt
{
    $sale = Sale::factory()->create(['organization_id' => $user->organization_id, 'branch_id' => $user->branch_id, 'user_id' => ($by ?? $user)->id, ...$saleAttributes]);

    return Receipt::factory()->create(['sale_id' => $sale->id, ...$receiptAttributes]);
}

/**
 * The SQL a callback runs, in order (transaction control statements are not queries and are not listed).
 *
 * @return list<string>
 */
function statementsOf(Closure $callback): array
{
    DB::flushQueryLog();
    DB::enableQueryLog();
    $callback();
    $queries = array_column(DB::getQueryLog(), 'query');
    DB::disableQueryLog();

    return $queries;
}

/** The position of the first statement matching every pattern, or null. */
function statementPosition(array $statements, string ...$patterns): ?int
{
    foreach ($statements as $position => $sql) {
        if (collect($patterns)->every(fn (string $pattern): bool => str_contains($sql, $pattern))) {
            return $position;
        }
    }

    return null;
}

/**
 * A valid Add Prescription form body (L14) in this branch: [medicine, quantity] pairs, no customer, today's date.
 *
 * @param  list<array{0: Medicine, 1: int|string}>  $lines
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function prescriptionPayload(Branch $branch, array $lines, array $overrides = []): array
{
    return [
        'form_token' => Str::random(40),
        'form_branch_id' => (string) $branch->id,
        'customer_id' => '',
        'prescriber_name' => 'Dr. Test Prescriber',
        'prescription_date' => now()->toDateString(),
        'notes' => '',
        'items' => array_map(fn (array $line): array => [
            'medicine_id' => (string) $line[0]->id,
            'quantity' => (string) $line[1],
            'dosage_instructions' => '',
            'duration' => '',
            'notes' => '',
        ], $lines),
        'form_complete' => '1',
        ...$overrides,
    ];
}

/**
 * A Pending prescription (L14) recorded in this user's organization and working branch by the user, with one item per
 * quantity (new Active medicines of the organization).
 *
 * @param  list<int>  $quantities
 * @param  array<string, mixed>  $attributes
 */
function prescriptionFor(User $user, array $quantities = [2], array $attributes = []): Prescription
{
    return Prescription::factory()->withItems($quantities)->create([
        'organization_id' => $user->organization_id,
        'branch_id' => $user->branch_id,
        'created_by' => $user->id,
        ...$attributes,
    ])->load('items');
}

/**
 * A valid Complete Sale body of the dispensing page (L14) for the prescription as it is now: Cash for exactly the total,
 * the total and the fingerprint the page would show.
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function dispensePayload(Prescription $prescription, array $overrides = []): array
{
    $prescription = $prescription->fresh(['items.medicine']);
    $total = $prescription->items->sum(fn ($item): int => $item->quantity * Money::toCents($item->medicine->selling_price));

    return [
        'form_token' => Str::random(40),
        'items_fingerprint' => PrescriptionFieldRules::fingerprint($prescription->customer_id, $prescription->items),
        'shown_total_cents' => (string) $total,
        'payment_method' => 'Cash',
        'amount_paid' => Money::fromCents($total),
        'form_complete' => '1',
        ...$overrides,
    ];
}

/**
 * The value printed on a shared stat card or dashboard KPI tile (`<span class="stat-label">Label</span><strong
 * class="stat-value">value</strong>`), as text ("12", "UGX 12,500.50"). L16 reconciliation tests.
 */
function statCardValue(string $html, string $label): string
{
    expect(preg_match('#<span class="stat-label">'.preg_quote(e($label), '#').'</span><strong class="stat-value">([^<]*)</strong>#', $html, $match))->toBe(1);

    return $match[1];
}

/** The total of a list footer ("Showing a–b of N <label>"). L16 reconciliation tests. */
function listFooterTotal(string $html): int
{
    expect(preg_match('#Showing \d+–\d+ of (\d+) #u', $html, $match))->toBe(1);

    return (int) $match[1];
}

/**
 * Every "UGX ..." amount printed as `<td class="numeric"><strong>UGX ...</strong></td>` (the Sales History Total
 * column), added up in cents. L16 reconciliation tests.
 */
function listedMoneyCents(string $html): int
{
    preg_match_all('#<td class="numeric"><strong>UGX ([0-9,]+(?:\.[0-9]{2})?)</strong></td>#', $html, $matches);

    return array_sum(array_map(fn (string $amount): int => Money::toCents(str_replace(',', '', $amount)), $matches[1]));
}

/**
 * The rows of the page's main table (L17A reports and the module pages they are compared with), each a list of cell texts:
 * a cell's text is its first non-empty child (so "<strong>Name</strong><span>strength</span>" reads "Name", and
 * "15 Jun 2026<span>Expires today</span>" reads "15 Jun 2026"). The empty-state row (a colspan cell) is not a row.
 *
 * @return list<list<string>>
 */
function tableRows(string $html): array
{
    $document = HTMLDocument::createFromString($html, LIBXML_NOERROR);
    $rows = [];

    foreach ($document->querySelectorAll('main table tbody tr') as $row) {
        if ($row->querySelector('td[colspan]') !== null) {
            continue;
        }

        $cells = [];
        foreach ($row->querySelectorAll('td') as $cell) {
            $text = '';
            foreach ($cell->childNodes as $node) {
                $text = trim(preg_replace('/\s+/u', ' ', $node->textContent));
                if ($text !== '') {
                    break;
                }
            }
            $cells[] = $text;
        }
        $rows[] = $cells;
    }

    return $rows;
}

/**
 * The rows of EVERY page of a list, in order (page 1, 2, ... until the footer's total is reached). L17A reconciliation.
 *
 * @param  array<string, mixed>  $query
 * @return list<list<string>>
 */
function rowsOfEveryPage(string $route, array $query = []): array
{
    $rows = [];
    $page = 1;

    do {
        $html = test()->get(route($route, [...$query, 'page' => $page++]))->assertOk()->getContent();
        $total = listFooterTotal($html);
        $rows = [...$rows, ...tableRows($html)];
    } while (count($rows) < $total);

    return $rows;
}

/**
 * The L17A report fixture (call it with the clock at 2026-06-15, 30 warning days) in the signed-in user's organization:
 * besides $main, a Second (Active) and a Third (Inactive) branch, two categories, and stock in all three branches that gives
 * every report at least 9 rows in Main, with ties (equal saleable stock, equal names, equal expiry dates), expired,
 * expiring, depleted and safe batches, an Inactive medicine and a medicine without any batch. Another organization has
 * stock and a category of its own.
 *
 * @return array{second: Branch, third: Branch, categoryA: MedicineCategory, categoryB: MedicineCategory}
 */
function reportFixture(Organization $organization, Branch $main): array
{
    $second = Branch::factory()->create(['organization_id' => $organization->id, 'name' => 'Second Branch']);
    $third = Branch::factory()->inactive()->create(['organization_id' => $organization->id, 'name' => 'Third Branch']);
    $categoryA = MedicineCategory::factory()->create(['organization_id' => $organization->id, 'name' => 'Category A']);
    $categoryB = MedicineCategory::factory()->create(['organization_id' => $organization->id, 'name' => 'Category B']);
    $make = fn (string $name, int $reorder, MedicineCategory $category, array $extra = []): Medicine => Medicine::factory()->create([
        'organization_id' => $organization->id, 'name' => $name, 'reorder_level' => $reorder, 'medicine_category_id' => $category->id, ...$extra,
    ]);

    // Ten low-stock medicines in Main: saleable 1, 1, 2, 2, ... 5, 5 (ties on saleable stock), expiring 10 to 14 June
    // (expired) and 15 to 19 June (Expiring Soon), two batches per date (ties on expiry date).
    foreach (range(1, 10) as $i) {
        $medicine = $make('Rec Bulk '.chr(64 + $i), 10, $i % 2 ? $categoryA : $categoryB);
        stockBatch($medicine, $main, intdiv($i + 1, 2), '2026-06-'.(14 + intdiv($i + 1, 2)));   // 15..19 June: saleable
        stockBatch($medicine, $main, $i, '2026-06-'.(9 + intdiv($i + 1, 2)));                  // 10..14 June: expired
        stockBatch($medicine, $second, 20 * $i, '2027-01-0'.min($i, 9));                       // Second: safe, In Stock
    }
    // Two medicines with the same name and the same saleable stock: only the id breaks the tie.
    foreach (range(1, 2) as $twin) {
        stockBatch($make('Rec Twin', 10, $categoryA), $main, 3, '2026-06-18');
    }
    $inactive = $make('Rec Old', 5, $categoryA, ['status' => 'Inactive']);
    stockBatch($inactive, $main, 4, '2026-06-01');      // expired, an Inactive medicine
    stockBatch($inactive, $main, 6, '2026-06-30');
    stockBatch($inactive, $third, 8, '2026-06-12');
    $para = $make('Rec Para', 5, $categoryB);
    stockBatch($para, $main, 30, '2027-01-01');          // In Stock
    stockBatch($para, $main, 0, '2026-06-20');           // depleted: never an alert
    stockBatch($para, $second, 2, '2026-06-15');         // expires today: still saleable
    stockBatch($para, $third, 3, '2026-07-15');          // the last warning day
    $make('Rec Empty', 1, $categoryB);                   // no batch anywhere: Out of Stock, no valid batch

    $other = Organization::factory()->create();
    $foreign = Medicine::factory()->create(['organization_id' => $other->id, 'name' => 'Rec Foreign']);
    stockBatch($foreign, Branch::factory()->create(['organization_id' => $other->id, 'name' => 'Foreign Branch']), 999, '2026-06-20');
    MedicineCategory::factory()->create(['organization_id' => $other->id, 'name' => 'Foreign Category']);

    return ['second' => $second, 'third' => $third, 'categoryA' => $categoryA, 'categoryB' => $categoryB];
}

/**
 * The reference numbers linked in the dashboard tables (`<a href="..." class="reference text-decoration-none">REF</a>`),
 * in page order. L16 tests.
 *
 * @return list<string>
 */
function dashboardLinkedReferences(string $html, string $prefix): array
{
    preg_match_all('#class="reference text-decoration-none">('.preg_quote($prefix, '#').'-[0-9-]+)</a>#', $html, $matches);

    return $matches[1];
}

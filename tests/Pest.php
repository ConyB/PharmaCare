<?php

use App\Enums\MovementDirection;
use App\Enums\MovementType;
use App\Enums\PaymentMethod;
use App\Enums\PurchaseStatus;
use App\Enums\SaleStatus;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\Medicine;
use App\Models\MedicineBatch;
use App\Models\MedicineCategory;
use App\Models\Organization;
use App\Models\Prescription;
use App\Models\Purchase;
use App\Models\Receipt;
use App\Models\Sale;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\PrescriptionService;
use App\Services\PurchaseService;
use App\Services\SaleCancellationService;
use App\Services\SaleCheckoutService;
use App\Services\StockAdjustmentService;
use App\Support\Brand;
use App\Support\IntegrityAudit;
use App\Support\Money;
use App\Support\PrescriptionFieldRules;
use Dom\HTMLDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Testing\File;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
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
 * The My Profile details form as the page posts it: the user's saved values (or the overrides) and the hidden marker.
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function profilePayload(User $user, array $overrides = []): array
{
    return [
        'name' => $user->name,
        'email' => $user->email,
        'phone' => $user->phone,
        'username' => $user->username,
        '_page_form' => 'profile',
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
 * A report page's rows (rowsOfEveryPage()) as its CSV export should hold them (L17C), worked out from the PAGE alone, never
 * from the export's own code: the Branch cell moved first (or, for Current Branch, where the table has no Branch column,
 * $currentBranch added first), the Action cell dropped, the inventory strength (read from the stacked cell by
 * inventoryStrengthsOfEveryPage()) put after the medicine name, and each screen value written as D26 says a file writes
 * it: "15 Jun 2026 9:05 AM" -> "2026-06-15 09:05", "15 Jun 2026" -> "2026-06-15", "UGX 2,500" -> "2500.00", "—" -> "".
 *
 * @param  'sales'|'inventory'|'purchases'|'low-stock'|'expiry'|'movements'  $tab
 * @param  list<list<string>>  $rows
 * @param  list<string>  $strengths
 * @return list<list<string>>
 */
function pageRowsAsCsv(string $tab, array $rows, ?string $currentBranch, array $strengths = []): array
{
    // Where the page puts the Branch column (with All Branches), and whether the table ends with an Action column.
    $branchAt = ['sales' => 2, 'purchases' => 3, 'movements' => 1][$tab] ?? 0;
    $hasAction = in_array($tab, ['sales', 'inventory', 'purchases'], true);

    $value = function (string $cell): string {
        if ($cell === '—') {
            return '';
        }
        if (preg_match('/^\d{2} [A-Z][a-z]{2} \d{4} \d{1,2}:\d{2} [AP]M$/', $cell)) {
            return Carbon\Carbon::createFromFormat('d M Y g:i A', $cell)->format('Y-m-d H:i');
        }
        if (preg_match('/^\d{2} [A-Z][a-z]{2} \d{4}$/', $cell)) {
            return Carbon\Carbon::createFromFormat('!d M Y', $cell)->format('Y-m-d');
        }
        if (preg_match('/^UGX ([\d,]+)(\.\d{2})?$/', $cell, $money)) {
            return str_replace(',', '', $money[1]).($money[2] ?? '.00');
        }

        return $cell;
    };

    return array_map(function (array $cells, int $index) use ($branchAt, $hasAction, $currentBranch, $tab, $strengths, $value): array {
        if ($hasAction) {
            array_pop($cells);
        }
        $branch = $currentBranch ?? array_splice($cells, $branchAt, 1)[0];
        $cells = array_map($value, $cells);
        if ($tab === 'inventory') {
            array_splice($cells, 1, 0, [$strengths[$index]]);
        }

        return [$branch, ...$cells];
    }, $rows, array_keys($rows));
}

/**
 * The strength under each medicine name on every page of the Inventory report (the stacked cell's second value), in row
 * order. L17C reconciliation.
 *
 * @param  array<string, mixed>  $query
 * @return list<string>
 */
function inventoryStrengthsOfEveryPage(array $query = []): array
{
    $strengths = [];
    $page = 1;

    do {
        $html = test()->get(route('reports.inventory', [...$query, 'page' => $page++]))->getContent();
        $document = HTMLDocument::createFromString($html, LIBXML_NOERROR);
        foreach ($document->querySelectorAll('main table tbody tr td .report-secondary') as $span) {
            $strengths[] = trim($span->textContent);
        }
    } while (count($strengths) < listFooterTotal($html));

    return $strengths;
}

/**
 * A report page's column titles as its CSV header row should read them: Branch first, the table's titles without Branch
 * and Action, and Strength after Medicine on the Inventory report (L17C).
 *
 * @return list<string>
 */
function pageHeadersAsCsv(string $html, string $tab): array
{
    $document = HTMLDocument::createFromString($html, LIBXML_NOERROR);
    $titles = [];
    foreach ($document->querySelectorAll('main table thead th') as $th) {
        $titles[] = trim($th->textContent);
    }
    $titles = array_values(array_diff($titles, ['Branch', 'Action']));
    if ($tab === 'inventory') {
        array_splice($titles, 1, 0, ['Strength']);
    }

    return ['Branch', ...$titles];
}

/**
 * The rows of a report's CSV export (L17C), the header row first, each a list of cell texts. Reads the streamed body as a
 * spreadsheet would: after the UTF-8 BOM (asserted), comma separated, quoted fields with doubled quotes, no escape
 * character. The line endings are asserted by the format tests, not here.
 *
 * @return list<list<string>>
 */
function csvExportRows(TestResponse $response): array
{
    $content = $response->streamedContent();
    expect(substr($content, 0, 3))->toBe("\xEF\xBB\xBF");

    $stream = fopen('php://memory', 'r+');
    fwrite($stream, substr($content, 3));
    rewind($stream);
    $rows = [];
    while (($row = fgetcsv($stream, null, ',', '"', '')) !== false) {
        $rows[] = $row;
    }
    fclose($stream);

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
 * The L17B period-report fixture (call it with the clock at 2026-06-15 10:00 Africa/Kampala) in the signed-in user's
 * organization: besides $main, a Second (Active) and a Third (Inactive) branch, and in all three:
 *  - sales on the edges of every preset (00:00:00 and 23:59:59 around today, 9 June, 1 June and 17 May), the same
 *    date-time in all three branches (10 June 12:00), Completed and Cancelled, Cash and Mobile Money, walk-in and named
 *    customers, three sellers, a dispensing sale; at least 9 in Main within Last 30 Days;
 *  - purchases of every status on the same edges (purchase_date), with invoice numbers, an Active and an Inactive supplier,
 *    received by another user than the creator, two on the same date;
 *  - a stock movement of every type on the same edges, one without a batch and without a user.
 * Another organization has the same kinds of records at the same times (they must never appear).
 *
 * @return array{second: Branch, third: Branch, cashier: User, seller: User, creator: User, receiver: User, customer: Customer, supplier: Supplier, oldSupplier: Supplier, medicine: Medicine}
 */
function periodReportFixture(Organization $organization, Branch $main): array
{
    $second = Branch::factory()->create(['organization_id' => $organization->id, 'name' => 'Second Branch']);
    $third = Branch::factory()->inactive()->create(['organization_id' => $organization->id, 'name' => 'Third Branch']);
    $cashier = userWithRole('cashier', $organization, $main, ['name' => 'Rec Cashier']);
    $seller = userWithRole('pharmacist', $organization, $main, ['name' => 'Rec Seller']);
    $creator = userWithRole('admin', $organization, null, ['name' => 'Rec Creator']);
    $receiver = userWithRole('pharmacist', $organization, $main, ['name' => 'Rec Receiver']);
    $customer = Customer::factory()->create(['organization_id' => $organization->id, 'name' => 'Rec Customer']);
    $supplier = Supplier::factory()->create(['organization_id' => $organization->id, 'name' => 'Rec Supplier']);
    $oldSupplier = Supplier::factory()->inactive()->create(['organization_id' => $organization->id, 'name' => 'Rec Old Supplier']);
    $medicine = Medicine::factory()->create(['organization_id' => $organization->id, 'name' => 'Rec Movement Med']);

    $sale = fn (Branch $branch, string $at, string $total, array $extra = []): Sale => Sale::factory()->create([
        'organization_id' => $branch->organization_id, 'branch_id' => $branch->id, 'user_id' => $seller->id, 'sale_date' => $at,
        'subtotal' => $total, 'total_amount' => $total, 'amount_paid' => $total, ...$extra,
    ]);
    $mobile = ['payment_method' => PaymentMethod::MobileMoney];
    $cancelled = ['status' => SaleStatus::Cancelled];

    $sale($main, '2026-06-15 09:00:00', '1000.00');
    $sale($main, '2026-06-15 00:00:00', '2500.50', [...$mobile, 'customer_id' => $customer->id]);   // today's first second
    $sale($main, '2026-06-14 23:59:59', '1000.00', ['user_id' => $cashier->id]);                   // yesterday's last second
    $sale($main, '2026-06-09 00:00:00', '4000.00', [...$mobile, ...$cancelled]);                     // Last 7 Days' first second
    $sale($main, '2026-06-08 23:59:59', '1500.00', ['customer_id' => $customer->id]);
    $sale($main, '2026-06-01 00:00:00', '2000.00', $mobile);                                         // This Month's first second
    $sale($main, '2026-05-31 23:59:59', '3000.00');
    $sale($main, '2026-05-17 00:00:00', '1001.00', ['user_id' => $cashier->id]);                   // Last 30 Days' first second
    $sale($main, '2026-05-16 23:59:59', '5000.00');
    $sale($main, '2026-06-10 12:00:00', '1000.00');                                                  // the same time in every branch
    $sale($main, '2026-06-12 08:00:00', '1200.00', ['user_id' => $cashier->id, ...$cancelled]);
    // A dispensing sale is a sale like any other (ROADMAP L14).
    $prescription = Prescription::factory()->dispensed()->create(['organization_id' => $organization->id, 'branch_id' => $main->id, 'created_by' => $seller->id]);
    $sale($main, '2026-06-13 15:30:00', '700.00', ['prescription_id' => $prescription->id, 'customer_id' => $customer->id]);
    $sale($second, '2026-06-10 12:00:00', '900.00', $mobile);
    $sale($second, '2026-06-15 08:00:00', '1100.00');
    $sale($second, '2026-05-20 10:00:00', '600.00', $cancelled);
    $sale($third, '2026-06-10 12:00:00', '800.00');
    $sale($third, '2026-06-02 11:00:00', '300.00', $mobile);

    $purchase = fn (Branch $branch, string $date, PurchaseStatus $status, string $total, array $extra = []): Purchase => Purchase::factory()->create([
        'organization_id' => $branch->organization_id, 'branch_id' => $branch->id, 'supplier_id' => $supplier->id, 'created_by' => $creator->id,
        'purchase_date' => $date, 'status' => $status, 'subtotal' => $total, 'total_amount' => $total,
        'received_by' => $status === PurchaseStatus::Received ? $receiver->id : null,
        'received_at' => $status === PurchaseStatus::Received ? $date.' 12:00:00' : null, ...$extra,
    ]);

    $purchase($main, '2026-06-15', PurchaseStatus::Draft, '10000.00', ['supplier_invoice_number' => 'INV-REC-1']);
    $purchase($main, '2026-06-14', PurchaseStatus::Received, '20000.50', ['supplier_invoice_number' => 'INV-REC-2']);
    $purchase($main, '2026-06-09', PurchaseStatus::Received, '30000.00', ['supplier_id' => $oldSupplier->id]);
    $purchase($main, '2026-06-08', PurchaseStatus::Cancelled, '40000.00');
    $purchase($main, '2026-06-01', PurchaseStatus::Received, '15000.00');
    $purchase($main, '2026-05-31', PurchaseStatus::Draft, '5000.00');
    $purchase($main, '2026-05-17', PurchaseStatus::Received, '7000.00');
    $purchase($main, '2026-05-16', PurchaseStatus::Received, '9000.00');
    $purchase($main, '2026-06-10', PurchaseStatus::Received, '1000.00');
    $purchase($main, '2026-06-10', PurchaseStatus::Draft, '2000.00');
    $purchase($second, '2026-06-10', PurchaseStatus::Received, '3000.00', ['supplier_invoice_number' => 'INV-SECOND']);
    $purchase($second, '2026-05-20', PurchaseStatus::Draft, '4000.00');
    $purchase($third, '2026-06-10', PurchaseStatus::Received, '6000.00');

    $batches = collect([$main, $second, $third])->mapWithKeys(fn (Branch $branch): array => [$branch->id => stockBatch($medicine, $branch, 100, '2027-06-30', ['batch_number' => 'MV-'.$branch->name])]);
    $movement = fn (Branch $branch, string $at, MovementType $type, int $quantity, array $extra = []): StockMovement => StockMovement::factory()->create([
        'medicine_batch_id' => $batches[$branch->id]->id, 'movement_type' => $type, 'direction' => $type->direction(), 'quantity' => $quantity,
        'user_id' => $seller->id, 'occurred_at' => $at, 'reference_number' => 'REF-'.$type->value, ...$extra,
    ]);

    $movement($main, '2026-06-15 09:00:00', MovementType::Sale, 2);
    $movement($main, '2026-06-15 00:00:00', MovementType::SaleCancelled, 2);
    $movement($main, '2026-06-14 23:59:59', MovementType::PurchaseReceipt, 50, ['user_id' => $receiver->id]);
    $movement($main, '2026-06-09 00:00:00', MovementType::AdjustmentIn, 5);
    $movement($main, '2026-06-08 23:59:59', MovementType::AdjustmentOut, 3);
    $movement($main, '2026-06-01 00:00:00', MovementType::Expired, 4);
    $movement($main, '2026-05-31 23:59:59', MovementType::Damaged, 1);
    $movement($main, '2026-05-17 00:00:00', MovementType::Sale, 6, ['user_id' => $cashier->id]);
    $movement($main, '2026-05-16 23:59:59', MovementType::PurchaseReceipt, 70);
    $movement($main, '2026-06-10 12:00:00', MovementType::Sale, 1);
    // A movement without a batch, a user or a reference (the columns are nullable).
    StockMovement::factory()->create([
        'medicine_batch_id' => null, 'organization_id' => $organization->id, 'branch_id' => $main->id, 'medicine_id' => $medicine->id,
        'movement_type' => MovementType::AdjustmentIn, 'direction' => MovementDirection::In, 'quantity' => 9, 'user_id' => null,
        'reference_number' => null, 'occurred_at' => '2026-06-11 10:00:00',
    ]);
    $movement($second, '2026-06-10 12:00:00', MovementType::Sale, 3);
    $movement($second, '2026-06-03 10:00:00', MovementType::PurchaseReceipt, 40);
    $movement($third, '2026-06-10 12:00:00', MovementType::Expired, 7);

    // Another organization: the same kinds of records at the same times.
    [$other, $foreignBranch] = organizationWithMainBranch('Foreign Branch');
    Sale::factory()->create(['organization_id' => $other->id, 'branch_id' => $foreignBranch->id, 'sale_date' => '2026-06-15 09:00:00', 'total_amount' => '99999.00', 'subtotal' => '99999.00', 'amount_paid' => '99999.00']);
    Purchase::factory()->create(['organization_id' => $other->id, 'branch_id' => $foreignBranch->id, 'purchase_date' => '2026-06-15', 'total_amount' => '99999.00', 'supplier_invoice_number' => 'INV-REC-FOREIGN']);
    StockMovement::factory()->create(['medicine_batch_id' => stockBatch(Medicine::factory()->create(['organization_id' => $other->id, 'name' => 'Rec Foreign Med']), $foreignBranch, 5, '2027-01-01')->id, 'occurred_at' => '2026-06-15 09:00:00']);

    return ['second' => $second, 'third' => $third, 'cashier' => $cashier, 'seller' => $seller, 'creator' => $creator, 'receiver' => $receiver,
        'customer' => $customer, 'supplier' => $supplier, 'oldSupplier' => $oldSupplier, 'medicine' => $medicine];
}

/*
 * Row mappings between a report and its module page (moved unchanged from ReportReconciliationTest and
 * PeriodReportReconciliationTest in L20A so the busy-day test uses the same ones; L17A / L17B reconciliation).
 */

/** An Inventory Report row as the Current Stock columns it shares: medicine, category, saleable, reorder, status, nearest expiry. */
function inventoryAsStockRow(array $row): array
{
    return [$row[0], $row[1], $row[3], $row[4], $row[5], $row[6] === 'No valid batch' ? '—' : $row[6]];
}

/** A Current Stock row reduced to the same columns. */
function stockAsInventoryRow(array $row): array
{
    return [$row[0], $row[1], $row[2], $row[3], $row[4], $row[6]];
}

/** A Low Stock Alerts row without its Actions cell: the Low Stock Report's columns, in the same order. */
function alertWithoutActions(array $row): array
{
    return array_slice($row, 0, -1);
}

/** A Sales Report row as the Sales History columns it shares: reference, date, customer, seller, total, payment, status. */
function salesReportAsHistoryRow(array $row): array
{
    return [$row[0], substr($row[1], 0, 11), $row[2], $row[3], $row[5], $row[4], $row[6]];
}

/** A Sales History row reduced to the same columns (its Date cell reads "15 Jun 2026", the time is a second element). */
function historyAsSalesReportRow(array $row): array
{
    return [$row[0], $row[1], $row[2], $row[3], $row[5], $row[6], $row[7]];
}

/** The total of the "UGX ..." texts of some rows' column, in cents. */
function rowsMoneyCents(array $rows, int $column): int
{
    return array_sum(array_map(fn (array $row): int => Money::toCents(str_replace(['UGX ', ','], '', $row[$column])), $rows));
}

/** A Purchases Report row as the Purchases list columns it shares: reference, supplier, date, total, status. */
function purchaseReportAsListRow(array $row): array
{
    return [$row[0], $row[3], $row[2], $row[5], $row[4]];
}

/** A Purchases list row reduced to the same columns. */
function purchaseListAsReportRow(array $row): array
{
    return [$row[0], $row[1], $row[2], $row[4], $row[5]];
}

/** Every row of the Purchases list; an empty list is the empty state, with no table or footer. */
function purchaseListRows(array $query): array
{
    if (str_contains(test()->get(route('purchases.index', $query))->assertOk()->getContent(), 'No purchases found.')) {
        return [];
    }

    return rowsOfEveryPage('purchases.index', $query);
}

/**
 * A Stock Movement Report row as the Stock Movements page's columns: date, medicine, batch, type, direction, quantity,
 * reference, user (the page's Date cell reads "15 Jun 2026", its time is a second element).
 */
function movementReportAsLedgerRow(array $row): array
{
    return [substr($row[0], 0, 11), ...array_slice($row, 1, 7)];
}

/** A Stock Movements page row in the report's words: its missing batch and user texts and its IN / OUT. */
function ledgerAsMovementReportRow(array $row): array
{
    return [$row[0], $row[1], $row[2] === 'Unavailable batch' ? '—' : $row[2], $row[3], MovementDirection::from($row[4])->shortLabel(), $row[5], $row[6], $row[7] === 'Unattributed' ? 'Unavailable' : $row[7]];
}

/** The units of some report-shaped rows (direction at $direction, quantity next to it) moved in one direction. */
function rowsUnits(array $rows, string $wanted, int $direction): int
{
    return array_sum(array_map(fn (array $row): int => $row[$direction] === $wanted ? (int) $row[$direction + 1] : 0, $rows));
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

/**
 * A real PNG of any size (L19 logo tests), built from bytes so no GD or Imagick is needed: 8-bit grayscale, every pixel
 * white. finfo and getimagesize() read it as a real image/png of $width x $height.
 */
function pngImage(int $width = 1, int $height = 1): string
{
    $chunk = fn (string $type, string $data): string => pack('N', strlen($data)).$type.$data.pack('N', crc32($type.$data));
    $rows = str_repeat("\0".str_repeat("\xFF", $width), $height);

    return "\x89PNG\r\n\x1a\n".$chunk('IHDR', pack('NNCCCCC', $width, $height, 8, 0, 0, 0, 0)).$chunk('IDAT', gzcompress($rows)).$chunk('IEND', '');
}

/**
 * Tiny real images of the other types (L19 logo tests), as bytes: 'jpg', 'webp' and 'gif' (1 x 1 pixel each) and 'svg'
 * (with a script, the reason SVG is refused).
 */
function imageBytes(string $type): string
{
    return match ($type) {
        'png' => pngImage(),
        'jpg' => base64_decode('/9j/4AAQSkZJRgABAQEASABIAAD/2wBDAP//////////////////////////////////////////////////////////////////////////////////////wgALCAABAAEBAREA/8QAFBABAAAAAAAAAAAAAAAAAAAAAP/aAAgBAQABPxA='),
        'webp' => base64_decode('UklGRhoAAABXRUJQVlA4TA0AAAAvAAAAEAcQERGIiP4HAA=='),
        'gif' => base64_decode('R0lGODlhAQABAIAAAP///wAAACH5BAEAAAAALAAAAAABAAEAAAICRAEAOw=='),
        'svg' => '<svg xmlns="http://www.w3.org/2000/svg" width="10" height="10"><script>alert(1)</script></svg>',
    };
}

/**
 * An uploaded logo file with these bytes, file name and browser type (L19).
 *
 * A REAL UploadedFile in test mode, not UploadedFile::fake(): the fake reports its type from the file NAME, which would
 * hide exactly what the logo rules check (the type is read from the CONTENT here, as for a real upload).
 */
function logoUpload(string $bytes, string $clientName = 'logo.png', string $clientType = 'image/png', int $error = UPLOAD_ERR_OK): UploadedFile
{
    $path = tempnam(sys_get_temp_dir(), 'logo');
    file_put_contents($path, $bytes);

    return new UploadedFile($path, $clientName, $clientType, $error, true);
}

/**
 * Puts a logo file on the (faked) branding disk at logos/<organization id>/<random>.<ext>, as an upload stores it, and
 * makes it the organization's current logo. Returns the stored path.
 */
function storeLogo(SystemSetting $settings, string $type = 'png'): string
{
    $path = 'logos/'.$settings->organization_id.'/'.Str::random(40).'.'.$type;
    Brand::logoDisk()->put($path, imageBytes($type));
    $settings->forceFill(['logo_path' => $path])->save();

    return $path;
}

/**
 * An Administrator signed in to a fresh organization that has its main branch and its settings row (L19).
 *
 * @param  array<string, mixed>  $settings  settings column values
 * @return array{0: User, 1: Organization, 2: Branch, 3: SystemSetting}
 */
function signedInSettingsAdministrator(array $settings = []): array
{
    [$admin, $organization, $main] = signedInAdministrator();

    return [$admin, $organization, $main, SystemSetting::factory()->for($organization)->create($settings)];
}

/**
 * A Received purchase made through the real services (L20A): PurchaseService::create() as a Draft in this branch, then
 * PurchaseService::receive(). $lines: [medicine, quantity, unit cost]; $batches: per line index, the [batch number,
 * quantity, expiry date] rows to receive (default one row, LOT-<item id>, a year away).
 *
 * @param  list<array{0: Medicine, 1: int, 2: string}>  $lines
 * @param  array<int, list<array{0: string, 1: int, 2: string}>>  $batches
 */
function receivedPurchase(User $actor, Branch $branch, Supplier $supplier, array $lines, array $batches = []): Purchase
{
    $purchase = draftPurchase($actor, $branch, $supplier, $lines);
    $rows = [];

    foreach ($purchase->items()->orderBy('id')->get()->values() as $index => $item) {
        if (isset($batches[$index])) {
            $rows[$item->id] = array_map(fn (array $row): array => [$row[0], $row[1], null, $row[2]], $batches[$index]);
        }
    }

    return app(PurchaseService::class)->receive($actor, $branch, $purchase, receivePayload($purchase, $rows));
}

/**
 * A Draft purchase made through PurchaseService::create() (L20A). $lines: [medicine, quantity, unit cost].
 *
 * @param  list<array{0: Medicine, 1: int, 2: string}>  $lines
 */
function draftPurchase(User $actor, Branch $branch, Supplier $supplier, array $lines): Purchase
{
    return app(PurchaseService::class)->create($actor, $branch,
        ['supplier_id' => $supplier->id, 'supplier_invoice_number' => null, 'purchase_date' => now()->toDateString(), 'notes' => null],
        array_map(fn (array $line): array => ['medicine_id' => $line[0]->id, 'quantity' => $line[1], 'unit_cost' => $line[2]], $lines),
    );
}

/** A batch made by Record Opening Stock through StockAdjustmentService (L20A), a year away unless an expiry is given. */
function openingStockBatch(User $admin, Branch $branch, Medicine $medicine, int $quantity, string $batchNumber, ?string $expiry = null): MedicineBatch
{
    $movement = app(StockAdjustmentService::class)->recordOpeningStock($admin, $branch, $medicine, openingStockPayload($branch, [
        'batch_number' => $batchNumber, 'quantity' => (string) $quantity, 'expiry_date' => $expiry ?? now()->addYear()->toDateString(),
    ]));

    return MedicineBatch::findOrFail($movement->medicine_batch_id);
}

/** An Adjustment In / Out, Expired or Damaged action on this batch through StockAdjustmentService (L20A). */
function adjustmentOf(User $admin, MedicineBatch $batch, string $type, int $quantity): StockMovement
{
    $batch = $batch->fresh();

    return app(StockAdjustmentService::class)->adjust($admin, Branch::findOrFail($batch->branch_id), Medicine::findOrFail($batch->medicine_id), stockAdjustPayload($batch, $type, $quantity));
}

/**
 * A checkout through SaleCheckoutService (L20A): [medicine, quantity] lines, Cash for exactly the total unless overridden.
 *
 * @param  list<array{0: Medicine, 1: int}>  $lines
 * @param  array<string, mixed>  $overrides
 */
function completedSale(User $seller, Branch $branch, array $lines, array $overrides = []): Sale
{
    return app(SaleCheckoutService::class)->checkout($seller, $branch, salePayload($branch, $lines, $overrides));
}

/** Cancel Sale through SaleCancellationService (L20A), as the modal sends it. */
function cancelSale(User $admin, Sale $sale): Sale
{
    return app(SaleCancellationService::class)->cancel($admin, Branch::findOrFail($sale->branch_id), $sale, ['reason' => 'Duplicate sale', 'note' => '', 'form_complete' => '1']);
}

/**
 * A prescription made through PrescriptionService::create() (L20A) in this branch: [medicine, quantity] lines.
 *
 * @param  list<array{0: Medicine, 1: int}>  $lines
 */
function recordedPrescription(User $user, Branch $branch, array $lines, ?Customer $customer = null): Prescription
{
    return app(PrescriptionService::class)->create($user, $branch,
        ['customer_id' => $customer?->id, 'prescriber_name' => 'Dr. Audit', 'prescription_date' => now()->toDateString(), 'notes' => null],
        array_map(fn (array $line): array => ['medicine_id' => $line[0]->id, 'quantity' => $line[1], 'dosage_instructions' => null, 'duration' => null, 'notes' => null], $lines),
    );
}

/**
 * A prescription recorded and then dispensed through SaleCheckoutService::dispense() (L20A). Returns the prescription
 * and its dispensing sale.
 *
 * @param  list<array{0: Medicine, 1: int}>  $lines
 * @return array{0: Prescription, 1: Sale}
 */
function dispensedPrescription(User $user, Branch $branch, array $lines, ?Customer $customer = null): array
{
    $prescription = recordedPrescription($user, $branch, $lines, $customer);
    $sale = app(SaleCheckoutService::class)->dispense($user, $branch, $prescription, dispensePayload($prescription));

    return [$prescription->fresh(), $sale];
}

/**
 * The L20A audit fixture: one organization in which every workflow was done through the real services, so the audit
 * finds nothing. Only the organization, branches, users, medicines (with their categories), the supplier, the customer
 * and the settings row come from factories. Day 0: a purchase received into Main with its first line split into two
 * batches, a Draft and a Cancelled purchase, Opening Stock in Main (one batch expiring in two days) and in Second. Then
 * the clock moves 3 days on: an Expired write-off, an Adjustment Out, an Adjustment In and a Damaged write-off, a Cash
 * sale over two batches (FEFO), a customer sale, a Mobile Money sale, a cancelled sale, a sale in Second, a dispensed
 * prescription and a Pending one.
 *
 * @return array<string, mixed>
 */
function auditFixture(): array
{
    [$organization, $main] = organizationWithMainBranch();
    $second = Branch::factory()->create(['organization_id' => $organization->id, 'name' => 'Second Branch']);
    $admin = userWithRole('admin', $organization, $main);
    $pharmacist = userWithRole('pharmacist', $organization, $main);
    $cashier = userWithRole('cashier', $organization, $main);
    $supplier = Supplier::factory()->create(['organization_id' => $organization->id]);
    $customer = Customer::factory()->create(['organization_id' => $organization->id]);
    $settings = SystemSetting::factory()->for($organization)->create();
    [$m1, $m2, $m3, $m4] = [saleMedicine($organization, '1000.00'), saleMedicine($organization, '2500.50'), saleMedicine($organization, '700.00'), saleMedicine($organization, '300.00')];

    $received = receivedPurchase($admin, $main, $supplier, [[$m1, 10, '400.00'], [$m2, 6, '1200.25']], [
        0 => [['LOT-A1', 4, now()->addMonths(6)->toDateString()], ['LOT-A2', 6, now()->addYear()->toDateString()]],
    ]);
    $draft = draftPurchase($admin, $main, $supplier, [[$m3, 5, '100.00']]);
    $cancelledPurchase = draftPurchase($admin, $main, $supplier, [[$m4, 2, '50.00']]);
    app(PurchaseService::class)->cancel($admin, $main, $cancelledPurchase);
    $openingM3 = openingStockBatch($admin, $main, $m3, 20, 'OPEN-M3');
    $shortM4 = openingStockBatch($admin, $main, $m4, 10, 'OPEN-M4', now()->addDays(2)->toDateString());
    $openingSecond = openingStockBatch($admin, $second, $m1, 8, 'OPEN-S1');

    test()->travel(3)->days();

    $expired = adjustmentOf($admin, $shortM4, 'EXPIRED', 4);
    $adjustmentOut = adjustmentOf($admin, $openingM3, 'ADJUSTMENT_OUT', 3);
    $adjustmentIn = adjustmentOf($admin, $openingM3, 'ADJUSTMENT_IN', 1);
    $damaged = adjustmentOf($admin, $openingM3, 'DAMAGED', 1);
    $sale = completedSale($cashier, $main, [[$m1, 6]]);
    $customerSale = completedSale($cashier, $main, [[$m2, 1]], ['customer_id' => (string) $customer->id]);
    $mobileSale = completedSale($pharmacist, $main, [[$m3, 2]], ['payment_method' => 'Mobile Money', 'amount_paid' => '']);
    $cancelledSale = cancelSale($admin, completedSale($admin, $main, [[$m2, 2]]));
    $secondSale = completedSale($admin, $second, [[$m1, 1]]);
    [$dispensed, $dispensingSale] = dispensedPrescription($pharmacist, $main, [[$m3, 1]], $customer);
    $pending = recordedPrescription($pharmacist, $main, [[$m2, 1]], $customer);

    return compact('organization', 'main', 'second', 'admin', 'pharmacist', 'cashier', 'supplier', 'customer', 'settings',
        'm1', 'm2', 'm3', 'm4', 'received', 'draft', 'cancelledPurchase', 'openingM3', 'shortM4', 'openingSecond',
        'expired', 'adjustmentOut', 'adjustmentIn', 'damaged', 'sale', 'customerSale', 'mobileSale', 'cancelledSale',
        'secondSale', 'dispensed', 'dispensingSale', 'pending');
}

/**
 * Asserts the WHOLE audit of an organization (L20A): every check empty except the ones given, which must hold exactly
 * these problems in this order.
 *
 * @param  array<string, list<string>>  $problems  check name => problems
 */
function expectAudit(int $organizationId, array $problems = []): void
{
    $expected = array_map(fn (): array => [], IntegrityAudit::CHECKS);

    foreach ($problems as $check => $list) {
        expect(array_key_exists($check, $expected))->toBeTrue();
        $expected[$check] = $list;
    }

    expect(app(IntegrityAudit::class)->run($organizationId))->toBe($expected);
}

/**
 * What the audit's source must never contain (L20A; comments are left out first): a write, a lock or a cache call.
 *
 * @return list<string>
 */
function auditSourceProblems(string $code): array
{
    $source = '';
    foreach (token_get_all($code) as $token) {
        if (! is_array($token) || ! in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true)) {
            $source .= is_array($token) ? $token[1] : $token;
        }
    }

    $patterns = [
        'a write' => '/->\s*(insert\w*|update\w*|upsert|delete|truncate|increment\w*|decrement\w*|save\w*|create\w*|forceFill|forceDelete|push|touch)\s*\(|DB::(insert|update|delete|statement|affectingStatement)\b|\b(INSERT|UPDATE|DELETE|REPLACE)\s+(INTO|\w+\s+SET)\b/i',
        'a lock' => '/\b(lockForUpdate|sharedLock|lock)\s*\(|for\s+update|for\s+share|lock\s+in\s+share\s+mode/i',
        'a cache call' => '/\bCache::|\bcache\s*\(|->\s*remember\w*\s*\(/i',
    ];

    return array_keys(array_filter($patterns, fn (string $pattern): bool => preg_match($pattern, $source) === 1));
}

/**
 * The settings row's stored columns, as the database holds them (L19 before / after comparisons).
 *
 * @return array<string, mixed>
 */
function settingsRow(SystemSetting|int $settings): array
{
    return (array) DB::table('system_settings')->where('id', $settings instanceof SystemSetting ? $settings->id : $settings)->first();
}

<?php

/*
 * THE BUSY REPORT FIXTURE (L17C, plan D26 item 13; first built for L17A / L17B, rebuilt here; L21 needs it again).
 * Fills `pharmacare_test` with report volumes so the report pages and their CSV exports can be timed:
 *
 *   one organization with Main Branch, Second Branch and Third Branch (Inactive), and another organization (its rows must
 *   never appear); 2,000 medicines of ours (every tenth Inactive) in 20 categories, 50 of the other organization;
 *   35,500 batches (20,000 Main, 10,000 Second, 5,000 Third, 500 other; expiries from two years back to two years ahead,
 *   every fifth depleted); 10,300 sales over the last year (7,000 / 2,000 / 1,000 / 300 other; one in ten Cancelled, four
 *   in ten with a customer); 2,001 purchases (1,400 / 400 / 200 / 1 other; Received, Draft and Cancelled); about 40,000 stock
 *   movements (sales, cancellations, receipts, adjustments and write-offs).
 *
 *   WARNING: IT WIPES pharmacare_test (migrate:fresh + RoleSeeder) and fills it with this test data. It never touches
 *   `pharmacare`.
 *
 *   php scripts/report-busy-fixture.php --wipe-pharmacare-test
 *
 * Run it from the project folder, never together with `php artisan test`, the Playwright run or the concurrency check (they
 * use the same database). Re-running it builds the same volumes again (the random values differ).
 *
 * Safety, before ANYTHING is written: the environment is `testing`, the default connection is `mysql`, the configured
 * database is `pharmacare_test` on port 3307, and the server itself says it is MySQL (not MariaDB), connected to
 * `pharmacare_test` on port 3307 (the checks of scripts/concurrency-check.php). The environment variables below are set for
 * this process only and win over .env (Laravel still reads .env for the server's host, user and password); this script
 * never prints or changes .env.
 *
 * The rows are test data built from the model factories (make(), never prototype data) and written in chunks of 1,000 with
 * plain inserts: real workflows are not used, so the stock balances are not a real history, but every column the reports
 * read is filled the way the workflows fill it. No sale items or receipts are made (no report reads them).
 */

use App\Enums\MovementType;
use App\Enums\PaymentMethod;
use App\Enums\PurchaseStatus;
use App\Enums\RecordStatus;
use App\Enums\SaleCancellationReason;
use App\Enums\SaleStatus;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\Medicine;
use App\Models\MedicineBatch;
use App\Models\MedicineCategory;
use App\Models\Organization;
use App\Models\Purchase;
use App\Models\Sale;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

const DATABASE = 'pharmacare_test';
const PORT = 3307;

$root = dirname(__DIR__);

foreach ([
    'APP_ENV' => 'testing', 'DB_CONNECTION' => 'mysql', 'DB_DATABASE' => DATABASE, 'DB_URL' => '',
    'CACHE_STORE' => 'array', 'SESSION_DRIVER' => 'array', 'QUEUE_CONNECTION' => 'sync', 'MAIL_MAILER' => 'array',
] as $name => $value) {
    putenv("$name=$value");
    $_ENV[$name] = $_SERVER[$name] = $value;
}

require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

// The guard. Nothing is written before it passes.
$problems = [];
if ($app->environment() !== 'testing') {
    $problems[] = 'the environment is "'.$app->environment().'", not "testing"';
}
if (config('database.default') !== 'mysql') {
    $problems[] = 'the default connection is "'.config('database.default').'", not "mysql"';
}
if (config('database.connections.mysql.database') !== DATABASE) {
    $problems[] = 'the configured database is "'.config('database.connections.mysql.database').'", not "'.DATABASE.'"';
}
if ((int) config('database.connections.mysql.port') !== PORT) {
    $problems[] = 'the configured port is "'.config('database.connections.mysql.port').'", not '.PORT;
}
if ($problems === []) {
    try {
        $server = DB::selectOne('select database() as db, version() as version, @@version_comment as comment, @@port as port');
        if ($server->db !== DATABASE) {
            $problems[] = 'the server says the connected database is "'.$server->db.'"';
        }
        if ((int) $server->port !== PORT) {
            $problems[] = 'the server says its port is '.$server->port;
        }
        if (stripos($server->version.' '.$server->comment, 'mariadb') !== false || stripos($server->comment, 'mysql') === false) {
            $problems[] = 'the server is not MySQL ("'.$server->comment.'")';
        }
    } catch (Throwable $error) {
        $problems[] = 'the database cannot be reached ('.get_class($error).')';
    }
}
if ($problems !== []) {
    fwrite(STDERR, 'STOPPED, nothing was changed: '.implode('; ', $problems).".\n");
    exit(2);
}
if (! in_array('--wipe-pharmacare-test', $argv, true)) {
    fwrite(STDERR, 'This script WIPES the database "'.DATABASE."\" (migrate:fresh). Run it again with --wipe-pharmacare-test to confirm.\n");
    exit(1);
}

$started = microtime(true);
echo 'Connected to MySQL '.$server->version.' on port '.$server->port.', database '.DATABASE.". Wiping it now.\n";
Artisan::call('migrate:fresh', ['--force' => true]);
Artisan::call('db:seed', ['--class' => 'RoleSeeder', '--force' => true]);

$today = CarbonImmutable::now('Africa/Kampala')->startOfDay();
$stamp = $today->format('Y-m-d H:i:s');
$password = Hash::make(Str::random(40));   // nobody signs in as these users

/** Writes factory-made rows (never saved one by one) in chunks of 1,000 and returns the new ids in order. */
$insert = function (string $model, array $rows): array {
    $table = (new $model)->getTable();
    $first = null;
    foreach (array_chunk($rows, 1000) as $chunk) {
        DB::table($table)->insert($chunk);
        $first ??= (int) DB::getPdo()->lastInsertId();
    }

    // Nothing else writes to this database while the script runs, so every id from the first one on is ours (counted).
    $ids = DB::table($table)->where('id', '>=', $first)->orderBy('id')->pluck('id')->all();
    if (count($ids) !== count($rows)) {
        throw new RuntimeException("Unexpected id count in $table.");
    }

    return $ids;
};

/** The storage form of a factory-made model (enums as their values, dates as text), with timestamps. */
$row = function ($model) use ($stamp): array {
    $attributes = $model->getAttributes();
    if ($model->usesTimestamps()) {
        $attributes['created_at'] ??= $stamp;
        $attributes['updated_at'] ??= $stamp;
    }

    return $attributes;
};

$pick = fn (array $values) => $values[array_rand($values)];
$dayIn = fn (int $from, int $to): CarbonImmutable => $today->addDays(random_int($from, $to));
$timeOn = fn (CarbonImmutable $day): string => $day->addSeconds(random_int(7 * 3600, 21 * 3600))->format('Y-m-d H:i:s');

// --- organizations, branches, users, categories, customers, suppliers -------------------------------------------------
$organization = Organization::factory()->create(['name' => 'Busy Report Pharmacy']);
$main = Branch::factory()->main()->create(['organization_id' => $organization->id, 'name' => 'Main Branch']);
$second = Branch::factory()->create(['organization_id' => $organization->id, 'name' => 'Second Branch']);
$third = Branch::factory()->inactive()->create(['organization_id' => $organization->id, 'name' => 'Third Branch']);
$other = Organization::factory()->create(['name' => 'Other Busy Pharmacy']);
$foreign = Branch::factory()->main()->create(['organization_id' => $other->id, 'name' => 'Foreign Branch']);

$admin = User::factory()->admin()->create(['organization_id' => $organization->id, 'branch_id' => null, 'name' => 'Busy Admin', 'email' => 'busy-admin@report.test', 'username' => 'busy.admin', 'password' => $password]);
$staff = [];
foreach ([$main, $second, $third, $foreign] as $branch) {
    $staff[$branch->id] = collect(range(1, 3))->map(fn (int $i) => User::factory()->{$i === 1 ? 'pharmacist' : 'cashier'}()->create([
        'organization_id' => $branch->organization_id, 'branch_id' => $branch->id, 'password' => $password,
        'name' => $branch->name.' Staff '.$i, 'email' => Str::slug($branch->name).'-'.$i.'@report.test', 'username' => Str::slug($branch->name, '.').'.'.$i,
    ]))->pluck('id')->all();
}
$foreignAdmin = User::factory()->admin()->create(['organization_id' => $other->id, 'branch_id' => null, 'password' => $password]);

$categories = $insert(MedicineCategory::class, array_map(fn (int $i) => $row(MedicineCategory::factory()->make(['organization_id' => $organization->id, 'name' => 'Busy Category '.str_pad((string) $i, 2, '0', STR_PAD_LEFT)])), range(1, 20)));
$foreignCategory = $insert(MedicineCategory::class, [$row(MedicineCategory::factory()->make(['organization_id' => $other->id, 'name' => 'Foreign Category']))])[0];
$customers = $insert(Customer::class, array_map(fn (int $i) => $row(Customer::factory()->make(['organization_id' => $organization->id])), range(1, 300)));
$suppliers = $insert(Supplier::class, array_map(fn (int $i) => $row(Supplier::factory()->make(['organization_id' => $organization->id, 'status' => $i % 6 ? RecordStatus::Active : RecordStatus::Inactive])), range(1, 30)));
$foreignSupplier = $insert(Supplier::class, [$row(Supplier::factory()->make(['organization_id' => $other->id]))])[0];

// --- medicines and batches ----------------------------------------------------------------------------------------------
$medicines = $insert(Medicine::class, array_map(fn (int $i) => $row(Medicine::factory()->make([
    'organization_id' => $organization->id, 'medicine_category_id' => $pick($categories), 'name' => 'Busy Med '.str_pad((string) $i, 4, '0', STR_PAD_LEFT),
    'reorder_level' => random_int(5, 400), 'status' => $i % 10 === 0 ? RecordStatus::Inactive : RecordStatus::Active,
])), range(1, 2000)));
$foreignMedicines = $insert(Medicine::class, array_map(fn (int $i) => $row(Medicine::factory()->make([
    'organization_id' => $other->id, 'medicine_category_id' => $foreignCategory, 'name' => 'Foreign Med '.$i,
])), range(1, 50)));

$batches = [];   // branch id => list of [batch id, medicine id]
foreach ([[$main, 20000, $medicines], [$second, 10000, $medicines], [$third, 5000, $medicines], [$foreign, 500, $foreignMedicines]] as [$branch, $count, $catalog]) {
    $rows = [];
    $medicineOf = [];
    foreach (range(1, $count) as $i) {
        $received = random_int(10, 500);
        $medicineOf[] = $medicineId = $catalog[($i - 1) % count($catalog)];
        $rows[] = $row(MedicineBatch::factory()->make([
            'organization_id' => $branch->organization_id, 'branch_id' => $branch->id, 'medicine_id' => $medicineId,
            'batch_number' => 'B'.$branch->id.'-'.str_pad((string) $i, 6, '0', STR_PAD_LEFT),
            'quantity_received' => $received, 'quantity_remaining' => $i % 5 === 0 ? 0 : random_int(1, $received),
            'purchase_cost' => random_int(100, 50000).'.00',
            'expiry_date' => $dayIn(-730, 730)->toDateString(), 'received_date' => $dayIn(-730, 0)->toDateString(),
        ]));
    }
    $batches[$branch->id] = array_map(null, $insert(MedicineBatch::class, $rows), $medicineOf);
}

// --- sales, purchases and the ledger --------------------------------------------------------------------------------------
$movements = [];
$movement = function (Branch $branch, array $batch, MovementType $type, int $quantity, ?int $userId, string $at, ?string $reference) use (&$movements, $row): void {
    $movements[] = $row(StockMovement::factory()->make([
        'medicine_batch_id' => $batch[0], 'organization_id' => $branch->organization_id, 'branch_id' => $branch->id, 'medicine_id' => $batch[1],
        'user_id' => $userId, 'movement_type' => $type, 'direction' => $type->direction(), 'quantity' => $quantity,
        'reference_number' => $reference, 'occurred_at' => $at,
    ]));
};

$saleNumber = ['ours' => 0, 'other' => 0];
foreach ([[$main, 7000], [$second, 2000], [$third, 1000], [$foreign, 300]] as [$branch, $count]) {
    $key = $branch->is($foreign) ? 'other' : 'ours';
    $rows = [];
    foreach (range(1, $count) as $i) {
        $at = $timeOn($dayIn(-364, 0));
        $cancelled = $i % 10 === 0;
        $total = random_int(5, 2000) * 500;
        $reference = 'SAL-'.substr($at, 0, 4).'-'.str_pad((string) ++$saleNumber[$key], 6, '0', STR_PAD_LEFT);
        $seller = $pick($staff[$branch->id]);
        $rows[] = $row(Sale::factory()->make([
            'organization_id' => $branch->organization_id, 'branch_id' => $branch->id, 'user_id' => $seller,
            'customer_id' => $key === 'ours' && $i % 5 < 2 ? $pick($customers) : null, 'sale_reference' => $reference, 'sale_date' => $at,
            'subtotal' => $total.'.00', 'total_amount' => $total.'.00', 'amount_paid' => $total.'.00', 'change_amount' => '0.00',
            'payment_method' => $i % 3 === 0 ? PaymentMethod::MobileMoney : PaymentMethod::Cash,
            'status' => $cancelled ? SaleStatus::Cancelled : SaleStatus::Completed,
            'cancelled_by' => $cancelled ? ($key === 'ours' ? $admin->id : $foreignAdmin->id) : null, 'cancelled_at' => $cancelled ? $at : null,
            'cancellation_reason' => $cancelled ? SaleCancellationReason::DuplicateSale : null,
        ]));
        foreach (range(1, random_int(1, 5)) as $line) {
            $batch = $pick($batches[$branch->id]);
            $quantity = random_int(1, 10);
            $movement($branch, $batch, MovementType::Sale, $quantity, $seller, $at, $reference);
            if ($cancelled) {
                $movement($branch, $batch, MovementType::SaleCancelled, $quantity, $admin->id, $at, $reference);
            }
        }
    }
    $insert(Sale::class, $rows);
}

$purchaseNumber = 0;
foreach ([[$main, 1400], [$second, 400], [$third, 200], [$foreign, 1]] as [$branch, $count]) {
    $rows = [];
    foreach (range(1, $count) as $i) {
        $day = $dayIn(-364, 0);
        $status = $i % 10 < 7 ? PurchaseStatus::Received : ($i % 10 < 9 ? PurchaseStatus::Draft : PurchaseStatus::Cancelled);
        $creator = $branch->is($foreign) ? $foreignAdmin->id : $admin->id;
        $receiver = $status === PurchaseStatus::Received ? $pick($staff[$branch->id]) : null;
        $total = random_int(10, 5000) * 1000;
        $reference = 'PUR-'.$day->format('Y').'-'.str_pad((string) ++$purchaseNumber, 6, '0', STR_PAD_LEFT);
        $rows[] = $row(Purchase::factory()->make([
            'organization_id' => $branch->organization_id, 'branch_id' => $branch->id,
            'supplier_id' => $branch->is($foreign) ? $foreignSupplier : $pick($suppliers), 'created_by' => $creator, 'received_by' => $receiver,
            'purchase_reference' => $reference, 'supplier_invoice_number' => $i % 4 ? 'INV-'.random_int(1000, 99999) : null,
            'purchase_date' => $day->toDateString(), 'status' => $status, 'subtotal' => $total.'.00', 'total_amount' => $total.'.00',
            'received_at' => $receiver === null ? null : $timeOn($day),
        ]));
        if ($receiver !== null) {
            foreach (range(1, random_int(2, 6)) as $line) {
                $movement($branch, $pick($batches[$branch->id]), MovementType::PurchaseReceipt, random_int(10, 500), $receiver, $timeOn($day), $reference);
            }
        }
    }
    $insert(Purchase::class, $rows);
}

$adjustments = [MovementType::AdjustmentIn, MovementType::AdjustmentOut, MovementType::Expired, MovementType::Damaged];
$adjustmentNumber = 0;
foreach ([[$main, 1300], [$second, 600], [$third, 300], [$foreign, 50]] as [$branch, $count]) {
    foreach (range(1, $count) as $i) {
        $movement($branch, $pick($batches[$branch->id]), $pick($adjustments), random_int(1, 20), $branch->is($foreign) ? $foreignAdmin->id : $admin->id,
            $timeOn($dayIn(-364, 0)), 'ADJ-'.$today->format('Y').'-'.str_pad((string) ++$adjustmentNumber, 6, '0', STR_PAD_LEFT));
    }
}

// The ledger in time order, as the workflows would have written it.
usort($movements, fn (array $a, array $b): int => strcmp($a['occurred_at'], $b['occurred_at']));
$insert(StockMovement::class, $movements);

$counts = fn (string $table, string $owner, string $key) => DB::table($table)->join($owner, "$owner.id", '=', "$table.$key")
    ->groupBy("$owner.id", "$owner.name")->orderBy("$owner.id")->selectRaw("$owner.name AS owner, COUNT(*) AS total")->get()
    ->map(fn ($count) => $count->owner.' '.number_format($count->total))->implode(', ');
echo str_pad('medicines', 18).$counts('medicines', 'organizations', 'organization_id')."\n";
foreach (['medicine_batches', 'sales', 'purchases', 'stock_movements'] as $table) {
    echo str_pad($table, 18).$counts($table, 'branches', 'branch_id')."\n";
}
printf("Today (Africa/Kampala): %s. Built in %.1f s.\n", $today->toDateString(), microtime(true) - $started);

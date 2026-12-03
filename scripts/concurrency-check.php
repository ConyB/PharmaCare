<?php

/*
 * REAL PARALLEL CHECK of the purchase, receiving, stock adjustment, checkout and cancellation locks (L9, L10, L11B, L12
 * and L12B, plan decisions D16, D17, D19, D20 and D21). Rounds A-F are the purchase saves; rounds G-K are receiving (PurchaseService::receive);
 * rounds L-Q are Opening Stock, adjustments and write-offs (StockAdjustmentService); rounds R-Z are Point of Sale
 * checkouts (SaleCheckoutService), and the script prints how long a checkout holds the organization row; rounds AA-AG are
 * sale cancellations (SaleCancellationService, L12B, plan D21), and it prints how long a cancellation holds it. Pest cannot do
 * this: RefreshDatabase wraps each test
 * in ONE transaction, so two requests never really run at the same time. This script starts separate PHP processes that
 * wait for the same instant and then hit the real routes and services together, on `pharmacare_test` ONLY.
 *
 *   WARNING: IT WIPES pharmacare_test (migrate:fresh) and fills it with its own test data.
 *
 *   php scripts/concurrency-check.php --wipe-pharmacare-test
 *
 * Run it from the project folder, never together with `php artisan test` or the Playwright run (they use the same database).
 *
 * Safety: before ANYTHING destructive, the parent and EVERY child process stop unless: the environment is `testing`, the
 * default connection is `mysql`, the configured database is `pharmacare_test` on port 3307, and the server itself says it
 * is MySQL (not MariaDB), connected to `pharmacare_test` on port 3307. The environment variables below are set by this
 * script for its own processes only; .env is never read or printed (Laravel reads it, this script never opens it).
 *
 * What it reports: for every scenario, how many requests succeeded, and the number of RETRIES. A retry means a request's
 * transaction was started again, which Laravel only does after a deadlock: any retry is something to explain, and makes
 * the exit code 3. Exit codes: 0 all good, 1 a check failed, 2 unsafe environment, 3 retries happened.
 *
 * What it proves and what it does not: it makes the interleavings below happen on THIS MySQL, many times. It cannot prove
 * the absence of every possible interleaving, and timing decides how tightly the processes overlap (a round reports when a
 * process arrived late at the starting line).
 */

use App\Enums\RecordStatus;
use App\Enums\RoleCode;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\Medicine;
use App\Models\MedicineBatch;
use App\Models\Organization;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\Supplier;
use App\Models\User;
use App\Services\BranchService;
use App\Services\MedicineService;
use App\Services\SaleCheckoutService;
use App\Services\SupplierService;
use App\Services\UserService;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Database\Events\TransactionBeginning;
use Illuminate\Database\Events\TransactionCommitted;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

/** Signs the child's request in as the given user (what actingAs does in a test), before the route middleware runs. */
final class ChildActingAs
{
    public static int $userId = 0;

    public function handle(Request $request, Closure $next): mixed
    {
        Auth::guard('web')->setUser(User::findOrFail(self::$userId));

        return $next($request);
    }
}

/**
 * The batches this script makes DIRECTLY in the database (worldBatch, saleBatch), with the balance the script gave each
 * one: the only batches allowed to have no creating movement in batchLedgerProblems(), and they start from that balance
 * (the script sometimes leaves room below quantity_received for Adjustment In rounds). Every other batch is made by
 * receiving or Opening Stock and must have exactly one creating movement.
 */
final class ScriptBatches
{
    /** @var array<int, int> batch id => the quantity_remaining the script created it with */
    public static array $start = [];
}

const DATABASE = 'pharmacare_test';
const PORT = 3307;

$root = dirname(__DIR__);

// 1. The environment this script runs in (real environment variables win over .env, which is never read here).
foreach ([
    'APP_ENV' => 'testing', 'DB_CONNECTION' => 'mysql', 'DB_DATABASE' => DATABASE, 'DB_URL' => '',
    'CACHE_STORE' => 'database', 'SESSION_DRIVER' => 'array', 'QUEUE_CONNECTION' => 'sync',
    'MAIL_MAILER' => 'array', 'BCRYPT_ROUNDS' => '4', 'APP_MAINTENANCE_DRIVER' => 'file',
] as $name => $value) {
    putenv("$name=$value");
    $_ENV[$name] = $_SERVER[$name] = $value;
}

$options = getopt('', ['child', 'wipe-pharmacare-test']);
$isChild = array_key_exists('child', $options);

require $root.'/vendor/autoload.php';

$app = require $root.'/bootstrap/app.php';
$httpKernel = $app->make(HttpKernel::class);
$httpKernel->bootstrap();

// 2. The guard. Nothing destructive happens before it passes, in the parent and in every child.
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

if ($isChild) {
    runChild($app, $httpKernel);
    exit(0);
}

if (! array_key_exists('wipe-pharmacare-test', $options)) {
    fwrite(STDERR, 'This script WIPES the database "'.DATABASE."\" (migrate:fresh). Run it again with --wipe-pharmacare-test to confirm.\n");
    exit(1);
}

exit(runParent($root));

// ---------------------------------------------------------------------------------------------------------------------
// Parent: build the data, start the rounds, check the results.
// ---------------------------------------------------------------------------------------------------------------------

function runParent(string $root): int
{
    $server = DB::selectOne('select version() as version, @@port as port');
    echo 'Connected to MySQL '.$server->version.' on port '.$server->port.', database '.DATABASE.". Wiping it now.\n";

    Artisan::call('migrate:fresh', ['--force' => true]);
    Artisan::call('db:seed', ['--class' => 'RoleSeeder', '--force' => true]);

    $world = buildWorld();
    $failures = [];
    $retries = 0;

    $report = function (string $name, array $results, array $problems) use (&$failures, &$retries): void {
        $ok = count(array_filter($results, fn (array $r): bool => $r['ok']));
        $roundRetries = array_sum(array_column($results, 'retries'));
        $late = count(array_filter($results, fn (array $r): bool => $r['late']));
        $retries += $roundRetries;

        printf("%-58s %d/%d ok, %d retries%s\n", $name, $ok, count($results), $roundRetries, $late > 0 ? ", $late process(es) arrived late (less overlap)" : '');

        foreach ($problems as $problem) {
            echo "    PROBLEM: $problem\n";
            $failures[] = $name.': '.$problem;
        }
    };

    // A. Eight purchases created at the same moment.
    $jobs = [];
    foreach (range(1, 8) as $n) {
        $jobs[] = purchaseCreateJob($world, $n % 2 === 0 ? 'admin1' : 'admin2');
    }
    $results = runRound($root, $jobs);
    $references = DB::table('purchases')->where('organization_id', $world['org'])->orderBy('purchase_reference')->pluck('purchase_reference')->all();
    $expected = array_map(fn (int $n): string => 'PUR-'.now()->format('Y').'-'.str_pad((string) $n, 6, '0', STR_PAD_LEFT), range(1, 8));
    $report('A. 8 purchases created together', $results, array_merge(
        failedOnes($results, fn (array $r): bool => ($r['data']['status'] ?? 0) === 302),
        $references === $expected ? [] : ['references are '.implode(',', $references).' (expected 1 to 8, each once)'],
    ));

    // B. Purchases while suppliers, medicines, users and branches of the same organization are being saved (5 rounds).
    foreach (range(1, 5) as $round) {
        $before = (int) DB::table('purchases')->where('organization_id', $world['org'])->count();
        $jobs = [];
        foreach (range(1, 4) as $n) {
            $jobs[] = purchaseCreateJob($world, $n % 2 === 0 ? 'admin1' : 'admin2');
        }
        foreach (range(1, 3) as $n) {
            $jobs[] = ['task' => 'supplier-update', 'supplier_id' => $world['suppliers'][$n]];
        }
        foreach (range(1, 3) as $n) {
            $jobs[] = ['task' => 'medicine-update', 'medicine_id' => $world['medicines'][$n]];
        }
        foreach (range(1, 2) as $n) {
            $jobs[] = ['task' => 'user-create', 'actor_id' => $world['admin1'], 'branch_id' => $world['main'], 'tag' => $round.'-'.$n.'-'.bin2hex(random_bytes(3))];
        }
        foreach (range(1, 2) as $n) {
            $jobs[] = ['task' => 'branch-create', 'org' => $world['org'], 'tag' => $round.'-'.$n.'-'.bin2hex(random_bytes(3))];
        }
        $spare = Branch::factory()->create(['organization_id' => $world['org']]);
        $jobs[] = ['task' => 'branch-deactivate', 'branch_id' => $spare->id];

        $results = runRound($root, $jobs);
        $created = (int) DB::table('purchases')->where('organization_id', $world['org'])->count() - $before;
        $report("B$round. purchases + supplier/medicine/user/branch saves", $results, array_merge(
            failedOnes($results),
            $created === 4 ? [] : ["$created purchases were created (expected 4)"],
            duplicateReferences($world['org']),
        ));
    }

    // C. Three different Drafts edited at once, while their suppliers and a medicine are being saved.
    $drafts = [];
    foreach (range(1, 3) as $n) {
        $drafts[] = makeDraft($world);
    }
    $jobs = array_map(fn (array $draft): array => draftEditJob($draft, 'Edited together'), $drafts);
    $jobs[] = ['task' => 'supplier-update', 'supplier_id' => $world['suppliers'][4]];
    $jobs[] = ['task' => 'supplier-update', 'supplier_id' => $world['suppliers'][5]];
    $jobs[] = ['task' => 'medicine-update', 'medicine_id' => $world['medicines'][4]];
    $results = runRound($root, $jobs);
    $problems = failedOnes($results);
    foreach ($drafts as $draft) {
        $row = DB::table('purchases')->find($draft['id']);
        if ($row->notes !== 'Edited together' || (int) DB::table('purchase_items')->where('purchase_id', $draft['id'])->count() !== 2) {
            $problems[] = 'draft '.$draft['id'].' was not edited as asked';
        }
    }
    $report('C. 3 different Drafts edited together', $results, $problems);

    // D. The same Draft edited and cancelled at the same moment (3 repeats): one consistent result, never a mixture.
    foreach (range(1, 3) as $round) {
        $draft = makeDraft($world);
        $results = runRound($root, [draftEditJob($draft, 'Edit against cancel'), [
            'task' => 'http', 'method' => 'PATCH', 'uri' => '/purchases/'.$draft['id'].'/cancel', 'user_id' => $world['admin1'], 'payload' => [],
        ]]);
        $row = DB::table('purchases')->find($draft['id']);
        $items = DB::table('purchase_items')->where('purchase_id', $draft['id'])->get();
        $sum = array_sum(array_map(fn ($item): int => (int) round(((float) $item->line_total) * 100), $items->all()));
        $problems = failedOnes($results, fn (array $r): bool => ($r['data']['status'] ?? 0) === 302);
        if ($row->status !== 'Cancelled') {
            $problems[] = 'the cancel did not win or lose cleanly: status is '.$row->status;
        }
        if ($sum !== (int) round(((float) $row->total_amount) * 100) || $items->count() !== 2) {
            $problems[] = 'the items and the total do not agree after the race';
        }
        $report("D$round. one Draft: edit against cancel", $results, $problems);
    }

    // E. The same form (the same save token) sent twice at the same moment: exactly one purchase.
    foreach (range(1, 3) as $round) {
        $before = (int) DB::table('purchases')->where('organization_id', $world['org'])->count();
        $job = purchaseCreateJob($world, 'admin1');
        $results = runRound($root, [$job, $job]);
        $created = (int) DB::table('purchases')->where('organization_id', $world['org'])->count() - $before;
        $report("E$round. the same token twice", $results, array_merge(
            failedOnes($results, fn (array $r): bool => ($r['data']['status'] ?? 0) === 302),
            $created === 1 ? [] : ["$created purchases were created (expected exactly 1)"],
        ));
    }

    // F. A purchase created while its Administrator is being deactivated by another Administrator (3 repeats).
    foreach (range(1, 3) as $round) {
        $target = User::factory()->admin()->create(['organization_id' => $world['org'], 'branch_id' => null]);
        $before = (int) DB::table('purchases')->where('created_by', $target->id)->count();
        $job = purchaseCreateJob($world, 'admin1');
        $job['user_id'] = $target->id;
        $results = runRound($root, [$job, ['task' => 'user-deactivate', 'actor_id' => $world['admin1'], 'target_id' => $target->id]]);
        $created = (int) DB::table('purchases')->where('created_by', $target->id)->count() - $before;
        $status = $results[0]['data']['status'] ?? 0;
        $location = (string) ($results[0]['data']['location'] ?? '');
        // Three honest outcomes: saved before the deactivation (a redirect to the purchase, one purchase), refused under the
        // lock (403), or signed out before the request began (a redirect to the sign-in page). The last two save nothing.
        $saved = $status === 302 && preg_match('#/purchases/[0-9]+$#', $location) === 1;
        $refused = $status === 403 || ($status === 302 && str_ends_with($location, '/login'));
        $problems = [];
        if (! $results[1]['ok']) {
            $problems[] = 'the deactivation failed: '.($results[1]['error'] ?? '');
        }
        if (! ($saved && $created === 1) && ! ($refused && $created === 0)) {
            $problems[] = "the purchase answered $status ($location) and $created purchase(s) exist";
        }
        $report("F$round. purchase while its administrator is deactivated", $results, $problems);
    }

    // G. The same Draft received by two different forms at the same moment (3 repeats): exactly one receive happens.
    foreach (range(1, 3) as $round) {
        $draft = makeDraftWith($world, array_slice($world['medicines'], 3, 2));
        $results = runRound($root, [
            receiveJob($draft, $world['admin1'], "G$round", now()->addYear()->toDateString()),
            receiveJob($draft, $world['pharmacist'], "G$round", now()->addYear()->toDateString()),
        ]);
        $row = DB::table('purchases')->find($draft['id']);
        $problems = failedOnes($results, fn (array $r): bool => ($r['data']['status'] ?? 0) === 302);
        if ($row->status !== 'Received' || batchCount($draft) !== 2 || movementCount($draft) !== 2) {
            $problems[] = 'expected one receive (Received, 2 batches, 2 movements); got '.$row->status.', '.batchCount($draft).' batches, '.movementCount($draft).' movements';
        }
        $report("G$round. one Draft received by two forms", $results, $problems);
    }

    // H. Receive against cancel of the same Draft (3 repeats): Received with its batches, or Cancelled with none.
    foreach (range(1, 3) as $round) {
        $draft = makeDraftWith($world, array_slice($world['medicines'], 3, 2));
        $results = runRound($root, [
            receiveJob($draft, $world['pharmacist'], "H$round", now()->addYear()->toDateString()),
            ['task' => 'http', 'method' => 'PATCH', 'uri' => '/purchases/'.$draft['id'].'/cancel', 'user_id' => $world['admin1'], 'payload' => []],
        ]);
        $row = DB::table('purchases')->find($draft['id']);
        $problems = failedOnes($results, fn (array $r): bool => ($r['data']['status'] ?? 0) === 302);
        $received = $row->status === 'Received' && batchCount($draft) === 2 && movementCount($draft) === 2;
        $cancelled = $row->status === 'Cancelled' && batchCount($draft) === 0 && movementCount($draft) === 0;
        if (! $received && ! $cancelled) {
            $problems[] = 'a mixture: status '.$row->status.' with '.batchCount($draft).' batches';
        }
        $report("H$round. one Draft: receive against cancel (".($received ? 'received' : 'cancelled').')', $results, $problems);
    }

    // I. Receive against edit of the same Draft (3 repeats): received (the edit refused) or edited (the receive stale).
    foreach (range(1, 3) as $round) {
        $draft = makeDraftWith($world, array_slice($world['medicines'], 3, 2));
        $results = runRound($root, [
            receiveJob($draft, $world['admin2'], "I$round", now()->addYear()->toDateString()),
            draftEditJob($draft, 'Edit against receive'),
        ]);
        $row = DB::table('purchases')->find($draft['id']);
        $problems = failedOnes($results, fn (array $r): bool => ($r['data']['status'] ?? 0) === 302);
        $received = $row->status === 'Received' && $row->notes !== 'Edit against receive' && batchCount($draft) === 2;
        $edited = $row->status === 'Draft' && $row->notes === 'Edit against receive' && batchCount($draft) === 0 && movementCount($draft) === 0;
        if (! $received && ! $edited) {
            $problems[] = 'a mixture: status '.$row->status.', notes "'.$row->notes.'", '.batchCount($draft).' batches';
        }
        $report("I$round. one Draft: receive against edit (".($received ? 'received' : 'edited').')', $results, $problems);
    }

    // J. Two Drafts of the same medicine received at once with the same batch number and DIFFERENT expiry dates
    //    (3 repeats): the lot rule lets exactly one through.
    foreach (range(1, 3) as $round) {
        $medicine = Medicine::factory()->create(['organization_id' => $world['org']]);
        $first = makeDraftWith($world, [$medicine->id]);
        $second = makeDraftWith($world, [$medicine->id]);
        $results = runRound($root, [
            receiveJob($first, $world['admin1'], "LOT-J$round", now()->addYear()->toDateString()),
            receiveJob($second, $world['pharmacist'], "LOT-J$round", now()->addYears(2)->toDateString()),
        ]);
        $statuses = DB::table('purchases')->whereIn('id', [$first['id'], $second['id']])->orderBy('id')->pluck('status')->all();
        $lots = DB::table('medicine_batches')->where('medicine_id', $medicine->id)->where('batch_number', "LOT-J$round")->count();
        $problems = failedOnes($results, fn (array $r): bool => ($r['data']['status'] ?? 0) === 302);
        if (count(array_keys($statuses, 'Received', true)) !== 1 || $lots !== 1) {
            $problems[] = 'expected exactly one receive; statuses '.implode(',', $statuses).", $lots batch(es) with that number";
        }
        $report("J$round. same lot, different expiry, two Drafts", $results, $problems);
    }

    // K. Three receives that share medicines and a supplier, while a purchase is created, that supplier and those medicines
    //    are saved, and a user and a branch are created (3 rounds): every one succeeds and nothing waits in a circle.
    foreach (range(1, 3) as $round) {
        $shared = array_slice($world['medicines'], 6, 3);
        $drafts = [makeDraftWith($world, $shared), makeDraftWith($world, array_slice($shared, 0, 2)), makeDraftWith($world, array_slice($shared, 1, 2))];
        $jobs = [];
        foreach ($drafts as $n => $draft) {
            $jobs[] = receiveJob($draft, $n === 1 ? $world['pharmacist'] : $world['admin1'], "K$round-$n", now()->addYear()->toDateString());
        }
        $jobs[] = purchaseCreateJob($world, 'admin2');
        $jobs[] = ['task' => 'supplier-update', 'supplier_id' => $world['suppliers'][0]];
        foreach ($shared as $medicineId) {
            $jobs[] = ['task' => 'medicine-update', 'medicine_id' => $medicineId];
        }
        $jobs[] = ['task' => 'user-create', 'actor_id' => $world['admin2'], 'branch_id' => $world['main'], 'tag' => 'K'.$round.'-'.bin2hex(random_bytes(3))];
        $jobs[] = ['task' => 'branch-create', 'org' => $world['org'], 'tag' => 'K'.$round.'-'.bin2hex(random_bytes(3))];

        $results = runRound($root, $jobs);
        $problems = array_merge(failedOnes($results), duplicateReferences($world['org']));
        foreach ($drafts as $draft) {
            $items = count($draft['items']);
            if (DB::table('purchases')->where('id', $draft['id'])->value('status') !== 'Received' || batchCount($draft) !== $items || movementCount($draft) !== $items) {
                $problems[] = 'draft '.$draft['id'].' was not received exactly once';
            }
        }
        $report("K$round. receives + purchase/supplier/medicine/user/branch saves", $results, $problems);
    }

    // L. Two Expired write-offs of the same batch at once whose total (7 + 7) exceeds what it holds (10), 3 repeats. One
    //    succeeds; the other is refused, as a stale balance or by the limit, whichever it meets. Either way the balance is
    //    never below 0 and exactly one movement exists.
    foreach (range(1, 3) as $round) {
        $batch = worldBatch($world, 10, now()->subDays(3)->toDateString());
        $results = runRound($root, [
            adjustJob($world, $batch, $world['admin1'], 'EXPIRED', 7),
            adjustJob($world, $batch, $world['admin2'], 'EXPIRED', 7),
        ]);
        $remaining = (int) DB::table('medicine_batches')->where('id', $batch->id)->value('quantity_remaining');
        $movements = adjustmentCount([$batch->id]);
        $problems = failedOnes($results, fn (array $r): bool => ($r['data']['status'] ?? 0) === 302);
        if ($remaining < 0 || $movements !== 1 || $remaining !== 3) {
            $problems[] = "expected one write-off (3 left, 1 movement); got $remaining left and $movements movement(s)";
        }
        $report("L$round. two write-offs of one batch, 7 + 7 of 10", $results, $problems);
    }

    // M. Four adjustments of four batches at once in one organization (3 repeats): four distinct, consecutive ADJ numbers.
    foreach (range(1, 3) as $round) {
        $batches = array_map(fn (): MedicineBatch => worldBatch($world, 10, now()->addYear()->toDateString(), 20), range(1, 4));
        $jobs = [];
        foreach ($batches as $n => $batch) {
            $jobs[] = adjustJob($world, $batch, $n % 2 === 0 ? $world['admin1'] : $world['admin2'], ['ADJUSTMENT_IN', 'ADJUSTMENT_OUT', 'DAMAGED', 'ADJUSTMENT_OUT'][$n], 2);
        }
        $results = runRound($root, $jobs);
        $numbers = DB::table('stock_movements')->whereIn('medicine_batch_id', array_map(fn (MedicineBatch $batch): int => $batch->id, $batches))
            ->where('reference_type', 'Adjustment')->orderBy('reference_number')->pluck('reference_number')->all();
        $sequence = array_map(fn (string $number): int => (int) substr($number, -6), $numbers);
        $problems = array_merge(failedOnes($results, fn (array $r): bool => ($r['data']['status'] ?? 0) === 302), duplicateAdjustmentReferences($world['org']));
        if (count(array_unique($numbers)) !== 4 || ($sequence !== [] && $sequence !== range($sequence[0], $sequence[0] + 3))) {
            $problems[] = 'expected 4 distinct consecutive ADJ numbers; got '.implode(',', $numbers);
        }
        $report("M$round. 4 adjustments together: ADJ numbers", $results, $problems);
    }

    // N. A write-off against a receive of the same medicine (3 repeats): both succeed and each figure is right.
    foreach (range(1, 3) as $round) {
        $medicine = Medicine::factory()->create(['organization_id' => $world['org']]);
        $batch = worldBatch($world, 10, now()->addYear()->toDateString(), null, $medicine->id);
        $draft = makeDraftWith($world, [$medicine->id]);
        $results = runRound($root, [
            adjustJob($world, $batch, $world['admin1'], 'DAMAGED', 2),
            receiveJob($draft, $world['pharmacist'], "N$round", now()->addYears(2)->toDateString()),
        ]);
        $problems = failedOnes($results, fn (array $r): bool => ($r['data']['status'] ?? 0) === 302);
        if ((int) DB::table('medicine_batches')->where('id', $batch->id)->value('quantity_remaining') !== 8 || adjustmentCount([$batch->id]) !== 1
            || DB::table('purchases')->where('id', $draft['id'])->value('status') !== 'Received' || batchCount($draft) !== 1) {
            $problems[] = 'the write-off or the receive did not happen exactly once';
        }
        $report("N$round. write-off against a receive of the same medicine", $results, $problems);
    }

    // O. Opening Stock and a receive of the same medicine and batch number with DIFFERENT expiry dates at once (3 repeats):
    //    the lot rule lets exactly one through.
    foreach (range(1, 3) as $round) {
        $medicine = Medicine::factory()->create(['organization_id' => $world['org']]);
        $draft = makeDraftWith($world, [$medicine->id]);
        $results = runRound($root, [
            openingJob($world, $medicine->id, $world['admin1'], "LOT-O$round", now()->addYear()->toDateString()),
            receiveJob($draft, $world['pharmacist'], "LOT-O$round", now()->addYears(2)->toDateString()),
        ]);
        $lots = (int) DB::table('medicine_batches')->where('medicine_id', $medicine->id)->where('batch_number', "LOT-O$round")->count();
        $problems = failedOnes($results, fn (array $r): bool => ($r['data']['status'] ?? 0) === 302);
        if ($lots !== 1) {
            $problems[] = "expected exactly one batch LOT-O$round; got $lots";
        }
        $report("O$round. Opening Stock against a receive, same lot, other expiry", $results, $problems);
    }

    // P. Adjustments and Opening Stock while a purchase is created, a medicine and a supplier are saved, a user and a branch
    //    are created, and a receive runs (3 rounds): every one succeeds and nothing waits in a circle.
    foreach (range(1, 3) as $round) {
        $shared = $world['medicines'][9];
        $batches = [worldBatch($world, 10, now()->addYear()->toDateString(), 20, $shared), worldBatch($world, 10, now()->addYear()->toDateString(), 20)];
        $draft = makeDraftWith($world, [$shared]);
        $fresh = Medicine::factory()->create(['organization_id' => $world['org']]);
        $jobs = [
            adjustJob($world, $batches[0], $world['admin1'], 'ADJUSTMENT_OUT', 3),
            adjustJob($world, $batches[1], $world['admin2'], 'ADJUSTMENT_IN', 3),
            openingJob($world, $fresh->id, $world['admin1'], "P$round", now()->addYear()->toDateString()),
            receiveJob($draft, $world['pharmacist'], "P$round-R", now()->addYear()->toDateString()),
            purchaseCreateJob($world, 'admin2'),
            ['task' => 'medicine-update', 'medicine_id' => $shared],
            ['task' => 'supplier-update', 'supplier_id' => $world['suppliers'][0]],
            ['task' => 'user-create', 'actor_id' => $world['admin2'], 'branch_id' => $world['main'], 'tag' => 'P'.$round.'-'.bin2hex(random_bytes(3))],
            ['task' => 'branch-create', 'org' => $world['org'], 'tag' => 'P'.$round.'-'.bin2hex(random_bytes(3))],
        ];
        $results = runRound($root, $jobs);
        $problems = array_merge(failedOnes($results), duplicateAdjustmentReferences($world['org']), duplicateReferences($world['org']));
        if (adjustmentCount([$batches[0]->id, $batches[1]->id]) !== 2 || (int) DB::table('medicine_batches')->where('medicine_id', $fresh->id)->count() !== 1
            || DB::table('purchases')->where('id', $draft['id'])->value('status') !== 'Received') {
            $problems[] = 'an adjustment, the Opening Stock or the receive did not happen exactly once';
        }
        $report("P$round. adjustments + receive/purchase/medicine/supplier/user/branch", $results, $problems);
    }

    // Q. An adjustment while its Administrator is being deactivated by another Administrator (3 repeats): saved before the
    //    deactivation, or refused (403 under the lock, or signed out first) with nothing saved.
    foreach (range(1, 3) as $round) {
        $target = User::factory()->admin()->create(['organization_id' => $world['org'], 'branch_id' => null]);
        $batch = worldBatch($world, 10, now()->addYear()->toDateString());
        $results = runRound($root, [
            adjustJob($world, $batch, $target->id, 'DAMAGED', 1),
            ['task' => 'user-deactivate', 'actor_id' => $world['admin1'], 'target_id' => $target->id],
        ]);
        $status = $results[0]['data']['status'] ?? 0;
        $location = (string) ($results[0]['data']['location'] ?? '');
        $movements = adjustmentCount([$batch->id]);
        $remaining = (int) DB::table('medicine_batches')->where('id', $batch->id)->value('quantity_remaining');
        $saved = $status === 302 && preg_match('#/stock/[0-9]+$#', $location) === 1 && $movements === 1 && $remaining === 9;
        $refused = ($status === 403 || ($status === 302 && str_ends_with($location, '/login'))) && $movements === 0 && $remaining === 10;
        $problems = $results[1]['ok'] ? [] : ['the deactivation failed: '.($results[1]['error'] ?? '')];
        if (! $saved && ! $refused) {
            $problems[] = "the adjustment answered $status ($location) with $movements movement(s) and $remaining left";
        }
        $report("Q$round. adjustment while its administrator is deactivated", $results, $problems);
    }

    // ---- L12: checkouts (SaleCheckoutService) -------------------------------------------------------------------------
    $checkoutTimes = [];
    $timed = function (array $results) use (&$checkoutTimes): void {
        foreach ($results as $result) {
            if (soldOne($result) && isset($result['tx_ms'])) {
                $checkoutTimes[] = $result['tx_ms'];
            }
        }
    };

    // R. Two checkouts of the last units of one batch (5 left, 4 + 4), 3 repeats: exactly one sells, the other is refused
    //    with the units available, the balance is 1 and never below 0.
    foreach (range(1, 3) as $round) {
        $medicine = Medicine::factory()->create(['organization_id' => $world['org']]);
        $batch = saleBatch($world, $medicine->id, $world['main'], 5);
        $results = runRound($root, [
            checkoutJob($world['cashier'], $world['main'], [[$medicine->id, 4]]),
            checkoutJob($world['admin1'], $world['main'], [[$medicine->id, 4]]),
        ]);
        $timed($results);
        $remaining = (int) DB::table('medicine_batches')->where('id', $batch->id)->value('quantity_remaining');
        $problems = failedOnes($results, fn (array $r): bool => soldOne($r) || refusedOne($r));
        if (count(array_filter($results, 'soldOne')) !== 1 || $remaining !== 1 || saleCountFor($medicine->id) !== 1) {
            $problems[] = "expected exactly one sale and 1 left; got $remaining left and ".saleCountFor($medicine->id).' sale(s)';
        }
        $report("R$round. two checkouts of the last units, 4 + 4 of 5", $results, $problems);
    }

    // S. Four checkouts at once in two branches of one organization (3 repeats): all sell, and the SAL and RCP numbers are
    //    distinct and consecutive (one sequence per organization, whatever the branch).
    foreach (range(1, 3) as $round) {
        $medicine = Medicine::factory()->create(['organization_id' => $world['org']]);
        saleBatch($world, $medicine->id, $world['main'], 20);
        saleBatch($world, $medicine->id, $world['second'], 20);
        $before = (int) DB::table('sales')->where('organization_id', $world['org'])->max('id');
        $results = runRound($root, [
            checkoutJob($world['cashier'], $world['main'], [[$medicine->id, 1]]),
            checkoutJob($world['admin2'], $world['main'], [[$medicine->id, 2]]),
            checkoutJob($world['cashier2'], $world['second'], [[$medicine->id, 1]]),
            checkoutJob($world['pharmacist2'], $world['second'], [[$medicine->id, 2]]),
        ]);
        $timed($results);
        $new = DB::table('sales')->where('organization_id', $world['org'])->where('id', '>', (int) $before)->pluck('id');
        $problems = array_merge(failedOnes($results, fn (array $r): bool => soldOne($r)), saleIntegrityProblems($world['org']));
        $numberSets = [
            'sale_reference' => DB::table('sales')->whereIn('id', $new)->orderBy('sale_reference')->pluck('sale_reference')->all(),
            'receipt_number' => DB::table('receipts')->whereIn('sale_id', $new)->orderBy('receipt_number')->pluck('receipt_number')->all(),
        ];
        foreach ($numberSets as $column => $numbers) {
            $sequence = array_map(fn (string $number): int => (int) substr($number, -6), $numbers);
            if (count(array_unique($numbers)) !== 4 || ($sequence !== [] && $sequence !== range($sequence[0], $sequence[0] + 3))) {
                $problems[] = "expected 4 distinct consecutive $column values; got ".implode(',', $numbers);
            }
        }
        $report("S$round. 4 checkouts in two branches: SAL and RCP numbers", $results, $problems);
    }

    // T. A checkout against a Damaged write-off of the same batch, 4 + 4 of 5 (3 repeats): exactly one of them happens.
    foreach (range(1, 3) as $round) {
        $medicine = Medicine::factory()->create(['organization_id' => $world['org']]);
        $batch = saleBatch($world, $medicine->id, $world['main'], 5);
        $results = runRound($root, [
            checkoutJob($world['cashier'], $world['main'], [[$medicine->id, 4]]),
            adjustJob($world, $batch, $world['admin1'], 'DAMAGED', 4),
        ]);
        $timed($results);
        $remaining = (int) DB::table('medicine_batches')->where('id', $batch->id)->value('quantity_remaining');
        $done = saleCountFor($medicine->id) + adjustmentCount([$batch->id]);
        $problems = failedOnes($results, fn (array $r): bool => ($r['data']['status'] ?? 0) === 302);
        if ($remaining !== 1 || $done !== 1) {
            $problems[] = "expected exactly one of the sale and the write-off (1 left); got $remaining left, $done done";
        }
        $report("T$round. checkout against a write-off, 4 + 4 of 5", $results, $problems);
    }

    // U. A checkout against a receive of the same medicine (3 repeats): both happen.
    foreach (range(1, 3) as $round) {
        $medicine = Medicine::factory()->create(['organization_id' => $world['org']]);
        $batch = saleBatch($world, $medicine->id, $world['main'], 10);
        $draft = makeDraftWith($world, [$medicine->id]);
        $results = runRound($root, [
            checkoutJob($world['cashier'], $world['main'], [[$medicine->id, 3]]),
            receiveJob($draft, $world['pharmacist'], "U$round", now()->addYears(2)->toDateString()),
        ]);
        $timed($results);
        $problems = array_merge(failedOnes($results, fn (array $r): bool => ($r['data']['status'] ?? 0) === 302), saleIntegrityProblems($world['org']));
        if (! soldOne($results[0]) || (int) DB::table('medicine_batches')->where('id', $batch->id)->value('quantity_remaining') !== 7
            || DB::table('purchases')->where('id', $draft['id'])->value('status') !== 'Received') {
            $problems[] = 'the checkout or the receive did not happen exactly once';
        }
        $report("U$round. checkout against a receive of the same medicine", $results, $problems);
    }

    // V. A checkout against an Opening Stock of the same medicine (3 repeats): both happen.
    foreach (range(1, 3) as $round) {
        $medicine = Medicine::factory()->create(['organization_id' => $world['org']]);
        $batch = saleBatch($world, $medicine->id, $world['main'], 10);
        $results = runRound($root, [
            checkoutJob($world['cashier'], $world['main'], [[$medicine->id, 3]]),
            openingJob($world, $medicine->id, $world['admin1'], "V$round", now()->addYears(2)->toDateString()),
        ]);
        $timed($results);
        $problems = failedOnes($results, fn (array $r): bool => ($r['data']['status'] ?? 0) === 302);
        if (! soldOne($results[0]) || (int) DB::table('medicine_batches')->where('id', $batch->id)->value('quantity_remaining') !== 7
            || (int) DB::table('medicine_batches')->where('medicine_id', $medicine->id)->count() !== 2) {
            $problems[] = 'the checkout or the Opening Stock did not happen exactly once';
        }
        $report("V$round. checkout against an Opening Stock of the same medicine", $results, $problems);
    }

    // W. A checkout against a save that changes the medicine's price (3 repeats): sold at the price the page showed, or
    //    refused because the price changed; never sold at a price the cashier did not see.
    foreach (range(1, 3) as $round) {
        $medicine = Medicine::factory()->create(['organization_id' => $world['org'], 'selling_price' => '1000.00']);
        $batch = saleBatch($world, $medicine->id, $world['main'], 10);
        $results = runRound($root, [
            checkoutJob($world['cashier'], $world['main'], [[$medicine->id, 2]]),
            ['task' => 'medicine-price', 'medicine_id' => $medicine->id, 'price' => '1500.00'],
        ]);
        $timed($results);
        $prices = DB::table('sale_items')->where('medicine_id', $medicine->id)->pluck('unit_price')->all();
        $remaining = (int) DB::table('medicine_batches')->where('id', $batch->id)->value('quantity_remaining');
        $problems = failedOnes($results, fn (array $r): bool => $r['data'] === 'saved' || soldOne($r) || refusedOne($r));
        $sold = soldOne($results[0]) && $prices === ['1000.00'] && $remaining === 8;
        $refused = refusedOne($results[0]) && $prices === [] && $remaining === 10;
        if (! $sold && ! $refused) {
            $problems[] = 'a mixture: prices '.implode(',', $prices).", $remaining left";
        }
        $report("W$round. checkout against a price change (".($sold ? 'sold first' : 'refused').')', $results, $problems);
    }

    // X. A checkout for a customer against that customer's deactivation (3 repeats): sold to the customer first, or refused.
    foreach (range(1, 3) as $round) {
        $medicine = Medicine::factory()->create(['organization_id' => $world['org']]);
        saleBatch($world, $medicine->id, $world['main'], 10);
        $customer = Customer::factory()->create(['organization_id' => $world['org']]);
        $results = runRound($root, [
            checkoutJob($world['cashier'], $world['main'], [[$medicine->id, 1]], $customer->id),
            ['task' => 'http', 'method' => 'PATCH', 'uri' => '/customers/'.$customer->id.'/deactivate', 'user_id' => $world['admin1'], 'payload' => []],
        ]);
        $timed($results);
        $sales = (int) DB::table('sales')->where('customer_id', $customer->id)->count();
        $problems = failedOnes($results, fn (array $r): bool => ($r['data']['status'] ?? 0) === 302);
        if (DB::table('customers')->where('id', $customer->id)->value('status') !== 'Inactive'
            || ! ((soldOne($results[0]) && $sales === 1) || (refusedOne($results[0]) && $sales === 0))) {
            $problems[] = 'the checkout answered '.($results[0]['data']['location'] ?? '?')." with $sales sale(s)";
        }
        $report("X$round. checkout against the customer's deactivation (".($sales ? 'sold first' : 'refused').')', $results, $problems);
    }

    // Y. Checkouts while a purchase is created, a supplier and the sold medicines are saved (same price), and a user and a
    //    branch are created (3 rounds): every one succeeds and nothing waits in a circle.
    foreach (range(1, 3) as $round) {
        $first = Medicine::factory()->create(['organization_id' => $world['org']]);
        $second = Medicine::factory()->create(['organization_id' => $world['org']]);
        saleBatch($world, $first->id, $world['main'], 10);
        saleBatch($world, $second->id, $world['main'], 10);
        saleBatch($world, $first->id, $world['second'], 10);
        $results = runRound($root, [
            checkoutJob($world['cashier'], $world['main'], [[$second->id, 1], [$first->id, 1]]),
            checkoutJob($world['admin2'], $world['main'], [[$first->id, 2]]),
            checkoutJob($world['cashier2'], $world['second'], [[$first->id, 1]]),
            purchaseCreateJob($world, 'admin1'),
            ['task' => 'supplier-update', 'supplier_id' => $world['suppliers'][1]],
            ['task' => 'medicine-update', 'medicine_id' => $first->id],
            ['task' => 'medicine-update', 'medicine_id' => $second->id],
            ['task' => 'user-create', 'actor_id' => $world['admin1'], 'branch_id' => $world['main'], 'tag' => 'Y'.$round.'-'.bin2hex(random_bytes(3))],
            ['task' => 'branch-create', 'org' => $world['org'], 'tag' => 'Y'.$round.'-'.bin2hex(random_bytes(3))],
        ]);
        $timed($results);
        $problems = array_merge(failedOnes($results), duplicateReferences($world['org']), saleIntegrityProblems($world['org']));
        if (count(array_filter(array_slice($results, 0, 3), 'soldOne')) !== 3) {
            $problems[] = 'not every checkout sold';
        }
        $report("Y$round. checkouts + purchase/supplier/medicine/user/branch saves", $results, $problems);
    }

    // Z. The same Point of Sale form (the same token) sent twice at the same instant (3 repeats): exactly one sale.
    foreach (range(1, 3) as $round) {
        $medicine = Medicine::factory()->create(['organization_id' => $world['org']]);
        $batch = saleBatch($world, $medicine->id, $world['main'], 10);
        $job = checkoutJob($world['cashier'], $world['main'], [[$medicine->id, 2]]);
        $results = runRound($root, [$job, $job]);
        $timed($results);
        $problems = failedOnes($results, fn (array $r): bool => ($r['data']['status'] ?? 0) === 302);
        if (saleCountFor($medicine->id) !== 1 || (int) DB::table('medicine_batches')->where('id', $batch->id)->value('quantity_remaining') !== 8) {
            $problems[] = 'expected exactly one sale; got '.saleCountFor($medicine->id);
        }
        $report("Z$round. the same checkout token twice", $results, $problems);
    }

    // ---- L12B: sale cancellations (SaleCancellationService) -----------------------------------------------------------
    // Every sale is made by the parent through the real checkout; every round then checks each sale against its
    // allocations and every batch of the organization against its ledger (saleIntegrityProblems, batchLedgerProblems).
    $cancelTimes = [];
    $cancelTimed = function (array $results, array $positions) use (&$cancelTimes): void {
        foreach ($positions as $position) {
            // tx_ms exists only for a COMMITTED transaction: a refused cancellation rolls back and is not measured.
            if (isset($results[$position]['tx_ms'])) {
                $cancelTimes[] = $results[$position]['tx_ms'];
            }
        }
    };
    $answered = fn (array $r): bool => ($r['data']['status'] ?? 0) === 302;
    $books = fn (): array => array_merge(saleIntegrityProblems($world['org']), batchLedgerProblems($world['org']));

    // AA. Two cancellations of the same sale at the same instant (3 repeats): exactly one cancels; the batch gets its 4
    //     units back once and exactly one SALE_CANCELLED movement exists.
    foreach (range(1, 3) as $round) {
        $medicine = Medicine::factory()->create(['organization_id' => $world['org']]);
        $batch = saleBatch($world, $medicine->id, $world['main'], 10, 10);
        $saleId = parentSale($world, [[$medicine->id, 4]]);
        $results = runRound($root, [cancelJob($saleId, $world['admin1']), cancelJob($saleId, $world['admin2'])]);
        $cancelTimed($results, [0, 1]);
        $problems = array_merge(failedOnes($results, $answered), $books());
        if (saleStatus($saleId) !== 'Cancelled' || cancelledCount($saleId) !== 1 || remainingOf($batch) !== 10) {
            $problems[] = 'expected one cancellation; got '.saleStatus($saleId).', '.cancelledCount($saleId).' SALE_CANCELLED, '.remainingOf($batch).' left';
        }
        $report("AA$round. two cancellations of the same sale", $results, $problems);
    }

    // AB. A cancellation against a checkout of the same batch (received 10, the sale took 4, the checkout wants 5; 3
    //     repeats): both happen in either order and the batch ends at 5, never below 0 or above 10.
    foreach (range(1, 3) as $round) {
        $medicine = Medicine::factory()->create(['organization_id' => $world['org']]);
        $batch = saleBatch($world, $medicine->id, $world['main'], 10, 10);
        $saleId = parentSale($world, [[$medicine->id, 4]]);
        $results = runRound($root, [cancelJob($saleId, $world['admin1']), checkoutJob($world['cashier'], $world['main'], [[$medicine->id, 5]])]);
        $cancelTimed($results, [0]);
        $timed([$results[1]]);
        $problems = array_merge(failedOnes($results, $answered), $books());
        if (saleStatus($saleId) !== 'Cancelled' || ! soldOne($results[1]) || remainingOf($batch) !== 5) {
            $problems[] = 'expected the cancellation and the sale; got '.saleStatus($saleId).', '.remainingOf($batch).' left';
        }
        $report("AB$round. cancellation against a checkout of the same batch", $results, $problems);
    }

    // AC. A cancellation against an Adjustment Out of 3 on the same batch (6 left after the sale; 3 repeats). Cancellation
    //     first: 10, and the Adjustment Out is refused (the page showed 6). Adjustment first: 3, then 7.
    foreach (range(1, 3) as $round) {
        $medicine = Medicine::factory()->create(['organization_id' => $world['org']]);
        $batch = saleBatch($world, $medicine->id, $world['main'], 10, 10);
        $saleId = parentSale($world, [[$medicine->id, 4]]);
        $results = runRound($root, [cancelJob($saleId, $world['admin1']), adjustJob($world, $batch->fresh(), $world['admin2'], 'ADJUSTMENT_OUT', 3)]);
        $cancelTimed($results, [0]);
        $remaining = remainingOf($batch);
        $adjusted = adjustmentCount([$batch->id]);
        $problems = array_merge(failedOnes($results, $answered), $books(), duplicateAdjustmentReferences($world['org']));
        if (saleStatus($saleId) !== 'Cancelled' || ! (($adjusted === 0 && $remaining === 10) || ($adjusted === 1 && $remaining === 7))) {
            $problems[] = 'a mixture: '.saleStatus($saleId).", $adjusted adjustment(s), $remaining left";
        }
        $report("AC$round. cancellation against an Adjustment Out (".($adjusted ? 'adjusted first' : 'cancelled first').')', $results, $problems);
    }

    // AD. A cancellation against an Adjustment In of 4 that fills the batch again (6 left, received 10; 3 repeats): exactly
    //     ONE of them happens and the batch ends at 10, never above. Adjustment first: the batch limit refuses the whole
    //     cancellation (the sale stays Completed). Cancellation first: the Adjustment In is refused (the page showed 6).
    foreach (range(1, 3) as $round) {
        $medicine = Medicine::factory()->create(['organization_id' => $world['org']]);
        $batch = saleBatch($world, $medicine->id, $world['main'], 10, 10);
        $saleId = parentSale($world, [[$medicine->id, 4]]);
        $results = runRound($root, [cancelJob($saleId, $world['admin1']), adjustJob($world, $batch->fresh(), $world['admin2'], 'ADJUSTMENT_IN', 4)]);
        $cancelTimed($results, [0]);
        $adjusted = adjustmentCount([$batch->id]);
        $status = saleStatus($saleId);
        $problems = array_merge(failedOnes($results, $answered), $books(), duplicateAdjustmentReferences($world['org']));
        $adjustedFirst = $adjusted === 1 && $status === 'Completed' && cancelledCount($saleId) === 0;
        $cancelledFirst = $adjusted === 0 && $status === 'Cancelled';
        if (remainingOf($batch) !== 10 || ! ($adjustedFirst xor $cancelledFirst)) {
            $problems[] = "expected exactly one of them; got $status, $adjusted adjustment(s), ".remainingOf($batch).' left';
        }
        $report("AD$round. cancellation against an Adjustment In (".($adjustedFirst ? 'adjusted first' : 'cancelled first').')', $results, $problems);
    }

    // AE. A cancellation against a receive of the same medicine (3 repeats): both happen.
    foreach (range(1, 3) as $round) {
        $medicine = Medicine::factory()->create(['organization_id' => $world['org']]);
        $batch = saleBatch($world, $medicine->id, $world['main'], 10, 10);
        $saleId = parentSale($world, [[$medicine->id, 3]]);
        $draft = makeDraftWith($world, [$medicine->id]);
        $results = runRound($root, [cancelJob($saleId, $world['admin1']), receiveJob($draft, $world['pharmacist'], "AE$round", now()->addYears(2)->toDateString())]);
        $cancelTimed($results, [0]);
        $problems = array_merge(failedOnes($results, $answered), $books());
        if (saleStatus($saleId) !== 'Cancelled' || remainingOf($batch) !== 10 || DB::table('purchases')->where('id', $draft['id'])->value('status') !== 'Received') {
            $problems[] = 'the cancellation or the receive did not happen exactly once';
        }
        $report("AE$round. cancellation against a receive of the same medicine", $results, $problems);
    }

    // AF. A cancellation against a save that changes the medicine's price (3 repeats): both happen, and the sale's price
    //     snapshot never changes.
    foreach (range(1, 3) as $round) {
        $medicine = Medicine::factory()->create(['organization_id' => $world['org'], 'selling_price' => '1000.00']);
        $batch = saleBatch($world, $medicine->id, $world['main'], 10, 10);
        $saleId = parentSale($world, [[$medicine->id, 2]]);
        $results = runRound($root, [cancelJob($saleId, $world['admin1']), ['task' => 'medicine-price', 'medicine_id' => $medicine->id, 'price' => '1500.00']]);
        $cancelTimed($results, [0]);
        $problems = array_merge(failedOnes($results, fn (array $r): bool => $r['data'] === 'saved' || $answered($r)), $books());
        if (saleStatus($saleId) !== 'Cancelled' || remainingOf($batch) !== 10
            || DB::table('sale_items')->where('sale_id', $saleId)->pluck('unit_price')->all() !== ['1000.00']
            || DB::table('medicines')->where('id', $medicine->id)->value('selling_price') !== '1500.00') {
            $problems[] = 'the cancellation, the price save or the snapshot is wrong';
        }
        $report("AF$round. cancellation against a price change", $results, $problems);
    }

    // AG. Two cancellations among a checkout, a write-off, a purchase, supplier, medicine, user and branch save (3 rounds):
    //     every one succeeds and nothing waits in a circle.
    foreach (range(1, 3) as $round) {
        $first = Medicine::factory()->create(['organization_id' => $world['org']]);
        $second = Medicine::factory()->create(['organization_id' => $world['org']]);
        saleBatch($world, $first->id, $world['main'], 10, 10);
        saleBatch($world, $second->id, $world['main'], 10, 10);
        $damaged = worldBatch($world, 5, now()->addYear()->toDateString());
        $saleA = parentSale($world, [[$first->id, 2], [$second->id, 1]]);
        $saleB = parentSale($world, [[$second->id, 3]]);
        $results = runRound($root, [
            cancelJob($saleA, $world['admin1']),
            cancelJob($saleB, $world['admin2']),
            checkoutJob($world['cashier'], $world['main'], [[$first->id, 1]]),
            adjustJob($world, $damaged, $world['admin1'], 'DAMAGED', 1),
            purchaseCreateJob($world, 'admin2'),
            ['task' => 'supplier-update', 'supplier_id' => $world['suppliers'][2]],
            ['task' => 'medicine-update', 'medicine_id' => $first->id],
            ['task' => 'user-create', 'actor_id' => $world['admin1'], 'branch_id' => $world['main'], 'tag' => 'AG'.$round.'-'.bin2hex(random_bytes(3))],
            ['task' => 'branch-create', 'org' => $world['org'], 'tag' => 'AG'.$round.'-'.bin2hex(random_bytes(3))],
        ]);
        $cancelTimed($results, [0, 1]);
        $timed([$results[2]]);
        $problems = array_merge(failedOnes($results), $books(), duplicateReferences($world['org']), duplicateAdjustmentReferences($world['org']));
        if (saleStatus($saleA) !== 'Cancelled' || saleStatus($saleB) !== 'Cancelled' || ! soldOne($results[2]) || adjustmentCount([$damaged->id]) !== 1) {
            $problems[] = 'not every cancellation, sale and write-off happened';
        }
        $report("AG$round. cancellations + checkout/write-off/purchase/supplier/medicine/user/branch", $results, $problems);
    }

    sort($checkoutTimes);
    if ($checkoutTimes !== []) {
        printf("\nCheckout transactions (the time the organization row is held): %d measured, median %.1f ms, longest %.1f ms.\n",
            count($checkoutTimes), $checkoutTimes[intdiv(count($checkoutTimes), 2)], end($checkoutTimes));
    }

    sort($cancelTimes);
    if ($cancelTimes !== []) {
        printf("Cancellation transactions (the time the organization row is held): %d measured, median %.1f ms, longest %.1f ms.\n",
            count($cancelTimes), $cancelTimes[intdiv(count($cancelTimes), 2)], end($cancelTimes));
    }

    echo "\n";

    if ($failures !== []) {
        echo count($failures)." CHECK(S) FAILED.\n";

        return 1;
    }

    if ($retries > 0) {
        echo "ALL CHECKS PASSED, BUT $retries RETRIES HAPPENED: a transaction was started again, which means a deadlock. Explain each one before accepting this phase.\n";

        return 3;
    }

    echo "ALL CHECKS PASSED, 0 retries (no deadlock). Remember: pharmacare_test now holds this script's data; the next test run wipes it.\n";

    return 0;
}

/**
 * @return array{org: int, main: int, second: int, admin1: int, admin2: int, pharmacist: int, cashier: int, cashier2: int, pharmacist2: int, suppliers: array<int, int>, medicines: array<int, int>}
 */
function buildWorld(): array
{
    $org = Organization::factory()->create();
    $main = Branch::factory()->main()->create(['organization_id' => $org->id, 'name' => 'Main Branch']);
    $second = Branch::factory()->create(['organization_id' => $org->id, 'name' => 'Second Branch']);
    $admin1 = User::factory()->admin()->create(['organization_id' => $org->id, 'branch_id' => null]);
    $admin2 = User::factory()->admin()->create(['organization_id' => $org->id, 'branch_id' => null]);
    $pharmacist = User::factory()->pharmacist()->create(['organization_id' => $org->id, 'branch_id' => $main->id]);

    return [
        'org' => $org->id,
        'main' => $main->id,
        'second' => $second->id,
        'admin1' => $admin1->id,
        'admin2' => $admin2->id,
        'pharmacist' => $pharmacist->id,
        // L12: the tills. A Cashier in each branch and a Pharmacist in the second one.
        'cashier' => User::factory()->cashier()->create(['organization_id' => $org->id, 'branch_id' => $main->id])->id,
        'cashier2' => User::factory()->cashier()->create(['organization_id' => $org->id, 'branch_id' => $second->id])->id,
        'pharmacist2' => User::factory()->pharmacist()->create(['organization_id' => $org->id, 'branch_id' => $second->id])->id,
        'suppliers' => Supplier::factory()->count(6)->create(['organization_id' => $org->id])->pluck('id')->values()->all(),
        'medicines' => Medicine::factory()->count(12)->create(['organization_id' => $org->id])->pluck('id')->values()->all(),
    ];
}

/** A New Purchase request as a browser would send it, with its own one-time token. */
function purchaseCreateJob(array $world, string $admin): array
{
    $medicines = array_slice($world['medicines'], 0, 3);

    return [
        'task' => 'http', 'method' => 'POST', 'uri' => '/purchases', 'user_id' => $world[$admin],
        'payload' => [
            '_page_form' => 'purchase', 'form_token' => bin2hex(random_bytes(20)), 'form_branch_id' => (string) $world['main'],
            'supplier_id' => (string) $world['suppliers'][0], 'purchase_date' => now()->toDateString(), 'supplier_invoice_number' => 'CC', 'notes' => '',
            'items' => array_map(fn (int $id): array => ['medicine_id' => (string) $id, 'quantity' => '2', 'unit_cost' => '10.50'], $medicines),
            'form_complete' => '1',
        ],
    ];
}

/** A Draft with two lines, made directly in the database, in the main branch. */
function makeDraft(array $world): array
{
    $purchase = Purchase::factory()->withItems([[1, '10'], [2, '20']])->create([
        'organization_id' => $world['org'], 'branch_id' => $world['main'], 'supplier_id' => $world['suppliers'][0], 'created_by' => $world['admin1'],
    ]);

    return ['id' => $purchase->id, 'version' => $purchase->fresh()->updated_at->getTimestamp(), 'branch' => $world['main'], 'supplier' => $world['suppliers'][0], 'admin' => $world['admin1'], 'medicines' => $purchase->items->pluck('medicine_id')->all()];
}

/** A Draft in the main branch with one line (5 at 10.00) per given medicine, made directly in the database. */
function makeDraftWith(array $world, array $medicineIds): array
{
    $purchase = Purchase::factory()->create([
        'organization_id' => $world['org'], 'branch_id' => $world['main'], 'supplier_id' => $world['suppliers'][0], 'created_by' => $world['admin1'],
    ]);
    $items = [];

    foreach ($medicineIds as $medicineId) {
        $item = PurchaseItem::line($medicineId, 5, '10.00', '50.00');
        $item->purchase_id = $purchase->id;
        $item->save();
        $items[] = $item->id;
    }

    $total = number_format(50 * count($items), 2, '.', '');
    $purchase->forceFill(['subtotal' => $total, 'total_amount' => $total])->save();

    return [
        'id' => $purchase->id, 'version' => $purchase->fresh()->updated_at->getTimestamp(), 'branch' => $world['main'], 'supplier' => $world['suppliers'][0],
        'admin' => $world['admin1'], 'medicines' => $medicineIds, 'items' => $items,
    ];
}

/** A Receive Stock request as a browser would send it: one batch of 5 per item, with its own one-time token. */
function receiveJob(array $draft, int $userId, string $lot, string $expiry): array
{
    $items = [];
    foreach ($draft['items'] as $itemId) {
        $items[$itemId] = ['batches' => [['batch_number' => $lot, 'quantity_received' => '5', 'manufacture_date' => '', 'expiry_date' => $expiry]]];
    }

    return [
        'task' => 'http', 'method' => 'POST', 'uri' => '/purchases/'.$draft['id'].'/receive', 'user_id' => $userId,
        'payload' => ['_page_form' => 'receive', 'form_token' => bin2hex(random_bytes(20)), 'items' => $items, 'form_complete' => '1'],
    ];
}

function batchCount(array $draft): int
{
    return (int) DB::table('medicine_batches')->whereIn('purchase_item_id', $draft['items'])->count();
}

function movementCount(array $draft): int
{
    return (int) DB::table('stock_movements')->where('reference_type', 'Purchase')->where('reference_id', $draft['id'])->count();
}

function draftEditJob(array $draft, string $notes): array
{
    return [
        'task' => 'http', 'method' => 'PUT', 'uri' => '/purchases/'.$draft['id'], 'user_id' => $draft['admin'],
        'payload' => [
            '_page_form' => 'purchase', 'form_version' => (string) $draft['version'], 'supplier_id' => (string) $draft['supplier'],
            'purchase_date' => now()->toDateString(), 'supplier_invoice_number' => '', 'notes' => $notes,
            'items' => array_map(fn (int $id): array => ['medicine_id' => (string) $id, 'quantity' => '3', 'unit_cost' => '7.25'], $draft['medicines']),
            'form_complete' => '1',
        ],
    ];
}

/** @return list<string> */
function failedOnes(array $results, ?Closure $accept = null): array
{
    $problems = [];

    foreach ($results as $index => $result) {
        if (! $result['ok']) {
            $problems[] = 'process '.($index + 1).' failed: '.($result['error'] ?? 'unknown');
        } elseif ($accept !== null && ! $accept($result)) {
            $problems[] = 'process '.($index + 1).' got an unexpected answer: '.json_encode($result['data']);
        }
    }

    return $problems;
}

/**
 * A batch in the main branch (received 20 unless given), of a new medicine unless one is given, made in the database.
 */
function worldBatch(array $world, int $remaining, string $expiry, ?int $received = null, ?int $medicineId = null): MedicineBatch
{
    $batch = MedicineBatch::factory()->create([
        'organization_id' => $world['org'], 'branch_id' => $world['main'],
        'medicine_id' => $medicineId ?? Medicine::factory()->create(['organization_id' => $world['org']])->id,
        'quantity_received' => $received ?? max($remaining, 20), 'quantity_remaining' => $remaining, 'expiry_date' => $expiry,
    ]);
    ScriptBatches::$start[$batch->id] = $remaining;

    return $batch;
}

/** An Adjust / Write Off request as the modal sends it, with its own one-time token; the page showed the batch as it is now. */
function adjustJob(array $world, MedicineBatch $batch, int $userId, string $type, int $quantity): array
{
    return [
        'task' => 'http', 'method' => 'POST', 'uri' => '/stock/'.$batch->medicine_id.'/adjustments', 'user_id' => $userId,
        'payload' => [
            '_modal' => 'stock-adjust', 'form_token' => bin2hex(random_bytes(20)), 'form_branch_id' => (string) $world['main'], 'page' => '1',
            'type' => $type, 'batch_id' => (string) $batch->id, 'quantity' => (string) $quantity, 'reason' => 'Count Correction',
            'notes' => 'Concurrency check', 'shown_remaining' => (string) $batch->quantity_remaining,
        ],
    ];
}

/** A Record Opening Stock request as the modal sends it. */
function openingJob(array $world, int $medicineId, int $userId, string $lot, string $expiry): array
{
    return [
        'task' => 'http', 'method' => 'POST', 'uri' => '/stock/'.$medicineId.'/opening-stock', 'user_id' => $userId,
        'payload' => [
            '_modal' => 'stock-opening', 'form_token' => bin2hex(random_bytes(20)), 'form_branch_id' => (string) $world['main'], 'page' => '1',
            'batch_number' => $lot, 'quantity' => '5', 'manufacture_date' => '', 'expiry_date' => $expiry, 'unit_cost' => '10.00', 'notes' => '',
        ],
    ];
}

/**
 * A Complete Sale request as the Point of Sale sends it (L12), with its own one-time token unless one is given: Cash,
 * paying exactly the total the page showed (worked out from the medicines' prices NOW, as the page would have).
 *
 * @param  list<array{0: int, 1: int}>  $lines  [medicine id, quantity]
 */
function checkoutJob(int $userId, int $branchId, array $lines, ?int $customerId = null, ?string $token = null): array
{
    $total = 0;
    $items = [];
    foreach ($lines as [$medicineId, $quantity]) {
        $total += (int) str_replace('.', '', (string) DB::table('medicines')->where('id', $medicineId)->value('selling_price')) * $quantity;
        $items[] = ['medicine_id' => (string) $medicineId, 'quantity' => (string) $quantity];
    }

    return [
        'task' => 'http', 'method' => 'POST', 'uri' => '/pos', 'user_id' => $userId,
        'payload' => [
            'form_token' => $token ?? bin2hex(random_bytes(20)), 'form_branch_id' => (string) $branchId,
            'customer_id' => $customerId === null ? '' : (string) $customerId, 'payment_method' => 'Cash',
            'amount_paid' => intdiv($total, 100).'.'.str_pad((string) ($total % 100), 2, '0', STR_PAD_LEFT),
            'items' => $items, 'shown_total_cents' => (string) $total, 'form_complete' => '1',
        ],
    ];
}

/**
 * A completed checkout redirects to its receipt page (L13, plan D22); a refused one back to the Point of Sale. Only the
 * receipt page counts: the Sale Details fall back is for a sale without a receipt row, which a checkout never leaves.
 */
function soldOne(array $result): bool
{
    return ($result['data']['status'] ?? 0) === 302 && preg_match('#/receipts/[0-9]+$#', (string) ($result['data']['location'] ?? '')) === 1;
}

function refusedOne(array $result): bool
{
    return ($result['data']['status'] ?? 0) === 302 && str_ends_with((string) ($result['data']['location'] ?? ''), '/pos');
}

/** A batch of $medicineId in $branchId with $remaining units, expiring in a year, made in the database. */
function saleBatch(array $world, int $medicineId, int $branchId, int $remaining, ?int $received = null): MedicineBatch
{
    $batch = MedicineBatch::factory()->create([
        'organization_id' => $world['org'], 'branch_id' => $branchId, 'medicine_id' => $medicineId,
        'quantity_received' => $received ?? max($remaining, 1), 'quantity_remaining' => $remaining, 'expiry_date' => now()->addYear()->toDateString(),
    ]);
    ScriptBatches::$start[$batch->id] = $remaining;

    return $batch;
}

function saleCountFor(int $medicineId): int
{
    return (int) DB::table('sale_items')->where('medicine_id', $medicineId)->count();
}

/**
 * Every sale must agree with itself (the L20 rule, plan D21): allocations add up to each item; one SALE movement per
 * allocation, with the same quantity per batch; one receipt; every batch in the sale's branch; a Completed sale has no
 * SALE_CANCELLED movement and a receipt that is not void; a Cancelled sale has exactly one SALE_CANCELLED movement per
 * allocation, with the same quantities, and a voided receipt.
 *
 * @return list<string>
 */
function saleIntegrityProblems(int $org): array
{
    $problems = [];
    $items = DB::table('sale_items')->join('sales', 'sales.id', '=', 'sale_items.sale_id')->where('sales.organization_id', $org)
        ->select('sale_items.id', 'sale_items.quantity')->get();
    foreach ($items as $item) {
        if ((int) DB::table('sale_item_batches')->where('sale_item_id', $item->id)->sum('quantity') !== (int) $item->quantity) {
            $problems[] = 'sale item '.$item->id.': the allocations do not add up to its quantity';
        }
    }
    foreach (DB::table('sales')->where('organization_id', $org)->get(['id', 'branch_id', 'status']) as $sale) {
        $allocations = DB::table('sale_item_batches')->join('sale_items', 'sale_items.id', '=', 'sale_item_batches.sale_item_id')->where('sale_items.sale_id', $sale->id);
        $rows = (clone $allocations)->count();
        // Per batch: the units the sale took, and the units each movement type moved (a batch appears once per sale).
        $allocated = (clone $allocations)->pluck('sale_item_batches.quantity', 'sale_item_batches.medicine_batch_id')->map(fn ($quantity): int => (int) $quantity)->sortKeys()->all();
        $movements = fn (string $type) => DB::table('stock_movements')->where('reference_type', 'Sale')->where('reference_id', $sale->id)->where('movement_type', $type);
        $moved = fn (string $type): array => $movements($type)->pluck('quantity', 'medicine_batch_id')->map(fn ($quantity): int => (int) $quantity)->sortKeys()->all();
        $receipts = DB::table('receipts')->where('sale_id', $sale->id)->get(['voided_at']);
        $voided = $receipts->first()?->voided_at !== null;

        if ($movements('SALE')->count() !== $rows || $moved('SALE') !== $allocated || $receipts->count() !== 1) {
            $problems[] = 'sale '.$sale->id.': SALE movements or receipt do not match its allocations';
        }
        if ($sale->status === 'Completed' && ($movements('SALE_CANCELLED')->count() !== 0 || $voided)) {
            $problems[] = 'sale '.$sale->id.': Completed, but it has SALE_CANCELLED movements or a voided receipt';
        }
        if ($sale->status === 'Cancelled' && ($movements('SALE_CANCELLED')->count() !== $rows || $moved('SALE_CANCELLED') !== $allocated || ! $voided)) {
            $problems[] = 'sale '.$sale->id.': Cancelled, but its SALE_CANCELLED movements or voided receipt do not match its allocations';
        }
        if ((clone $allocations)->join('medicine_batches', 'medicine_batches.id', '=', 'sale_item_batches.medicine_batch_id')->where('medicine_batches.branch_id', '!=', $sale->branch_id)->exists()) {
            $problems[] = 'sale '.$sale->id.': a batch of another branch was used';
        }
    }
    foreach (['sale_reference' => 'sales', 'receipt_number' => 'receipts'] as $column => $table) {
        $duplicates = DB::table($table)->where('organization_id', $org)->select($column)->groupBy($column)->havingRaw('count(*) > 1')->pluck($column)->all();
        if ($duplicates !== []) {
            $problems[] = 'duplicate '.$column.': '.implode(',', $duplicates);
        }
    }

    return $problems;
}

/**
 * The per-batch reconciliation of L20 (plan D21): received or Opening Stock + Adjustment In + Sale Cancelled - Adjustment
 * Out - Expired - Damaged - Sale = quantity_remaining, and never above quantity_received. A batch made by receiving or
 * Opening Stock starts from its ONE creating movement (PURCHASE_RECEIPT, or the ADJUSTMENT_IN whose notes start "Opening
 * Stock"). ONLY a batch this script made directly (ScriptBatches) has no creating movement: it starts from the balance
 * the script gave it; any other batch without exactly one creating movement is reported, never accepted as a valid start.
 *
 * @return list<string>
 */
function batchLedgerProblems(int $org): array
{
    $problems = [];
    $sums = DB::table('stock_movements')->where('organization_id', $org)->whereNotNull('medicine_batch_id')
        ->select('medicine_batch_id')
        ->selectRaw("SUM(CASE WHEN direction = 'IN' THEN quantity ELSE 0 END) AS total_in")
        ->selectRaw("SUM(CASE WHEN direction = 'OUT' THEN quantity ELSE 0 END) AS total_out")
        ->selectRaw("SUM(movement_type = 'PURCHASE_RECEIPT' OR (movement_type = 'ADJUSTMENT_IN' AND notes LIKE 'Opening Stock%')) AS creating")
        ->groupBy('medicine_batch_id')->get()->keyBy('medicine_batch_id');

    foreach (DB::table('medicine_batches')->where('organization_id', $org)->get(['id', 'quantity_received', 'quantity_remaining']) as $batch) {
        $row = $sums->get($batch->id);
        $creating = (int) ($row->creating ?? 0);
        $scriptMade = array_key_exists($batch->id, ScriptBatches::$start);

        if ($scriptMade ? $creating !== 0 : $creating !== 1) {
            $problems[] = 'batch '.$batch->id.': '.$creating.' creating movement(s)'.($scriptMade ? ' on a batch the script made itself' : ' (expected exactly one: receiving or Opening Stock)');

            continue;
        }

        $expected = ($scriptMade ? ScriptBatches::$start[$batch->id] : 0) + (int) ($row->total_in ?? 0) - (int) ($row->total_out ?? 0);
        if ($expected !== (int) $batch->quantity_remaining || (int) $batch->quantity_remaining > (int) $batch->quantity_received) {
            $problems[] = 'batch '.$batch->id.": the ledger gives $expected, the batch holds {$batch->quantity_remaining} of {$batch->quantity_received} received";
        }
    }

    return $problems;
}

/** A real sale made by the parent through SaleCheckoutService, by the main branch's Cashier; returns its id. */
function parentSale(array $world, array $lines): int
{
    $job = checkoutJob($world['cashier'], $world['main'], $lines);

    return app(SaleCheckoutService::class)->checkout(User::findOrFail($world['cashier']), Branch::findOrFail($world['main']), $job['payload'])->id;
}

/** A Cancel Sale request as the modal sends it (L12B). */
function cancelJob(int $saleId, int $userId): array
{
    return [
        'task' => 'http', 'method' => 'PATCH', 'uri' => '/sales/'.$saleId.'/cancel', 'user_id' => $userId,
        'payload' => ['_modal' => 'sale-cancel', 'reason' => 'Duplicate sale', 'note' => 'Concurrency check', 'form_complete' => '1'],
    ];
}

function saleStatus(int $saleId): string
{
    return (string) DB::table('sales')->where('id', $saleId)->value('status');
}

function cancelledCount(int $saleId): int
{
    return (int) DB::table('stock_movements')->where('movement_type', 'SALE_CANCELLED')->where('reference_id', $saleId)->count();
}

function remainingOf(MedicineBatch $batch): int
{
    return (int) DB::table('medicine_batches')->where('id', $batch->id)->value('quantity_remaining');
}

/** @param  list<int>  $batchIds */
function adjustmentCount(array $batchIds): int
{
    return (int) DB::table('stock_movements')->whereIn('medicine_batch_id', $batchIds)->where('reference_type', 'Adjustment')->count();
}

/** @return list<string> */
function duplicateAdjustmentReferences(int $org): array
{
    $duplicates = DB::table('stock_movements')->where('organization_id', $org)->where('reference_type', 'Adjustment')
        ->select('reference_number')->groupBy('reference_number')->havingRaw('count(*) > 1')->pluck('reference_number')->all();

    return $duplicates === [] ? [] : ['duplicate ADJ numbers: '.implode(',', $duplicates)];
}

/** @return list<string> */
function duplicateReferences(int $org): array
{
    $duplicates = DB::table('purchases')->where('organization_id', $org)->select('purchase_reference')->groupBy('purchase_reference')->havingRaw('count(*) > 1')->pluck('purchase_reference')->all();

    return $duplicates === [] ? [] : ['duplicate references: '.implode(',', $duplicates)];
}

/**
 * Starts one PHP process per job, all released at the same instant, and returns each one's result.
 *
 * @param  list<array<string, mixed>>  $jobs
 * @return list<array{ok: bool, retries: int, late: bool, error: ?string, data: mixed}>
 */
function runRound(string $root, array $jobs): array
{
    $at = microtime(true) + 6.0;
    $processes = [];

    foreach ($jobs as $job) {
        $process = proc_open(
            [PHP_BINARY, $root.'/scripts/concurrency-check.php', '--child'],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            $root,
        );

        fwrite($pipes[0], json_encode([...$job, 'at' => $at]));
        fclose($pipes[0]);
        $processes[] = [$process, $pipes];
    }

    $results = [];

    foreach ($processes as [$process, $pipes]) {
        $output = stream_get_contents($pipes[1]);
        $errors = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exit = proc_close($process);

        if (preg_match('/^RESULT (.+)$/m', (string) $output, $match) === 1) {
            $results[] = json_decode($match[1], true);
        } else {
            $results[] = ['ok' => false, 'retries' => 0, 'late' => false, 'error' => 'the process printed no result (exit '.$exit.'): '.trim(substr($errors.$output, 0, 700)), 'data' => null];
        }
    }

    return $results;
}

// ---------------------------------------------------------------------------------------------------------------------
// Child: wait for the starting line, do ONE thing, print one RESULT line.
// ---------------------------------------------------------------------------------------------------------------------

function runChild($app, HttpKernel $httpKernel): void
{
    $job = json_decode((string) stream_get_contents(STDIN), true);

    // Top-level transactions started: more than one for a single request means Laravel retried after a deadlock. The
    // duration of the last committed one is reported (for a checkout: how long it held the organization row).
    $started = 0;
    $beganAt = null;
    $txMs = null;
    Event::listen(TransactionBeginning::class, function (TransactionBeginning $event) use (&$started, &$beganAt): void {
        if ($event->connection->transactionLevel() === 1) {
            $started++;
            $beganAt = microtime(true);
        }
    });
    Event::listen(TransactionCommitted::class, function (TransactionCommitted $event) use (&$beganAt, &$txMs): void {
        if ($event->connection->transactionLevel() === 0 && $beganAt !== null) {
            $txMs = round((microtime(true) - $beganAt) * 1000, 1);
        }
    });

    $late = microtime(true) > $job['at'];

    while (microtime(true) < $job['at']) {
        usleep(200);
    }

    try {
        $data = runTask($job, $httpKernel);
        $ok = true;
        $error = null;
    } catch (Throwable $failure) {
        $data = null;
        $ok = false;
        $error = get_class($failure).': '.substr($failure->getMessage(), 0, 700);
    }

    echo 'RESULT '.json_encode(['ok' => $ok, 'retries' => max(0, $started - 1), 'late' => $late, 'error' => $error, 'data' => $data, 'tx_ms' => $txMs])."\n";
}

function runTask(array $job, HttpKernel $httpKernel): mixed
{
    switch ($job['task']) {
        case 'http':
            ChildActingAs::$userId = (int) $job['user_id'];
            $httpKernel->prependMiddlewareToGroup('web', ChildActingAs::class);
            $request = Request::create($job['uri'], $job['method'], $job['payload']);
            $request->headers->set('Accept', 'text/html');
            $response = $httpKernel->handle($request);

            return ['status' => $response->getStatusCode(), 'location' => $response->headers->get('Location')];

        case 'supplier-update':
            $supplier = Supplier::findOrFail($job['supplier_id']);
            (new SupplierService)->update($supplier, ['name' => $supplier->name, 'contact_person' => 'cc-'.bin2hex(random_bytes(3)), 'phone' => null, 'email' => null, 'address' => null, 'notes' => null], RecordStatus::Active);

            return 'saved';

        case 'medicine-update':
            $medicine = Medicine::findOrFail($job['medicine_id']);
            (new MedicineService)->update($medicine, $medicine->medicine_category_id, [
                'name' => $medicine->name, 'generic_name' => null, 'dosage_form' => $medicine->dosage_form, 'strength' => $medicine->strength, 'unit' => $medicine->unit,
                'selling_price' => $medicine->selling_price, 'reorder_level' => $medicine->reorder_level, 'description' => 'cc-'.bin2hex(random_bytes(3)),
            ], null);

            return 'saved';

        case 'medicine-price':
            // A medicine save that changes ONLY the selling price (L12 round W).
            $medicine = Medicine::findOrFail($job['medicine_id']);
            (new MedicineService)->update($medicine, $medicine->medicine_category_id, [
                'name' => $medicine->name, 'generic_name' => $medicine->generic_name, 'dosage_form' => $medicine->dosage_form, 'strength' => $medicine->strength, 'unit' => $medicine->unit,
                'selling_price' => $job['price'], 'reorder_level' => $medicine->reorder_level, 'description' => $medicine->description,
            ], null);

            return 'saved';

        case 'user-create':
            $actor = User::findOrFail($job['actor_id']);
            (new UserService)->create($actor, ['name' => 'Check '.$job['tag'], 'email' => 'check-'.$job['tag'].'@example.test', 'phone' => null, 'username' => null], RoleCode::Cashier, $job['branch_id'], 'a-long-enough-password', RecordStatus::Active);

            return 'saved';

        case 'user-deactivate':
            (new UserService)->deactivate(User::findOrFail($job['actor_id']), User::findOrFail($job['target_id']));

            return 'saved';

        case 'branch-create':
            (new BranchService)->create($job['org'], ['name' => 'Check '.$job['tag'], 'code' => 'C'.strtoupper(substr(md5($job['tag']), 0, 8)), 'phone' => null, 'email' => null, 'address' => 'Test road'], false);

            return 'saved';

        case 'branch-deactivate':
            (new BranchService)->deactivate(Branch::findOrFail($job['branch_id']));

            return 'saved';
    }

    throw new RuntimeException('Unknown task '.$job['task']);
}

<?php

/*
 * REAL PARALLEL CHECK of the purchase locks (L9, plan decision D16). Pest cannot do this: RefreshDatabase wraps each test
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
use App\Models\Medicine;
use App\Models\Organization;
use App\Models\Purchase;
use App\Models\Supplier;
use App\Models\User;
use App\Services\BranchService;
use App\Services\MedicineService;
use App\Services\SupplierService;
use App\Services\UserService;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Database\Events\TransactionBeginning;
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

$options = getopt('', ['child', 'wipe-pharmacare-test', 'rounds-b::', 'no-purchases', 'only-b']);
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

    // Investigation switches: --rounds-b=N repeats scenario B, --no-purchases leaves the purchases out of B, --only-b stops after B.
    $options = getopt('', ['rounds-b::', 'no-purchases', 'only-b']);
    $roundsB = (int) ($options['rounds-b'] ?? 5);
    $withPurchases = ! array_key_exists('no-purchases', $options);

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
    foreach (range(1, $roundsB) as $round) {
        $before = (int) DB::table('purchases')->where('organization_id', $world['org'])->count();
        $jobs = [];
        foreach ($withPurchases ? range(1, 4) : [] as $n) {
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
            $created === ($withPurchases ? 4 : 0) ? [] : ["$created purchases were created (expected 4)"],
            duplicateReferences($world['org']),
        ));
    }

    if (array_key_exists('only-b', $options)) {
        return count($failures) > 0 ? 1 : ($retries > 0 ? 3 : 0);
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
 * @return array{org: int, main: int, admin1: int, admin2: int, suppliers: array<int, int>, medicines: array<int, int>}
 */
function buildWorld(): array
{
    $org = Organization::factory()->create();
    $main = Branch::factory()->main()->create(['organization_id' => $org->id, 'name' => 'Main Branch']);
    $admin1 = User::factory()->admin()->create(['organization_id' => $org->id, 'branch_id' => null]);
    $admin2 = User::factory()->admin()->create(['organization_id' => $org->id, 'branch_id' => null]);

    return [
        'org' => $org->id,
        'main' => $main->id,
        'admin1' => $admin1->id,
        'admin2' => $admin2->id,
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

    // Top-level transactions started: more than one for a single request means Laravel retried after a deadlock.
    $started = 0;
    Event::listen(TransactionBeginning::class, function (TransactionBeginning $event) use (&$started): void {
        if ($event->connection->transactionLevel() === 1) {
            $started++;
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

    echo 'RESULT '.json_encode(['ok' => $ok, 'retries' => max(0, $started - 1), 'late' => $late, 'error' => $error, 'data' => $data])."\n";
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

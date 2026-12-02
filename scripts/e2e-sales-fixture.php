<?php

/*
 * TEST FIXTURE for tests/e2e-laravel/pos.spec.cjs and sales.spec.cjs, run only inside scripts/e2e-isolated.ps1 (L12).
 *
 * Sales History paging needs more than ten sales, and the refused-checkout spec needs stock to leave a batch while a
 * Point of Sale page is open. Clicking through that many sales would make the specs slow, so this script completes REAL
 * checkouts through App\Services\SaleCheckoutService (the same code as the Complete Sale button, with its locks, FEFO,
 * movements and receipts), one unit of the named medicine each (or <quantity> units: L12B's cancellation spec needs a sale
 * that spans two batches), as the given user in that user's working branch:
 *
 *   php scripts/e2e-sales-fixture.php "<medicine name>" <count> <user email> [Cash|"Mobile Money"] [quantity]
 *
 * It prints the sale references, one per line.
 *
 * Safety: it does nothing unless E2E_ISOLATED=1, the environment is `testing` and the DATABASE SERVER says it is MySQL (not
 * MariaDB) connected to `pharmacare_test` (the same checks as e2e-stock-fixture.php). It reads no secrets and prints no
 * password.
 */

use App\Models\Medicine;
use App\Models\User;
use App\Services\SaleCheckoutService;
use App\Support\ActiveBranch;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$server = DB::selectOne('select database() as db, version() as version');

if (getenv('E2E_ISOLATED') !== '1' || $app->environment() !== 'testing' || $server->db !== 'pharmacare_test' || str_contains(strtolower($server->version), 'mariadb')) {
    fwrite(STDERR, "Refused: this fixture only runs inside scripts/e2e-isolated.ps1 on MySQL pharmacare_test.\n");
    exit(2);
}

[$name, $count, $email, $payment] = [$argv[1] ?? '', (int) ($argv[2] ?? 0), $argv[3] ?? '', $argv[4] ?? 'Cash'];
$quantity = max(1, (int) ($argv[5] ?? 1));
$medicine = Medicine::query()->where('name', $name)->sole();
$user = User::query()->where('email', $email)->sole();
$branch = app(ActiveBranch::class)->branchFor($user);
$cents = (int) str_replace('.', '', $medicine->selling_price) * $quantity;

foreach (range(1, max(1, $count)) as $ignored) {
    $sale = app(SaleCheckoutService::class)->checkout($user, $branch, [
        'items' => [['medicine_id' => (string) $medicine->id, 'quantity' => (string) $quantity]],
        'customer_id' => '',
        'payment_method' => $payment,
        'amount_paid' => intdiv($cents, 100).'.'.str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT),
        'shown_total_cents' => (string) $cents,
        'form_complete' => '1',
    ]);

    echo $sale->sale_reference."\n";
}

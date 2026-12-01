<?php

/*
 * TEST FIXTURE for tests/e2e-laravel/stock.spec.cjs, run only inside scripts/e2e-isolated.ps1 (L11A).
 *
 * The app cannot make an expired or a depleted batch yet: receiving refuses a past expiry (plan D17) and nothing sells or
 * writes off stock until L11B / L12. Stock Details must still be checked in the browser with both, so this script adds them
 * to ONE medicine of the Main Branch, the way the Pest factories do:
 *
 *   php scripts/e2e-stock-fixture.php "<medicine name>" <run id>
 *
 *   EXP-<run>  5 units left, expired yesterday (Africa/Kampala)
 *   DEP-<run>  received 8, nothing left, expires in two years
 *
 * Safety: it does nothing unless E2E_ISOLATED=1, the environment is `testing` and the DATABASE SERVER says it is MySQL (not
 * MariaDB) connected to `pharmacare_test` (the same checks as e2e-db-check.php). It reads no secrets and prints no password.
 */

use App\Models\Branch;
use App\Models\Medicine;
use App\Models\MedicineBatch;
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

[$name, $run] = [$argv[1] ?? '', $argv[2] ?? ''];
$medicine = Medicine::query()->where('name', $name)->sole();
$branch = Branch::forOrganization($medicine->organization_id)->where('is_main', true)->sole();
$owner = ['organization_id' => $medicine->organization_id, 'branch_id' => $branch->id, 'medicine_id' => $medicine->id];

MedicineBatch::factory()->expired()->create([...$owner, 'batch_number' => 'EXP-'.$run, 'quantity_received' => 5, 'quantity_remaining' => 5]);
MedicineBatch::factory()->depleted()->create([...$owner, 'batch_number' => 'DEP-'.$run, 'quantity_received' => 8, 'expiry_date' => now()->addYears(2)->toDateString()]);

echo "Added EXP-{$run} and DEP-{$run} to {$medicine->name} in {$branch->name}.\n";

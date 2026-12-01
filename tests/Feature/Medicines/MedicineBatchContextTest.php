<?php

use App\Models\Branch;
use App\Models\Medicine;
use App\Models\MedicineBatch;
use App\Models\Organization;
use App\Models\SystemSetting;
use App\Support\ExpiryWarning;
use Illuminate\Support\Carbon;

/** A batch of this medicine in this branch. */
function batchOf(Medicine $medicine, Branch $branch, string $number, int $remaining, string $expiry): MedicineBatch
{
    return MedicineBatch::factory()->create([
        'organization_id' => $medicine->organization_id, 'branch_id' => $branch->id, 'medicine_id' => $medicine->id,
        'batch_number' => $number, 'quantity_received' => max($remaining, 1), 'quantity_remaining' => $remaining, 'expiry_date' => $expiry,
    ]);
}

/** The batch table rows of Medicine Details as [number, remaining, expiry, status]. */
function batchRows(string $html): array
{
    $table = substr($html, strpos($html, 'Batch / Expiry Context'));
    $table = substr($table, 0, strpos($table, '</table>'));
    preg_match_all('/<tr><td>([^<]*)<\/td><td class="numeric">(\d+)<\/td><td>([^<]*)<\/td><td><span class="badge-status (\w+)">([^<]*)<\/span><\/td><\/tr>/', $table, $rows, PREG_SET_ORDER);

    return array_map(fn (array $row): array => [$row[1], $row[2], $row[3], $row[4].' '.$row[5]], $rows);
}

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-06-15 22:00:00'));   // Africa/Kampala
});

test('the table shows the first four batches with stock, nearest expiry first, then the depleted ones; the count is every batch', function () {
    [, $organization, $branch] = signedInAs('pharmacist');
    $medicine = Medicine::factory()->create(['organization_id' => $organization->id]);
    batchOf($medicine, $branch, 'DEPLETED-SOON', 0, '2026-06-20');
    batchOf($medicine, $branch, 'SAFE', 8, '2027-01-01');
    batchOf($medicine, $branch, 'EXPIRED-WITH-STOCK', 5, '2026-06-01');
    batchOf($medicine, $branch, 'SOON', 3, '2026-07-10');
    batchOf($medicine, $branch, 'TODAY', 2, '2026-06-15');
    batchOf($medicine, $branch, 'DEPLETED-OLD', 0, '2026-06-18');

    $html = $this->get(route('medicines.show', $medicine))->assertOk()->getContent();

    expect(batchRows($html))->toBe([
        ['EXPIRED-WITH-STOCK', '5', '01 Jun 2026', 'danger Expired'],
        ['TODAY', '2', '15 Jun 2026', 'warning Expiring Soon'],
        ['SOON', '3', '10 Jul 2026', 'warning Expiring Soon'],
        ['SAFE', '8', '01 Jan 2027', 'success Safe'],
    ])
        ->and($html)->toContain('<span>Number of Batches</span><strong>6</strong>')
        // The nearest expiry among batches with stock that have not expired: today counts, the expired one does not.
        ->and($html)->toContain('<span>Nearest Valid Expiry</span><strong>15 Jun 2026</strong>')
        // Since L11A: the batches that have not expired (8 + 3 + 2), from the same rule as Current Stock.
        ->and($html)->toContain('<span>Current Saleable Stock</span><strong>13</strong>')
        // No batch is labelled "In Stock" (that is a medicine's stock status, not a batch's).
        ->and(strstr(strstr($html, 'Batch / Expiry Context'), '</table>', true))->not->toContain('In Stock');
});

test('depleted batches fill the table only after every batch with stock, and equal expiries keep the id order', function () {
    [, $organization, $branch] = signedInAs('admin');
    $medicine = Medicine::factory()->create(['organization_id' => $organization->id]);
    batchOf($medicine, $branch, 'EMPTY-A', 0, '2026-07-01');
    batchOf($medicine, $branch, 'LOT-1', 4, '2027-05-31');
    batchOf($medicine, $branch, 'LOT-2', 6, '2027-05-31');

    expect(array_column(batchRows($this->get(route('medicines.show', $medicine))->getContent()), 0))->toBe(['LOT-1', 'LOT-2', 'EMPTY-A']);
});

test('only depleted or expired batches leave no valid expiry', function () {
    [, $organization, $branch] = signedInAs('admin');
    $medicine = Medicine::factory()->create(['organization_id' => $organization->id]);
    batchOf($medicine, $branch, 'EMPTY', 0, '2027-01-01');
    batchOf($medicine, $branch, 'OLD', 5, '2026-06-14');

    $html = $this->get(route('medicines.show', $medicine))->getContent();

    expect($html)->toContain('<span>Nearest Valid Expiry</span><strong>—</strong>')->toContain('<span>Number of Batches</span><strong>2</strong>');
});

test('the warning period comes from the organization\'s settings, inclusive of its last day', function () {
    [, $organization, $branch] = signedInAs('admin');
    SystemSetting::factory()->create(['organization_id' => $organization->id, 'expiry_warning_days' => 200]);
    $medicine = Medicine::factory()->create(['organization_id' => $organization->id]);
    batchOf($medicine, $branch, 'DAY-200', 1, '2027-01-01');
    batchOf($medicine, $branch, 'DAY-201', 1, '2027-01-02');

    expect(array_column(batchRows($this->get(route('medicines.show', $medicine))->getContent()), 3))->toBe(['warning Expiring Soon', 'success Safe']);
});

test('without a settings row the approved default period is used', function () {
    $organization = Organization::factory()->create();

    expect(ExpiryWarning::days($organization))->toBe(ExpiryWarning::DEFAULT_DAYS)->and(ExpiryWarning::DEFAULT_DAYS)->toBe(30);

    SystemSetting::factory()->create(['organization_id' => $organization->id, 'expiry_warning_days' => 45]);

    expect(ExpiryWarning::days($organization))->toBe(45);
});

test('only the active branch\'s batches are shown and counted', function () {
    [, $organization, $main] = signedInAs('admin');
    $second = Branch::factory()->create(['organization_id' => $organization->id]);
    $medicine = Medicine::factory()->create(['organization_id' => $organization->id]);
    batchOf($medicine, $main, 'MAIN-LOT', 5, '2027-01-01');
    batchOf($medicine, $second, 'SECOND-LOT', 7, '2026-09-01');

    $html = $this->get(route('medicines.show', $medicine))->getContent();
    expect($html)->toContain('MAIN-LOT')->not->toContain('SECOND-LOT')->toContain('<span>Number of Batches</span><strong>1</strong>');

    $this->post(route('branch-context.update'), ['branch_id' => $second->id]);

    $html = $this->get(route('medicines.show', $medicine))->getContent();
    expect($html)->toContain('SECOND-LOT')->not->toContain('MAIN-LOT')->toContain('<span>Nearest Valid Expiry</span><strong>01 Sep 2026</strong>');
});

test('another organization\'s batches are never read', function () {
    [, $organization, $branch] = signedInAs('admin');
    $medicine = Medicine::factory()->create(['organization_id' => $organization->id]);
    MedicineBatch::factory()->create(['branch_id' => $branch->id, 'medicine_id' => $medicine->id, 'batch_number' => 'FOREIGN-LOT']);

    $this->get(route('medicines.show', $medicine))->assertDontSee('FOREIGN-LOT')->assertSee('No stock batches');
});

test('every role sees the same batch table, as the frozen screen', function () {
    [$organization, $branch] = organizationWithMainBranch();
    $medicine = Medicine::factory()->create(['organization_id' => $organization->id]);
    batchOf($medicine, $branch, 'LOT-1', 5, '2027-01-01');
    batchOf($medicine, $branch, 'LOT-2', 0, '2026-08-01');

    $tables = [];
    foreach (['admin', 'pharmacist', 'cashier'] as $role) {
        $html = $this->actingAs(userWithRole($role, $organization, $branch))->get(route('medicines.show', $medicine))->assertOk()->getContent();
        $tables[$role] = [batchRows($html), str_contains($html, '<span>Number of Batches</span><strong>2</strong>')];
    }

    expect($tables['pharmacist'])->toBe($tables['admin'])->and($tables['cashier'])->toBe($tables['admin'])->and($tables['admin'][0])->toHaveCount(2)->and($tables['admin'][1])->toBeTrue();
});

test('batch numbers are escaped', function () {
    [, $organization, $branch] = signedInAs('admin');
    $medicine = Medicine::factory()->create(['organization_id' => $organization->id]);
    batchOf($medicine, $branch, '<b>LOT</b>', 5, '2027-01-01');

    $this->get(route('medicines.show', $medicine))->assertSee('&lt;b&gt;LOT&lt;/b&gt;', false)->assertDontSee('<b>LOT</b>', false);
});

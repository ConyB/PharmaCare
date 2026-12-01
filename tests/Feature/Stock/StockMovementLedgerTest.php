<?php

use App\Enums\MovementDirection;
use App\Models\Branch;
use App\Models\Medicine;
use App\Models\MedicineBatch;
use App\Models\StockMovement;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-06-15 10:00:00'));   // Africa/Kampala
    [$this->user, $this->organization, $this->branch] = signedInAs('admin');
});

/** A batch of a new medicine of the signed-in organization, in the active branch unless another is given. */
function ledgerBatch(object $test, array $medicine = [], array $batch = [], ?Branch $branch = null): MedicineBatch
{
    $model = Medicine::factory()->create(['organization_id' => $test->organization->id, ...$medicine]);

    return stockBatch($model, $branch ?? $test->branch, 10, '2027-01-01', $batch);
}

function ledgerMovement(MedicineBatch $batch, array $attributes = []): StockMovement
{
    return StockMovement::factory()->create(['medicine_batch_id' => $batch->id, ...$attributes]);
}

/** The ledger table body only (the modals repeat names). */
function ledgerTable(string $html): string
{
    $start = strpos($html, '<tbody>');

    return substr($html, $start, strpos($html, '</tbody>', $start) - $start);
}

test('the page shows the frozen header and the four cards for the active branch', function () {
    $batch = ledgerBatch($this);
    ledgerMovement($batch, ['quantity' => 30, 'occurred_at' => '2026-06-15 08:00:00']);
    ledgerMovement($batch, ['quantity' => 12, 'occurred_at' => '2026-06-01 08:00:00']);
    ledgerMovement($batch, ['quantity' => 5, 'direction' => MovementDirection::Out, 'occurred_at' => '2026-06-10 08:00:00']);

    $html = $this->get(route('stock-movements.index'))->assertOk()
        ->assertSee('Stock Movements | ', false)->assertSee('Track inventory changes for Main Branch.')->getContent();

    expect($html)->toContain('<span class="stat-label">Total Movements</span><strong class="stat-value">3</strong>')
        ->toContain('<span class="stat-label">Units Moved In</span><strong class="stat-value">42</strong>')
        ->toContain('<span class="stat-label">Units Moved Out</span><strong class="stat-value">5</strong>')
        ->toContain('<span class="stat-label">Today&#039;s Movements</span><strong class="stat-value">1</strong>');
});

test('a row shows the frozen columns, and the reference type is in the table for every role', function (string $role) {
    [, $organization, $branch] = signedInAs($role);
    $person = userWithRole('pharmacist', $organization, $branch, ['name' => 'Pat Receiver']);
    $medicine = Medicine::factory()->create(['organization_id' => $organization->id, 'name' => 'Panadol', 'strength' => '500 mg', 'dosage_form' => 'Tablet', 'unit' => 'Pack']);
    $batch = stockBatch($medicine, $branch, 10, '2027-01-01', ['batch_number' => 'LOT-7']);
    ledgerMovement($batch, ['quantity' => 24, 'user_id' => $person->id, 'reference_type' => 'Purchase', 'reference_number' => 'PUR-2026-000042', 'occurred_at' => '2026-06-14 14:05:00']);

    $this->get(route('stock-movements.index'))->assertSeeInOrder([
        '14 Jun 2026<span class="movement-time">2:05 pm</span>',
        '<strong>Panadol</strong><span class="medicine-secondary">500 mg · Tablet</span>',
        '<td>LOT-7</td>',
        '<span class="badge-status neutral">Purchase Receipt</span>',
        '<span class="badge-status success"><i data-lucide="arrow-down-to-line" aria-hidden="true"></i>IN</span>',
        '<strong>24</strong><span class="movement-unit">Pack</span>',
        '<span class="movement-reference">PUR-2026-000042</span><span class="medicine-secondary">Purchase</span>',
        '<strong>Pat Receiver</strong><span class="medicine-secondary">Pharmacist</span>',
        'aria-label="View stock movement PUR-2026-000042"',
    ], false);
})->with(['admin', 'pharmacist']);

test('a movement without user or reference shows the frozen fallbacks', function () {
    ledgerMovement(ledgerBatch($this));

    $table = ledgerTable($this->get(route('stock-movements.index'))->getContent());

    expect($table)->toContain('<span class="movement-reference">—</span><span class="medicine-secondary">No source</span>')
        ->toContain('<strong>Unattributed</strong>');
});

test('movements are newest first, the id breaking ties, 10 per page with numbered pages', function () {
    $batch = ledgerBatch($this);
    foreach (range(1, 11) as $day) {
        ledgerMovement($batch, ['reference_number' => 'REF-'.str_pad((string) $day, 2, '0', STR_PAD_LEFT), 'occurred_at' => '2026-06-'.str_pad((string) $day, 2, '0', STR_PAD_LEFT).' 09:00:00']);
    }
    $tieFirst = ledgerMovement($batch, ['reference_number' => 'TIE-A', 'occurred_at' => '2026-06-11 09:00:00']);
    $tieSecond = ledgerMovement($batch, ['reference_number' => 'TIE-B', 'occurred_at' => '2026-06-11 09:00:00']);

    $first = $this->get(route('stock-movements.index'))->assertSee('Showing 1–10 of 13 movements')->assertSee('aria-label="Page 2"', false)->getContent();
    expect(ledgerTable($first))->toMatch('/TIE-B.*TIE-A.*REF-11.*REF-10.*REF-04/s')->not->toContain('REF-03');

    $this->get(route('stock-movements.index', ['page' => 2]))->assertSee('Showing 11–13 of 13 movements')->assertSeeInOrder(['REF-03', 'REF-02', 'REF-01']);
    $this->get(route('stock-movements.index', ['page' => 9]))->assertRedirect(route('stock-movements.index', ['page' => 2]));
    expect($tieSecond->id)->toBeGreaterThan($tieFirst->id);
});

test('one movement is counted as "movement"', function () {
    ledgerMovement(ledgerBatch($this));

    $this->get(route('stock-movements.index'))->assertSee('Showing 1–1 of 1 movement');
});

test('the direction filter', function () {
    $batch = ledgerBatch($this);
    ledgerMovement($batch, ['reference_number' => 'IN-ONE']);
    ledgerMovement($batch, ['reference_number' => 'OUT-ONE', 'direction' => MovementDirection::Out]);

    expect(ledgerTable($this->get(route('stock-movements.index', ['direction' => 'OUT']))->getContent()))->toContain('OUT-ONE')->not->toContain('IN-ONE')
        ->and(ledgerTable($this->get(route('stock-movements.index', ['direction' => 'IN']))->getContent()))->toContain('IN-ONE')->not->toContain('OUT-ONE');
});

test('the movement type filter offers only the types present in this branch', function () {
    $this->get(route('stock-movements.index'))->assertDontSee('<option value="PURCHASE_RECEIPT"', false);

    ledgerMovement(ledgerBatch($this), ['reference_number' => 'RECEIVED']);

    $this->get(route('stock-movements.index'))->assertSee('>Purchase Receipt</option>', false);
    expect(ledgerTable($this->get(route('stock-movements.index', ['type' => 'PURCHASE_RECEIPT']))->getContent()))->toContain('RECEIVED')
        ->and(ledgerTable($this->get(route('stock-movements.index', ['type' => 'SALE']))->getContent()))->toContain('RECEIVED');   // not offered: no filter
});

test('the medicine filter lists the organization medicines by name and filters', function () {
    $alpha = ledgerBatch($this, ['name' => 'Alpha Med']);
    $beta = ledgerBatch($this, ['name' => 'Beta Med']);
    Medicine::factory()->create(['name' => 'Foreign Med']);
    ledgerMovement($alpha, ['reference_number' => 'ALPHA-REF']);
    ledgerMovement($beta, ['reference_number' => 'BETA-REF']);

    $this->get(route('stock-movements.index'))->assertSeeInOrder(['>Alpha Med</option>', '>Beta Med</option>'], false)->assertDontSee('Foreign Med');
    expect(ledgerTable($this->get(route('stock-movements.index', ['medicine' => $beta->medicine_id]))->getContent()))->toContain('BETA-REF')->not->toContain('ALPHA-REF');
});

test('performed by lists only the users with a movement in the active branch, and filters', function () {
    $other = Branch::factory()->create(['organization_id' => $this->organization->id]);
    $here = userWithRole('pharmacist', $this->organization, $this->branch, ['name' => 'Here Person']);
    $there = userWithRole('pharmacist', $this->organization, $other, ['name' => 'There Person']);
    userWithRole('cashier', $this->organization, $this->branch, ['name' => 'Idle Person']);
    ledgerMovement(ledgerBatch($this), ['user_id' => $here->id, 'reference_number' => 'HERE-REF']);
    ledgerMovement(ledgerBatch($this), ['user_id' => $this->user->id, 'reference_number' => 'ADMIN-REF']);
    ledgerMovement(ledgerBatch($this, [], [], $other), ['user_id' => $there->id]);

    $this->get(route('stock-movements.index'))->assertSee('>Here Person</option>', false)
        ->assertDontSee('There Person')->assertDontSee('Idle Person');
    expect(ledgerTable($this->get(route('stock-movements.index', ['user' => $here->id]))->getContent()))->toContain('HERE-REF')->not->toContain('ADMIN-REF')
        ->and(ledgerTable($this->get(route('stock-movements.index', ['user' => $there->id]))->getContent()))->toContain('HERE-REF')->toContain('ADMIN-REF');   // not offered: no filter
});

test('Today and Last 7 Days use Kampala days: 23:59 yesterday and 00:01 today fall on the right sides', function () {
    $batch = ledgerBatch($this);
    ledgerMovement($batch, ['reference_number' => 'EIGHT-DAYS', 'occurred_at' => '2026-06-08 23:59:00']);
    ledgerMovement($batch, ['reference_number' => 'SIX-DAYS', 'occurred_at' => '2026-06-09 00:01:00']);
    ledgerMovement($batch, ['reference_number' => 'YESTERDAY-LATE', 'occurred_at' => '2026-06-14 23:59:00']);
    ledgerMovement($batch, ['reference_number' => 'TODAY-EARLY', 'occurred_at' => '2026-06-15 00:01:00']);

    $today = $this->get(route('stock-movements.index', ['date' => 'today']))->getContent();
    $week = ledgerTable($this->get(route('stock-movements.index', ['date' => '7']))->getContent());

    expect(ledgerTable($today))->toContain('TODAY-EARLY')->not->toContain('YESTERDAY-LATE')
        ->and($today)->toContain('<span class="stat-label">Today&#039;s Movements</span><strong class="stat-value">1</strong>')
        ->and($week)->toContain('TODAY-EARLY')->toContain('YESTERDAY-LATE')->toContain('SIX-DAYS')->not->toContain('EIGHT-DAYS');
});

test('Last 30 Days starts 29 days before today', function () {
    $batch = ledgerBatch($this);
    ledgerMovement($batch, ['reference_number' => 'DAY-29', 'occurred_at' => '2026-05-17 00:00:00']);
    ledgerMovement($batch, ['reference_number' => 'DAY-30', 'occurred_at' => '2026-05-16 23:59:59']);

    expect(ledgerTable($this->get(route('stock-movements.index', ['date' => '30']))->getContent()))->toContain('DAY-29')->not->toContain('DAY-30');
});

test('a custom range includes both whole days, and From after To shows the frozen message and no rows', function () {
    $batch = ledgerBatch($this);
    ledgerMovement($batch, ['reference_number' => 'BEFORE', 'occurred_at' => '2026-06-09 23:59:59']);
    ledgerMovement($batch, ['reference_number' => 'FIRST-DAY', 'occurred_at' => '2026-06-10 00:00:00']);
    ledgerMovement($batch, ['reference_number' => 'LAST-DAY', 'occurred_at' => '2026-06-12 23:59:59']);
    ledgerMovement($batch, ['reference_number' => 'AFTER', 'occurred_at' => '2026-06-13 00:00:00']);

    $range = ledgerTable($this->get(route('stock-movements.index', ['date' => 'custom', 'from' => '2026-06-10', 'to' => '2026-06-12']))->getContent());
    expect($range)->toContain('FIRST-DAY')->toContain('LAST-DAY')->not->toContain('BEFORE')->not->toContain('AFTER');

    $html = $this->get(route('stock-movements.index', ['date' => 'custom', 'from' => '2026-06-12', 'to' => '2026-06-10']))->assertOk()
        ->assertSee('From date must be before the to date.')->assertSee('No stock movements match the selected filters.')->getContent();
    expect(substr_count($html, 'is-invalid'))->toBe(2)
        ->and($html)->toContain('<span class="stat-label">Total Movements</span><strong class="stat-value">4</strong>');
});

test('a preset and From / To both apply, and invalid dates are no filter', function () {
    $batch = ledgerBatch($this);
    ledgerMovement($batch, ['reference_number' => 'OLD', 'occurred_at' => '2026-05-01 09:00:00']);
    ledgerMovement($batch, ['reference_number' => 'RECENT', 'occurred_at' => '2026-06-14 09:00:00']);

    expect(ledgerTable($this->get(route('stock-movements.index', ['date' => '7', 'from' => '2026-04-01']))->getContent()))->toContain('RECENT')->not->toContain('OLD')
        ->and(ledgerTable($this->get(route('stock-movements.index', ['from' => '2026-02-30', 'to' => 'abc']))->getContent()))->toContain('RECENT')->toContain('OLD');
});

test('search finds a medicine, a generic name, a batch, a reference or a user, and wildcards are literal', function (string $term, string $found) {
    $person = userWithRole('pharmacist', $this->organization, $this->branch, ['name' => 'Grace Stockkeeper']);
    ledgerMovement(ledgerBatch($this, ['name' => 'Alpha Tonic', 'generic_name' => 'Vitamin Blend'], ['batch_number' => 'LOT-ZZ9']), ['reference_number' => 'PUR-2026-000777', 'user_id' => $person->id]);
    ledgerMovement(ledgerBatch($this, ['name' => 'Other Med', 'generic_name' => null], ['batch_number' => '100%-LOT']), ['reference_number' => 'PUR-2026-000001']);

    $table = ledgerTable($this->get(route('stock-movements.index', ['search' => $term]))->getContent());

    expect($table)->toContain($found);
    $other = $found === 'PUR-2026-000777' ? 'PUR-2026-000001' : 'PUR-2026-000777';
    expect($table)->not->toContain($other);
})->with([
    'medicine name' => ['alpha', 'PUR-2026-000777'],
    'generic name' => ['VITAMIN', 'PUR-2026-000777'],
    'batch' => ['zz9', 'PUR-2026-000777'],
    'reference' => ['000777', 'PUR-2026-000777'],
    'user' => ['grace', 'PUR-2026-000777'],
    'literal percent' => ['100%', 'PUR-2026-000001'],
]);

test('the empty states differ for no movements, a search and filters', function () {
    $this->get(route('stock-movements.index'))->assertSee('No stock movements have been recorded yet.')
        ->assertSee('Inventory movements will appear here when controlled stock transactions occur.')->assertDontSee('Reset Filters');

    ledgerMovement(ledgerBatch($this));
    $this->get(route('stock-movements.index', ['search' => 'nothing-like-it']))->assertSee('No stock movements match your search.')
        ->assertSee('Try changing your search or filters to see matching inventory history.');
    $this->get(route('stock-movements.index', ['direction' => 'OUT']))->assertSee('No stock movements match the selected filters.')->assertSee('Reset Filters');
});

test('the detail modal follows the frozen fields; Reference Type is shown to the administrator only', function (string $role, bool $seesType) {
    [, $organization, $branch] = signedInAs($role);
    $medicine = Medicine::factory()->create(['organization_id' => $organization->id, 'name' => 'Amoxil', 'strength' => '250 mg', 'dosage_form' => 'Capsule', 'unit' => 'Box']);
    $batch = stockBatch($medicine, $branch, 10, '2027-01-01', ['batch_number' => 'LOT-3']);
    $movement = ledgerMovement($batch, ['quantity' => 15, 'reference_type' => 'Purchase', 'reference_number' => 'PUR-2026-000003', 'notes' => 'Stock received through controlled purchase receiving.', 'occurred_at' => '2026-06-14 09:30:00', 'user_id' => auth()->id()]);

    $html = $this->get(route('stock-movements.index'))->getContent();
    $modal = substr($html, strpos($html, 'id="movement-'.$movement->id.'"'));
    $modal = substr($modal, 0, strpos($modal, 'class="modal fade"', 10) ?: strlen($modal));

    expect($html)->toContain('data-bs-target="#movement-'.$movement->id.'"')
        ->and($modal)->toContain('Movement Details')->toContain('PUR-2026-000003 · Read-only inventory audit entry')
        ->toMatch('/<dt>Medicine<\/dt><dd>Amoxil <span class="text-secondary">250 mg · Capsule<\/span>.*<dt>Batch Number<\/dt><dd>LOT-3<\/dd>.*<dt>Branch<\/dt><dd>Main Branch<\/dd>.*Purchase Receipt.*<dt>Quantity<\/dt><dd>15 Box<\/dd>.*<dt>Date \/ Time<\/dt><dd>14 Jun 2026<span class="movement-time">9:30 am<\/span>.*<dt>Reference<\/dt><dd>PUR-2026-000003<\/dd>.*<dt>Performed By<\/dt>.*<dt>Notes \/ Reason<\/dt><dd>Stock received through controlled purchase receiving.<\/dd>/s')
        ->toContain('data-bs-target="#batch-'.$batch->id.'"')->toContain('View Batch')
        ->toContain('href="'.route('medicines.show', $medicine).'"')
        ->and(str_contains($modal, '<dt>Reference Type</dt>'))->toBe($seesType)
        // View Batch opens the batch's own modal on the same page.
        ->and($html)->toContain('<div class="modal fade" id="batch-'.$batch->id.'"');
})->with([
    'administrator' => ['admin', true],
    'pharmacist' => ['pharmacist', false],
]);

test('a movement without a batch has no View Batch button and shows the frozen fallback', function () {
    // medicine_batch_id is nullable (section 20); no workflow writes such a row yet, so the test inserts one directly.
    $batch = ledgerBatch($this);
    $looseId = DB::table('stock_movements')->insertGetId([
        'organization_id' => $this->organization->id, 'branch_id' => $this->branch->id, 'medicine_id' => $batch->medicine_id, 'medicine_batch_id' => null,
        'user_id' => null, 'movement_type' => 'PURCHASE_RECEIPT', 'direction' => 'IN', 'quantity' => 1, 'occurred_at' => '2026-06-15 09:00:00',
        'created_at' => now(), 'updated_at' => now(),
    ]);

    $html = $this->get(route('stock-movements.index'))->getContent();
    $modal = substr($html, strpos($html, 'id="movement-'.$looseId.'"'));
    $modal = substr($modal, 0, strpos($modal, 'class="modal fade"') ?: strlen($modal));

    expect(ledgerTable($html))->toContain('<td>Unavailable batch</td>')
        ->and($modal)->toContain('<dt>Batch Number</dt><dd>Unavailable batch</dd>')->toContain('Movement #'.$looseId)->not->toContain('View Batch');
});

test('another branch and another organization never appear in a row, an option, a card or a modal', function () {
    $other = Branch::factory()->create(['organization_id' => $this->organization->id]);
    $theirs = ledgerBatch($this, ['name' => 'Their Branch Med'], ['batch_number' => 'THEIR-LOT'], $other);
    $theirMovement = ledgerMovement($theirs, ['reference_number' => 'THEIR-REF', 'quantity' => 999]);
    $foreign = MedicineBatch::factory()->create(['batch_number' => 'FOREIGN-LOT']);
    ledgerMovement($foreign, ['reference_number' => 'FOREIGN-REF', 'quantity' => 888]);
    ledgerMovement(ledgerBatch($this), ['reference_number' => 'MINE', 'quantity' => 3]);

    $html = $this->get(route('stock-movements.index'))->getContent();

    expect($html)->toContain('MINE')->not->toContain('THEIR-REF')->not->toContain('THEIR-LOT')->not->toContain('FOREIGN')
        ->not->toContain('id="movement-'.$theirMovement->id.'"')->not->toContain('id="batch-'.$theirs->id.'"')
        ->toContain('<span class="stat-label">Units Moved In</span><strong class="stat-value">3</strong>')
        ->toContain('<span class="stat-label">Total Movements</span><strong class="stat-value">1</strong>');
});

test('the administrator sees the branch chosen in the shell', function () {
    $second = Branch::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Second Branch']);
    ledgerMovement(ledgerBatch($this), ['reference_number' => 'MAIN-REF']);
    ledgerMovement(ledgerBatch($this, [], [], $second), ['reference_number' => 'SECOND-REF']);

    $this->post(route('branch-context.update'), ['branch_id' => $second->id]);

    expect(ledgerTable($this->get(route('stock-movements.index'))->assertSee('Track inventory changes for Second Branch.')->getContent()))
        ->toContain('SECOND-REF')->not->toContain('MAIN-REF');
});

test('notes, references, batch numbers and names are escaped', function () {
    $person = userWithRole('pharmacist', $this->organization, $this->branch, ['name' => '<u>user</u>']);
    ledgerMovement(ledgerBatch($this, ['name' => '<b>med</b>'], ['batch_number' => '<i>lot</i>']), [
        'notes' => '<script>alert(1)</script>', 'reference_number' => '<em>ref</em>', 'reference_type' => '<s>type</s>', 'user_id' => $person->id,
    ]);

    $this->get(route('stock-movements.index'))
        ->assertDontSee('<script>alert(1)</script>', false)->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false)
        ->assertDontSee('<em>ref</em>', false)->assertDontSee('<i>lot</i>', false)->assertDontSee('<b>med</b>', false)
        ->assertDontSee('<s>type</s>', false)->assertDontSee('<u>user</u>', false);
});

test('bad input on the ledger is no server error', function (string $query) {
    ledgerMovement(ledgerBatch($this), ['reference_number' => 'STILL-HERE']);

    $this->get('/stock-movements?'.$query)->assertOk()->assertSee('STILL-HERE');
})->with([
    'nested arrays' => ['search[]=a&direction[]=IN&type[x]=1&medicine[]=1&user[][]=2&date[]=today&from[]=2026-01-01&to[]=x&page[]=2'],
    'invalid UTF-8' => ['direction=%FF&type=%C3&medicine=%FF&user=%FE&date=%FF&from=%FF&to=%C3%28'],
    'unknown values' => ['direction=SIDEWAYS&type=REFUND&medicine=999999&user=abc&date=tomorrow'],
    'huge numbers' => ['medicine=99999999999999999999999&user=1e99&page=99999999999999999999999'],
    'odd dates' => ['from=0000-00-00&to=9999-99-99'],
]);

test('invalid UTF-8 in the search is no server error', function () {
    $this->get('/stock-movements?search=%FF%FEbad')->assertOk();
});

test('the page runs the same number of queries for one movement and for five', function () {
    $person = userWithRole('pharmacist', $this->organization, $this->branch);
    ledgerMovement(ledgerBatch($this), ['user_id' => $person->id]);
    $this->get(route('stock-movements.index'));
    DB::enableQueryLog();
    $this->get(route('stock-movements.index'));
    $one = count(DB::getQueryLog());

    foreach (range(1, 4) as $ignored) {
        ledgerMovement(ledgerBatch($this), ['user_id' => $person->id]);
    }
    DB::flushQueryLog();
    $this->get(route('stock-movements.index'));

    expect(count(DB::getQueryLog()))->toBe($one);
});

test('opening the ledger and its filters changes no movement', function () {
    foreach (range(1, 3) as $ignored) {
        ledgerMovement(ledgerBatch($this));
    }
    $before = DB::table('stock_movements')->orderBy('id')->get()->toJson();

    $this->get(route('stock-movements.index'));
    $this->get(route('stock-movements.index', ['search' => 'x', 'date' => '7', 'direction' => 'IN']));
    $this->get(route('stock.index'));

    expect(DB::table('stock_movements')->orderBy('id')->get()->toJson())->toBe($before);
});

<?php

use App\Models\PurchaseItem;
use App\Support\ReceivingFieldRules as Rules;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** Unsaved purchase items with these ids and ordered quantities: [id => ordered]. */
function itemsOrdered(array $ordered): Collection
{
    return collect($ordered)->map(fn (int $quantity, int $id): PurchaseItem => (new PurchaseItem)->forceFill(['id' => $id, 'quantity_ordered' => $quantity]))->values();
}

/** One batch row as the form posts it. */
function batchRow(mixed $number = 'LOT-1', mixed $quantity = '5', mixed $manufacture = '', mixed $expiry = '2026-06-16'): array
{
    return ['batch_number' => $number, 'quantity_received' => $quantity, 'manufacture_date' => $manufacture, 'expiry_date' => $expiry];
}

/** check() on cleaned input, "today" being 15 June 2026. */
function checkRows(mixed $items, Collection $current, array $extra = []): array
{
    $input = Rules::clean(['items' => $items, 'form_complete' => '1', ...$extra]);

    return Rules::check($input, $current, Carbon::parse('2026-06-15'));
}

test('valid rows come back as exact values', function () {
    $result = checkRows([
        11 => ['batches' => [batchRow("  A\u{00A0} 1 ", '3', '2026-06-15', '2026-06-16'), batchRow('A-2', '2', '', '2099-12-31')]],
        12 => ['batches' => [batchRow('B-1', '4', '2000-01-01', '2030-01-01')]],
    ], itemsOrdered([11 => 5, 12 => 4]));

    expect($result['errors'])->toBe([])->and($result['rows'])->toBe([
        11 => [
            ['batch_number' => 'A 1', 'quantity' => 3, 'manufacture_date' => '2026-06-15', 'expiry_date' => '2026-06-16'],
            ['batch_number' => 'A-2', 'quantity' => 2, 'manufacture_date' => null, 'expiry_date' => '2099-12-31'],
        ],
        12 => [['batch_number' => 'B-1', 'quantity' => 4, 'manufacture_date' => '2000-01-01', 'expiry_date' => '2030-01-01']],
    ]);
});

test('a form without its last field was cut off and nothing else is checked', function () {
    $input = Rules::clean(['items' => [11 => ['batches' => [batchRow()]]]]);

    expect(Rules::check($input, itemsOrdered([11 => 5]), Carbon::parse('2026-06-15'))['errors'])->toBe(['receive' => Rules::CUT_OFF_MESSAGE]);
});

test('the posted items must be exactly the Draft\'s current items', function (mixed $items) {
    expect(checkRows($items, itemsOrdered([11 => 5, 12 => 4]))['errors'])->toBe(['stale' => Rules::STALE_MESSAGE]);
})->with([
    'one missing' => [[11 => ['batches' => [batchRow()]]]],
    'one extra' => [[11 => ['batches' => [batchRow()]], 12 => ['batches' => [batchRow('B', '4')]], 13 => ['batches' => [batchRow()]]]],
    'one replaced' => [[11 => ['batches' => [batchRow()]], 99 => ['batches' => [batchRow('B', '4')]]]],
    'a text key' => [[11 => ['batches' => [batchRow()]], 'abc' => ['batches' => [batchRow('B', '4')]]]],
    'no items' => [null],
    'items not a list' => ['items'],
]);

test('every item needs at least one row', function (mixed $item) {
    $result = checkRows([11 => $item], itemsOrdered([11 => 5]));

    expect($result['errors'])->toBe(['receive' => Rules::ADD_BATCH_MESSAGE, 'items.11' => Rules::ADD_BATCH_MESSAGE]);
})->with(['no rows' => [['batches' => []]], 'rows missing' => [[]], 'rows not a list' => [['batches' => 'x']], 'item not a list' => ['x']]);

test('an item has at most 20 rows and a receive at most 200', function () {
    $tooMany = checkRows([11 => ['batches' => array_fill(0, 21, batchRow('X', '1'))]], itemsOrdered([11 => 21]));

    expect($tooMany['errors']['items.11'])->toBe(Rules::TOO_MANY_FOR_ITEM_MESSAGE);

    $items = [];
    $ordered = [];
    foreach (range(1, 11) as $id) {
        $items[$id] = ['batches' => array_map(fn (int $n): array => batchRow("L$n", '1'), range(1, 19))];
        $ordered[$id] = 19;
    }

    expect(checkRows($items, itemsOrdered($ordered))['errors'])->toBe(['receive' => Rules::TOO_MANY_MESSAGE]);

    // Exactly the limits are fine.
    $items = array_slice($items, 0, 10, true);
    foreach ($items as $id => $item) {
        $items[$id]['batches'][] = batchRow('L20', '1');
    }

    expect(checkRows($items, itemsOrdered(array_fill_keys(array_keys($items), 20)))['errors'])->toBe([]);
});

test('the batch quantities must total exactly the ordered quantity, and that message comes first as in the frozen screen', function (array $quantities) {
    $rows = array_map(fn (string $quantity, int $n): array => batchRow("L$n", $quantity), $quantities, array_keys($quantities));

    $result = checkRows([11 => ['batches' => $rows]], itemsOrdered([11 => 5]));

    expect($result['errors']['items.11'])->toBe('Batch quantities must total exactly 5.')
        ->and($result['errors']['receive'])->toBe('Batch quantities must total exactly 5.');
})->with(['less' => [['2', '2']], 'more' => [['5', '1']]]);

test('a quantity must be a whole number from 1, written with digits only', function (mixed $quantity) {
    $result = checkRows([11 => ['batches' => [batchRow('L', $quantity)]]], itemsOrdered([11 => 5]));

    expect($result['errors']['items.11'])->toBe('Batch quantities must total exactly 5.')
        ->and($result['errors']['items.11.batches.0.quantity_received'])->toBe(Rules::QUANTITY_MESSAGE);
})->with(['0', '-5', '5.0', '5e0', '0x5', ' ', '', '4294967296', '99999999999999999999', [['5']], null]);

test('the largest quantity the column holds is accepted', function () {
    expect(checkRows([11 => ['batches' => [batchRow('L', '4294967295')]]], itemsOrdered([11 => 4294967295]))['errors'])->toBe([]);
});

test('every batch needs a number of at most 100 characters', function (mixed $number, ?string $message) {
    $result = checkRows([11 => ['batches' => [batchRow($number, '5')]]], itemsOrdered([11 => 5]));

    expect($result['errors']['items.11.batches.0.batch_number'] ?? null)->toBe($message);
})->with([
    'empty' => ['', Rules::NUMBER_MESSAGE],
    'only spaces' => ["  \u{00A0} ", Rules::NUMBER_MESSAGE],
    'not text' => [['x'], Rules::NUMBER_MESSAGE],
    '101 characters' => [str_repeat('a', 101), Rules::NUMBER_LENGTH_MESSAGE],
    '100 characters' => [str_repeat('a', 100), null],
    '100 accented letters' => [str_repeat('é', 100), null],
]);

test('the expiry date must be a real date after today (Africa/Kampala) and not after 2099', function (mixed $expiry, ?string $message) {
    $result = checkRows([11 => ['batches' => [batchRow('L', '5', '', $expiry)]]], itemsOrdered([11 => 5]));

    expect($result['errors']['items.11.batches.0.expiry_date'] ?? null)->toBe($message);
})->with([
    'yesterday' => ['2026-06-14', Rules::EXPIRY_MESSAGE],
    'today' => ['2026-06-15', Rules::EXPIRY_MESSAGE],
    'tomorrow' => ['2026-06-16', null],
    'missing' => ['', Rules::EXPIRY_MESSAGE],
    'not a calendar day' => ['2027-02-30', Rules::EXPIRY_MESSAGE],
    'another format' => ['16/06/2026', Rules::EXPIRY_MESSAGE],
    'a time added' => ['2026-06-16 00:00:00', Rules::EXPIRY_MESSAGE],
    'not text' => [['2026-06-16'], Rules::EXPIRY_MESSAGE],
    'last allowed' => ['2099-12-31', null],
    'too late' => ['2100-01-01', Rules::EXPIRY_TOO_LATE_MESSAGE],
]);

test('the manufacture date is optional, a real date, from 2000 and not after today', function (mixed $manufacture, ?string $message) {
    $result = checkRows([11 => ['batches' => [batchRow('L', '5', $manufacture, '2030-01-01')]]], itemsOrdered([11 => 5]));

    expect($result['errors']['items.11.batches.0.manufacture_date'] ?? null)->toBe($message);
})->with([
    'empty' => ['', null],
    'today' => ['2026-06-15', null],
    'tomorrow' => ['2026-06-16', Rules::MANUFACTURE_FUTURE_MESSAGE],
    'first allowed' => ['2000-01-01', null],
    'too early' => ['1999-12-31', Rules::MANUFACTURE_TOO_EARLY_MESSAGE],
    'not a calendar day' => ['2026-02-30', Rules::MANUFACTURE_INVALID_MESSAGE],
    'not text' => [['x'], Rules::MANUFACTURE_INVALID_MESSAGE],
]);

test('the expiry boundary follows the date given as today, so a receive at 23:30 in Kampala still counts that day', function () {
    $this->travelTo(Carbon::parse('2026-06-15 23:30:00'));
    $input = Rules::clean(['items' => [11 => ['batches' => [batchRow('L', '5', '', '2026-06-16')]]], 'form_complete' => '1']);

    expect(config('app.timezone'))->toBe('Africa/Kampala')
        ->and(Rules::check($input, itemsOrdered([11 => 5]), Carbon::today())['errors'])->toBe([]);
});

test('a batch number may appear once per item, ignoring case and spacing, but may repeat on another item', function () {
    $result = checkRows([
        11 => ['batches' => [batchRow('ab-1', '2'), batchRow(' AB-1 ', '3')]],
        12 => ['batches' => [batchRow('ab-1', '4')]],
    ], itemsOrdered([11 => 5, 12 => 4]));

    expect($result['errors'])->toBe([
        'receive' => Rules::DUPLICATE_MESSAGE,
        'items.11' => Rules::DUPLICATE_MESSAGE,
        'items.11.batches.1.batch_number' => Rules::DUPLICATE_MESSAGE,
    ]);
});

test('each item shows its own first message and the line under the cards shows the first one overall', function () {
    $result = checkRows([
        11 => ['batches' => [batchRow('A', '5', '', '2026-06-15')]],
        12 => ['batches' => [batchRow('', '4'), batchRow('C', 'x')]],
    ], itemsOrdered([11 => 5, 12 => 4]));

    expect($result['errors']['receive'])->toBe(Rules::EXPIRY_MESSAGE)
        ->and($result['errors']['items.11'])->toBe(Rules::EXPIRY_MESSAGE)
        ->and($result['errors']['items.12'])->toBe('Batch quantities must total exactly 4.')
        ->and($result['errors'])->toHaveKeys(['items.12.batches.0.batch_number', 'items.12.batches.1.quantity_received'])
        ->and($result['rows'])->toBe([]);
});

test('a row that is not a list is refused without an error', function () {
    $result = checkRows([11 => ['batches' => ['x', batchRow('L', '5')]]], itemsOrdered([11 => 5]));

    expect($result['errors']['items.11.batches.0.batch_number'])->toBe(Rules::NUMBER_MESSAGE);
});

test('clean() scrubs invalid UTF-8, keeps the item keys and never looks past one more than a limit', function () {
    $clean = Rules::clean([
        'items' => [11 => ['batches' => array_fill(0, 30, batchRow("LOT\xC3\x28", ' 5 '))], 'x' => 'y'],
        'form_token' => 't', 'form_complete' => '1', 'branch_id' => 9, 'status' => 'Received',
    ]);

    expect(array_keys($clean))->toBe(['items', 'form_token', 'form_complete'])
        ->and(array_keys($clean['items']))->toBe([11, 'x'])
        ->and($clean['items'][11]['batches'])->toHaveCount(21)
        ->and(mb_check_encoding($clean['items'][11]['batches'][0]['batch_number'], 'UTF-8'))->toBeTrue()
        ->and($clean['items'][11]['batches'][0]['quantity_received'])->toBe('5')
        ->and($clean['items']['x'])->toBeNull()
        ->and(Rules::clean($clean))->toBe($clean);
});

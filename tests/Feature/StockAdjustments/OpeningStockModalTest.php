<?php

use App\Enums\MovementType;
use App\Enums\RecordStatus;
use App\Models\Branch;
use App\Models\Medicine;
use App\Models\MedicineBatch;
use App\Models\StockMovement;
use App\Services\PurchaseService;
use App\Support\ActiveBranch;
use App\Support\StockAdjustmentFieldRules;
use Illuminate\Support\Carbon;

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-06-15 10:00:00'));   // Africa/Kampala
});

/** A user of the role signed in, with a medicine that has no batch yet. */
function openingWorld(object $test, string $role = 'admin'): void
{
    [$test->user, $test->organization, $test->branch] = signedInAs($role);
    $test->medicine = Medicine::factory()->create(['organization_id' => $test->organization->id, 'name' => 'Amoxil', 'reorder_level' => 10]);
}

test('only the administrator gets the Record Opening Stock button and modal', function (string $role, bool $sees) {
    openingWorld($this, $role);

    $html = $this->get(route('stock.show', $this->medicine))->assertOk()->getContent();

    expect(str_contains($html, 'data-modal-open="stock-opening"'))->toBe($sees)
        ->and(str_contains($html, 'id="stock-opening"'))->toBe($sees)
        ->and(str_contains($html, route('stock.opening-stock.store', $this->medicine)))->toBe($sees);
})->with([
    'administrator' => ['admin', true],
    'pharmacist' => ['pharmacist', false],
    'cashier' => ['cashier', false],
]);

test('the modal has no default expiry date and its own token', function () {
    openingWorld($this);

    $html = $this->get(route('stock.show', $this->medicine))->getContent();
    $modal = substr($html, strpos($html, 'id="stock-opening"'));
    preg_match_all('/name="form_token" value="([A-Za-z0-9]{40})"/', $html, $tokens);

    expect($modal)->toMatch('/name="expiry_date" value="" data-default=""/')
        ->toContain('min="2026-06-16"')
        ->and(array_unique($tokens[1]))->toHaveCount(2);
});

test('the pharmacist and the cashier get 403, also for another organization medicine', function (string $role) {
    openingWorld($this, $role);

    $this->post(route('stock.opening-stock.store', $this->medicine), openingStockPayload($this->branch))->assertForbidden();
    $this->post(route('stock.opening-stock.store', 999999), openingStockPayload($this->branch))->assertForbidden();

    expect(MedicineBatch::count())->toBe(0);
})->with(['pharmacist', 'cashier']);

test('another organization medicine is a 404 for the administrator', function () {
    openingWorld($this);
    $theirs = Medicine::factory()->create();

    $this->post(route('stock.opening-stock.store', $theirs), openingStockPayload($this->branch))->assertNotFound();
});

test('Opening Stock for a medicine with no batches: toast, figures, and a batch without supplier or purchase', function () {
    openingWorld($this);

    $this->post(route('stock.opening-stock.store', $this->medicine), openingStockPayload($this->branch, ['manufacture_date' => '2026-01-05', 'notes' => 'Go-live count']))
        ->assertRedirect(route('stock.show', $this->medicine))
        ->assertSessionHas('toast', ['type' => 'success', 'message' => 'Opening stock recorded: batch OPEN-1, 50 units (ADJ-2026-000001).']);

    $batch = MedicineBatch::sole();
    $html = $this->get(route('stock.show', $this->medicine))->getContent();
    $modal = substr($html, strpos($html, 'id="batch-'.$batch->id.'"'));

    expect($html)->toContain('<span>Saleable Stock</span><strong>50</strong>')->toContain('<span>Number of Batches</span><strong>1</strong>')
        ->toContain('<span class="badge-status success">In Stock</span>')
        ->and($modal)->toMatch('/<dt>Supplier<\/dt><dd>—<\/dd>.*<dt>Purchase Reference<\/dt><dd>—<\/dd>.*<dt>Purchase Cost<\/dt><dd>UGX 2,500.50<\/dd>/s')
        ->and(StockMovement::sole()->movement_type)->toBe(MovementType::AdjustmentIn)
        ->and(StockMovement::sole()->notes)->toBe('Opening Stock: Go-live count');
});

test('a refused Opening Stock reopens the modal with every typed value and the message', function () {
    openingWorld($this);
    $show = route('stock.show', $this->medicine);

    $html = $this->from($show)->followingRedirects()->post(route('stock.opening-stock.store', $this->medicine), openingStockPayload($this->branch, [
        'batch_number' => 'TYPED-9', 'quantity' => '7', 'manufacture_date' => '2026-02-02', 'expiry_date' => '2026-06-15', 'unit_cost' => '120.50', 'notes' => 'Typed',
    ]))->assertOk()->getContent();
    $modal = substr($html, strpos($html, 'id="stock-opening"'));

    expect($modal)->toContain('data-reopen')->toContain('value="TYPED-9"')->toContain('value="7"')->toContain('value="2026-02-02"')
        ->toContain('value="2026-06-15"')->toContain('value="120.50"')->toContain('Typed')
        ->toContain('Every batch needs a future expiry date.')
        ->and(MedicineBatch::count())->toBe(0);
});

test('every field message reaches the modal', function (array $overrides, string $field, string $message) {
    openingWorld($this);

    $this->post(route('stock.opening-stock.store', $this->medicine), openingStockPayload($this->branch, $overrides))->assertSessionHasErrors([$field => $message]);

    expect(MedicineBatch::count())->toBe(0);
})->with([
    'no batch number' => [['batch_number' => ''], 'batch_number', 'Every batch needs a number.'],
    'quantity 0' => [['quantity' => '0'], 'quantity', 'Batch quantity must be a whole number greater than zero.'],
    'no expiry' => [['expiry_date' => ''], 'expiry_date', 'Every batch needs a future expiry date.'],
    'manufacture in the future' => [['manufacture_date' => '2026-06-16'], 'manufacture_date', 'Manufacture date cannot be in the future.'],
    'cost 0' => [['unit_cost' => '0'], 'unit_cost', StockAdjustmentFieldRules::COST_ZERO_MESSAGE],
    'cost with three decimals' => [['unit_cost' => '1.005'], 'unit_cost', StockAdjustmentFieldRules::COST_MESSAGE],
    'note 1001' => [['notes' => str_repeat('n', 1001)], 'notes', StockAdjustmentFieldRules::NOTE_LENGTH_MESSAGE],
]);

test('the lot rule: same lot and expiry is a new batch, another expiry is refused, another medicine is free', function () {
    openingWorld($this);
    $other = Branch::factory()->create(['organization_id' => $this->organization->id]);
    stockBatch($this->medicine, $other, 0, '2027-03-01', ['batch_number' => 'LOT-1']);

    $this->post(route('stock.opening-stock.store', $this->medicine), openingStockPayload($this->branch, ['batch_number' => 'LOT-1', 'expiry_date' => '2027-04-01']))
        ->assertSessionHasErrors(['batch_number' => PurchaseService::lotMessage('LOT-1', 'Amoxil', '2027-03-01')]);
    $this->post(route('stock.opening-stock.store', $this->medicine), openingStockPayload($this->branch, ['batch_number' => 'LOT-1', 'expiry_date' => '2027-03-01']))
        ->assertSessionHas('toast.type', 'success');
    $second = Medicine::factory()->create(['organization_id' => $this->organization->id]);
    $this->post(route('stock.opening-stock.store', $second), openingStockPayload($this->branch, ['batch_number' => 'LOT-1', 'expiry_date' => '2028-01-01']))
        ->assertSessionHas('toast.type', 'success');

    expect(MedicineBatch::query()->where('batch_number', 'LOT-1')->count())->toBe(3);
});

test('an inactive medicine: the button is disabled, the warning shown, and the server refuses', function () {
    openingWorld($this);
    $this->medicine->forceFill(['status' => RecordStatus::Inactive])->save();

    $html = $this->get(route('stock.show', $this->medicine))->getContent();
    preg_match('/<button type="button" data-modal-open="stock-opening"[^>]*>/', $html, $button);

    expect($button[0])->toContain('title="An inactive medicine cannot receive opening stock."')->toMatch('/\sdisabled/')
        ->and($html)->toContain('data-inactive-warning');
    $this->post(route('stock.opening-stock.store', $this->medicine), openingStockPayload($this->branch))
        ->assertSessionHasErrors(['form' => StockAdjustmentFieldRules::inactiveMedicineMessage('Amoxil')]);

    expect(MedicineBatch::count())->toBe(0);
});

test('a branch switch after the page was opened is refused', function () {
    openingWorld($this);
    $second = Branch::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Second Branch']);

    $this->withSession([ActiveBranch::SESSION_KEY => $second->id])->post(route('stock.opening-stock.store', $this->medicine), openingStockPayload($this->branch))
        ->assertSessionHasErrors(['form' => StockAdjustmentFieldRules::branchChangedMessage('Second Branch')]);

    expect(MedicineBatch::count())->toBe(0);
});

test('the same form sent twice creates one batch', function () {
    openingWorld($this);
    $payload = openingStockPayload($this->branch);

    $this->post(route('stock.opening-stock.store', $this->medicine), $payload)->assertSessionHas('toast.type', 'success');
    $this->post(route('stock.opening-stock.store', $this->medicine), $payload)->assertSessionHas('toast', ['type' => 'info', 'message' => 'This stock change was already saved.']);

    expect(MedicineBatch::count())->toBe(1)->and(StockMovement::count())->toBe(1);
});

test('injected ownership and source fields change nothing', function () {
    openingWorld($this);
    $otherBranch = Branch::factory()->create(['organization_id' => $this->organization->id]);

    $this->post(route('stock.opening-stock.store', $this->medicine), openingStockPayload($this->branch, [
        'branch_id' => (string) $otherBranch->id, 'organization_id' => '999', 'supplier_id' => '1', 'purchase_item_id' => '1',
        'received_date' => '2020-01-01', 'quantity_remaining' => '999', 'user_id' => '999', 'reference_number' => 'ADJ-2000-000001',
    ]))->assertSessionHas('toast.type', 'success');

    $batch = MedicineBatch::sole();
    expect($batch->only(['branch_id', 'organization_id', 'supplier_id', 'purchase_item_id', 'quantity_remaining']))->toBe([
        'branch_id' => $this->branch->id, 'organization_id' => $this->organization->id, 'supplier_id' => null, 'purchase_item_id' => null, 'quantity_remaining' => 50,
    ])->and($batch->received_date->toDateString())->toBe('2026-06-15')
        ->and(StockMovement::sole()->only(['user_id', 'reference_number']))->toBe(['user_id' => $this->user->id, 'reference_number' => 'ADJ-2026-000001']);
});

test('bad input never causes a server error', function (array $overrides) {
    openingWorld($this);

    expect($this->post(route('stock.opening-stock.store', $this->medicine), [...openingStockPayload($this->branch), ...$overrides])->status())->toBe(302);
    $this->get(route('stock.show', $this->medicine))->assertOk();
    expect(MedicineBatch::count())->toBe(0);
})->with([
    'nested arrays' => [['batch_number' => ['a'], 'quantity' => [1], 'manufacture_date' => [[]], 'expiry_date' => ['x'], 'unit_cost' => ['1'], 'notes' => ['n'], 'form_branch_id' => ['1']]],
    'missing keys' => [['batch_number' => null, 'quantity' => null, 'expiry_date' => null, 'unit_cost' => null]],
    'huge numbers' => [['quantity' => str_repeat('9', 40), 'unit_cost' => str_repeat('9', 40)]],
    'exponent' => [['quantity' => '1e3', 'unit_cost' => '1e3']],
    'invalid UTF-8' => [['batch_number' => "\xFF", 'quantity' => "5\xFF", 'expiry_date' => "\xC3", 'unit_cost' => "\xFE"]],
]);

test('invalid UTF-8 in a batch number is replaced, never stored broken', function () {
    openingWorld($this);

    $this->post(route('stock.opening-stock.store', $this->medicine), openingStockPayload($this->branch, ['batch_number' => "LOT\xFF9"]))->assertSessionHas('toast.type', 'success');

    expect(mb_check_encoding(MedicineBatch::sole()->batch_number, 'UTF-8'))->toBeTrue();
});

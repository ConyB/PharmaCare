<?php

use App\Models\Supplier;

beforeEach(function () {
    [$this->admin, $this->organization, $this->main] = signedInAdministrator();
    $this->supplier = Supplier::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Existing', 'phone' => '+256 700 000000', 'email' => 'Info@Existing.test']);
});

/** Submits a failing Add or Edit form and returns the page it redirects back to. */
function failedSupplierSubmit(object $test, string $modal, ?Supplier $record, array $overrides = []): string
{
    $body = ['_modal' => $modal, ...supplierPayload(['name' => '']), ...$overrides];

    if ($record) {
        $body['_record'] = $record->id;
        $test->from(route('suppliers.index'))->put(route('suppliers.update', $record), $body)->assertRedirect(route('suppliers.index'));
    } else {
        $test->from(route('suppliers.index'))->post(route('suppliers.store'), $body)->assertRedirect(route('suppliers.index'));
    }

    return $test->get(route('suppliers.index'))->assertOk()->getContent();
}

test('a page with no failed form reopens nothing', function () {
    expect($this->get(route('suppliers.index'))->getContent())->not->toContain('data-reopen')->not->toContain('is-invalid');
});

test('the add and edit modals are large two-column forms with the frozen fields in the frozen order', function () {
    $html = $this->get(route('suppliers.index'))->getContent();

    expect($html)->toMatch('/id="supplier-add".*?modal-dialog modal-dialog-centered modal-lg/s')
        ->and($html)->toMatch('/id="supplier-edit".*?modal-dialog modal-dialog-centered modal-lg/s')
        ->and($html)->toContain('<div class="row gx-3">')
        ->and($html)->not->toContain('row g-3');

    preg_match('/id="supplier-add".*?<\/form>/s', $html, $modal);
    preg_match_all('/<label class="form-label" for="supplier-add-(\w+)">([^<]*?)(?: <span class="required-mark">\*<\/span>)?<\/label>/', $modal[0], $labels, PREG_SET_ORDER);

    expect(array_map(fn ($l) => [$l[1], $l[2]], $labels))->toBe([
        ['name', 'Supplier Name'], ['contact_person', 'Contact Person'], ['phone', 'Phone'], ['email', 'Email'], ['address', 'Address'], ['notes', 'Notes'], ['status', 'Status'],
    ]);
    expect($modal[0])->toContain('maxlength="180"')->toContain('maxlength="150"')->toContain('maxlength="30"')->toContain('inputmode="tel"')->toContain('inputmode="email"')
        ->toContain('Add Supplier</button>')
        ->and($html)->toMatch('/id="supplier-edit".*?Save Changes<\/button>/s');
});

test('a failed add reopens the add modal with its error and old input', function () {
    $html = failedSupplierSubmit($this, 'supplier-add', null, ['contact_person' => 'typed contact', 'status' => 'Inactive']);

    expect($html)->toMatch('/id="supplier-add"[^>]*data-reopen/')
        ->and($html)->not->toMatch('/id="supplier-edit"[^>]*data-reopen/')
        ->and($html)->toContain('Supplier name is required.')
        ->and($html)->toContain('typed contact')
        ->and($html)->toMatch('/id="supplier-add-status".*?<option value="Inactive" selected>/s')
        ->and($html)->toContain('Please correct the highlighted fields.');
    expect(Supplier::count())->toBe(1);
});

test('a failed edit reopens the edit modal for that record and keeps its errors', function () {
    $html = failedSupplierSubmit($this, 'supplier-edit', $this->supplier, ['name' => 'x', 'phone' => '123']);

    expect($html)->toMatch('/id="supplier-edit"[^>]*data-reopen/')
        ->and($html)->toContain('data-failed-record="'.$this->supplier->id.'"')
        ->and($html)->toContain(route('suppliers.update', $this->supplier))
        ->and($html)->toContain('Enter a valid business phone number.');
});

test('a duplicate name shows under the name field and the one error toast follows', function () {
    $html = failedSupplierSubmit($this, 'supplier-add', null, ['name' => 'existing']);

    expect($html)->toContain('A supplier with this name already exists.')->toContain('Please correct the highlighted fields.');
});

test('the add modal never carries the failed edit record', function () {
    $html = failedSupplierSubmit($this, 'supplier-edit', $this->supplier, ['name' => '']);

    expect($html)->not->toMatch('/id="supplier-add"[^>]*data-reopen/');
});

test('each edit button carries the supplier fields as escaped values and its own update url', function () {
    Supplier::factory()->create(['organization_id' => $this->organization->id, 'name' => '"><script>x</script>', 'address' => 'A "quoted" <b>line</b>']);

    $html = $this->get(route('suppliers.index'))->getContent();

    expect($html)->not->toContain('<script>x</script>')->not->toContain('<b>line</b>');

    preg_match('/data-modal-open="supplier-edit"\s+data-record-id="'.$this->supplier->id.'"\s+data-action="([^"]*)"\s+data-values="([^"]*)"/', $html, $match);
    expect(html_entity_decode($match[1]))->toBe(route('suppliers.update', $this->supplier))
        ->and(json_decode(html_entity_decode($match[2]), true))->toBe([
            'name' => 'Existing', 'contact_person' => null, 'phone' => '+256 700 000000', 'email' => 'Info@Existing.test', 'address' => null, 'notes' => null, 'status' => 'Active',
        ]);
});

test('the administrator gets Edit Supplier in the details modal, the pharmacist does not', function () {
    expect($this->get(route('suppliers.index'))->getContent())->toContain('data-supplier-detail-edit')->toContain('Edit Supplier');

    $this->actingAs(userWithRole('pharmacist', $this->organization, $this->main));
    $html = $this->get(route('suppliers.index'))->getContent();

    expect($html)->not->toContain('data-supplier-detail-edit')->not->toContain('id="supplier-edit"')->not->toContain('id="supplier-add"')
        ->toContain('id="supplier-details"');
});

test('the add button shows in the header and in the empty state for the administrator only', function () {
    Supplier::query()->delete();

    $this->get(route('suppliers.index'))->assertSee('No suppliers have been added yet.')->assertSee('data-modal-open="supplier-add"', false);

    $this->actingAs(userWithRole('pharmacist', $this->organization, $this->main));
    $this->get(route('suppliers.index'))->assertSee('No suppliers have been added yet.')->assertDontSee('Add Supplier')->assertDontSee('data-modal-open', false);
});

test('a filtered empty state has no add button, even for the administrator', function () {
    $this->get(route('suppliers.index', ['search' => 'zzz']))->assertSee('No suppliers match your search.')
        ->assertDontSee('No suppliers have been added yet.');
});

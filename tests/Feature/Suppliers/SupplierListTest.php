<?php

use App\Enums\RecordStatus;
use App\Models\Supplier;

beforeEach(function () {
    [$this->admin, $this->organization, $this->main] = signedInAdministrator();
});

function makeSupplier(object $test, array $attributes = []): Supplier
{
    return Supplier::factory()->create(['organization_id' => $test->organization->id, ...$attributes]);
}

/** @return list<string> the supplier names in the order the page shows them */
function listedSupplierNames(string $html): array
{
    preg_match_all('/<strong class="supplier-name">(.*?)<\/strong>/', $html, $matches);

    return array_map('html_entity_decode', $matches[1]);
}

test('suppliers are listed by name, ten to a page', function () {
    foreach (range(1, 11) as $number) {
        makeSupplier($this, ['name' => sprintf('Supplier %02d', 12 - $number)]);
    }

    $first = $this->get(route('suppliers.index'))->assertSee('Showing 1–10 of 11 suppliers')->getContent();
    expect(listedSupplierNames($first))->toBe(array_map(fn (int $n) => sprintf('Supplier %02d', $n), range(1, 10)));

    expect(listedSupplierNames($this->get(route('suppliers.index', ['page' => 2]))->assertSee('Showing 11–11 of 11 suppliers')->getContent()))->toBe(['Supplier 11']);
});

test('the footer says supplier for exactly one', function () {
    makeSupplier($this, ['name' => 'Only']);

    $this->get(route('suppliers.index'))->assertSee('Showing 1–1 of 1 supplier')->assertDontSee('1 suppliers');
});

test('a page past the end goes to the last real page', function () {
    makeSupplier($this, ['name' => 'Only']);

    $this->get(route('suppliers.index', ['page' => 9]))->assertRedirect(route('suppliers.index', ['page' => 1]));
});

test('each row shows the prototype columns with dashes for empty values', function () {
    makeSupplier($this, ['name' => 'Full One', 'contact_person' => 'Jane Doe', 'phone' => '+256 700 000000', 'email' => 'jane@example.test', 'address' => 'Plot 1, Test Road']);
    makeSupplier($this, ['name' => 'Bare One']);

    $html = $this->get(route('suppliers.index'))->getContent();

    expect($html)->toContain('<th>Supplier</th><th>Contact Person</th><th>Phone</th><th>Email</th><th>Status</th><th>Last Updated</th>')
        ->toContain('<span class="supplier-address">Plot 1, Test Road</span>')
        ->toContain('<span class="supplier-phone">+256 700 000000</span>')
        ->toContain('<span class="supplier-email" title="jane@example.test">jane@example.test</span>')
        ->toContain('<span class="supplier-address">—</span>')
        ->toContain('<span class="supplier-phone">—</span>')
        ->toContain('<span class="supplier-email" title="">—</span>')
        ->toContain(now()->format('d M Y'));
});

test('search finds a supplier by name, contact person, phone or email, ignoring case', function (string $field, string $value) {
    makeSupplier($this, ['name' => 'Needle', $field => $value]);
    makeSupplier($this, ['name' => 'Hay', 'contact_person' => 'straw', 'phone' => '+256 111 111111', 'email' => 'hay@example.test']);

    $names = listedSupplierNames($this->get(route('suppliers.index', ['search' => strtoupper(substr($value, 0, 6))]))->getContent());

    expect($names)->toContain($field === 'name' ? $value : 'Needle')->not->toContain('Hay');
})->with([
    'name' => ['name', 'Findable Co'],
    'contact' => ['contact_person', 'Findable Person'],
    'phone' => ['phone', '+256 777 123456'],
    'email' => ['email', 'findable@example.test'],
]);

test('search does not look at the address or notes', function () {
    makeSupplier($this, ['name' => 'Plain', 'address' => 'Findable Street', 'notes' => 'Findable note']);

    $this->get(route('suppliers.index', ['search' => 'Findable']))->assertSee('No suppliers match your search.');
});

test('a search with percent or underscore signs finds them literally', function () {
    makeSupplier($this, ['name' => '50% Off Ltd']);
    makeSupplier($this, ['name' => 'Other']);

    expect(listedSupplierNames($this->get(route('suppliers.index', ['search' => '%']))->getContent()))->toBe(['50% Off Ltd'])
        ->and(listedSupplierNames($this->get(route('suppliers.index', ['search' => '_ther']))->getContent()))->toBe([]);
});

test('arrays and unknown values in the query string are treated as no filter', function () {
    makeSupplier($this, ['name' => 'One']);

    $this->get('/suppliers?search[]=x&status[]=Active&page[]=2')->assertOk()->assertSee('One');
    $this->get('/suppliers?status=Bogus')->assertOk()->assertSee('One');
    $this->get('/suppliers?search='.str_repeat('a', 500))->assertOk();
});

test('the status filter works, alone and with a search, and pagination keeps the filters', function () {
    foreach (range(1, 12) as $number) {
        makeSupplier($this, ['name' => 'Active '.$number]);
    }
    makeSupplier($this, ['name' => 'Retired Active Word', 'status' => RecordStatus::Inactive]);
    makeSupplier($this, ['name' => 'Retired', 'status' => RecordStatus::Inactive]);

    expect(listedSupplierNames($this->get(route('suppliers.index', ['status' => 'Inactive']))->getContent()))->toBe(['Retired', 'Retired Active Word'])
        ->and(listedSupplierNames($this->get(route('suppliers.index', ['status' => 'Inactive', 'search' => 'word']))->getContent()))->toBe(['Retired Active Word']);

    $page = $this->get(route('suppliers.index', ['status' => 'Active', 'search' => 'Active']))->getContent();
    expect($page)->toContain('status=Active')->toContain('search=Active')->toContain('page=2');
});

test('the summary counts the whole organization, whatever the filters are', function () {
    makeSupplier($this, ['name' => 'One']);
    makeSupplier($this, ['name' => 'Two']);
    makeSupplier($this, ['name' => 'Three', 'status' => RecordStatus::Inactive]);
    Supplier::factory()->count(4)->create(); // another organization

    $html = $this->get(route('suppliers.index', ['search' => 'One']))->getContent();

    expect($html)->toMatch('/Total Suppliers<\/span><strong class="stat-value">3</')
        ->and($html)->toMatch('/Active Suppliers<\/span><strong class="stat-value">2</')
        ->and($html)->toMatch('/Inactive Suppliers<\/span><strong class="stat-value">1</');
});

test('there are three different empty states', function () {
    $this->get(route('suppliers.index'))->assertSee('No suppliers have been added yet.')->assertSee('Add your pharmacy suppliers to prepare for procurement.');

    makeSupplier($this, ['name' => 'Only']);

    $this->get(route('suppliers.index', ['search' => 'zzz']))->assertSee('No suppliers match your search.')->assertSee('Try another supplier name, contact, phone or email.');
    $this->get(route('suppliers.index', ['status' => 'Inactive']))->assertSee('No suppliers match the selected filters.')->assertSee('Reset filters to restore the supplier list.');
});

test('the pharmacist sees the list and details but no buttons that change anything', function () {
    $this->actingAs(userWithRole('pharmacist', $this->organization, $this->main));
    makeSupplier($this, ['name' => 'Look Only']);

    $this->get(route('suppliers.index'))
        ->assertOk()
        ->assertSee('Look Only')
        ->assertSee('data-supplier-details', false)
        ->assertDontSee('Add Supplier')
        ->assertDontSee('data-modal-open', false)
        ->assertDontSee('Import CSV')
        ->assertDontSee('data-confirm-form', false);

    $this->get(route('suppliers.index', ['search' => 'zzz']))->assertDontSee('Add Supplier');
});

test('supplier text is escaped in the list, the title attribute and the details data', function () {
    makeSupplier($this, ['name' => '<script>alert(1)</script>', 'contact_person' => '<b>x</b>', 'email' => '"><img src=x onerror=alert(2)>@a.b', 'address' => '<i>addr</i>']);

    $html = $this->get(route('suppliers.index'))->assertOk()->getContent();

    expect($html)->not->toContain('<script>alert(1)</script>')
        ->not->toContain('<b>x</b>')
        ->not->toContain('<img src=x')
        ->not->toContain('<i>addr</i>')
        ->toContain('&lt;script&gt;alert(1)&lt;/script&gt;');
});

test('the details data of a row is complete and carries the stored values', function () {
    makeSupplier($this, ['name' => 'Detail One', 'contact_person' => 'Jane', 'phone' => '+256 700 000000', 'email' => 'jane@example.test', 'address' => "Line 1\nLine 2", 'notes' => 'A note', 'status' => RecordStatus::Inactive]);

    $html = $this->get(route('suppliers.index'))->getContent();
    preg_match('/data-supplier-details="([^"]*)"/', $html, $match);
    $details = json_decode(html_entity_decode($match[1]), true);

    expect($details)->toMatchArray(['name' => 'Detail One', 'contact_person' => 'Jane', 'phone' => '+256 700 000000', 'email' => 'jane@example.test', 'address' => "Line 1\nLine 2", 'notes' => 'A note', 'status' => 'Inactive'])
        ->and($details['created'])->toBe(now()->format('d M Y'));
    // L9 replaced the prototype's "Purchase records will appear here" notice with the real history (SupplierPurchaseHistoryTest).
    expect($html)->toContain('<h3>Purchase History</h3>')
        ->not->toContain('Purchase records will appear here as procurement transactions are recorded.')
        ->and($details['purchases'])->toMatchArray(['count' => 0, 'total' => null, 'last_date' => null, 'rows' => [], 'branch' => 'Main Branch']);
});

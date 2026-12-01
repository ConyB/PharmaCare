<?php

use App\Models\Branch;
use App\Models\Medicine;
use App\Models\MedicineCategory;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    [$this->user, $this->organization, $this->branch] = signedInAs('admin');
});

function makeMedicine(object $test, array $attributes = []): Medicine
{
    return Medicine::factory()->create(['organization_id' => $test->organization->id, ...$attributes]);
}

test('the list is ordered by name and shows 5 per page with the footer text', function () {
    foreach (['Zinc', 'Amoxil', 'Brufen', 'Cetrine', 'Dolo', 'Eno', 'Folic'] as $name) {
        makeMedicine($this, ['name' => $name]);
    }

    $first = $this->get(route('medicines.index'))->assertOk();
    $first->assertSeeInOrder(['Amoxil', 'Brufen', 'Cetrine', 'Dolo', 'Eno'])->assertDontSee('Folic')->assertSee('Showing 1–5 of 7 medicines');

    $this->get(route('medicines.index', ['page' => 2]))->assertSeeInOrder(['Folic', 'Zinc'])->assertSee('Showing 6–7 of 7 medicines');
});

test('a row shows the prototype columns with money formatted and the active branch saleable stock', function () {
    $panadol = makeMedicine($this, ['name' => 'Panadol', 'generic_name' => 'Paracetamol', 'dosage_form' => 'Tablet', 'strength' => '500 mg', 'unit' => 'Pack', 'selling_price' => '25000.00', 'reorder_level' => 5]);
    makeMedicine($this, ['name' => 'Quinine', 'generic_name' => null, 'selling_price' => '1500.50']);
    stockBatch($panadol, $this->branch, 40, now()->addYear()->toDateString());

    $this->get(route('medicines.index'))
        ->assertSee('Paracetamol')
        ->assertSee('Tablet · 500 mg')
        ->assertSee('UGX 25,000')
        ->assertDontSee('UGX 25,000.00')
        ->assertSee('UGX 1,500.50')
        ->assertSeeInOrder(['Panadol', '<td class="numeric">40</td>', '<span class="badge-status success">In Stock</span>', 'Quinine', '<td class="numeric">0</td>', '<span class="badge-status danger">Out of Stock</span>'], false)
        ->assertSee('href="'.route('stock.show', $panadol).'" title="View stock for Panadol"', false)
        ->assertDontSee('type="button" data-unavailable="Current Stock" title="View stock for', false);
});

test('stock is not invented: expired stock and another branch never count, and the cards and the filter are real', function () {
    $other = Branch::factory()->create(['organization_id' => $this->organization->id]);
    $low = makeMedicine($this, ['name' => 'Low Med', 'reorder_level' => 10]);
    stockBatch($low, $this->branch, 4, now()->addDays(10)->toDateString());     // expiring soon, saleable
    stockBatch($low, $this->branch, 50, now()->subDay()->toDateString());       // expired: not saleable
    stockBatch($low, $other, 500, now()->addYear()->toDateString());            // another branch
    makeMedicine($this, ['name' => 'Gone Med']);

    $html = $this->get(route('medicines.index'))->assertOk()->getContent();

    expect($html)->toContain('<span class="stat-label">Low Stock Medicines</span><strong class="stat-value">1</strong><span class="stat-note">At reorder level</span>')
        ->toContain('<span class="stat-label">Out of Stock</span><strong class="stat-value">1</strong><span class="stat-note">No saleable stock</span>')
        ->toContain('<span class="stat-label">Expiring Batches</span><strong class="stat-value">1</strong><span class="stat-note">Within 30 days</span>')
        ->not->toMatch('/<select[^>]*id="medicineStockFilter"[^>]*disabled/')
        ->not->toContain('Available once stock is tracked')
        ->not->toContain('<td class="numeric">500</td>')
        ->not->toContain('<td class="numeric">54</td>');
    $this->get(route('medicines.index', ['stock' => 'Low Stock']))->assertSee('Low Med')->assertDontSee('Gone Med');
    $this->get(route('medicines.index', ['stock' => 'Out of Stock']))->assertSee('Gone Med')->assertDontSee('Low Med');
    $this->get(route('medicines.index', ['stock' => 'Banana']))->assertSee('Gone Med')->assertSee('Low Med')->assertDontSee('Reset Filters');
});

test('the active medicines card counts the whole organization, whatever the filters are', function () {
    makeMedicine($this);
    makeMedicine($this);
    makeMedicine($this, ['status' => 'Inactive']);
    Medicine::factory()->create(); // another organization

    $this->get(route('medicines.index', ['status' => 'Inactive']))->assertSee('<strong class="stat-value">2</strong>', false);
});

test('search finds a name, a generic name or a strength and ignores case', function (string $term, array $found) {
    makeMedicine($this, ['name' => 'Alpha Tonic', 'generic_name' => 'Vitamin Blend', 'strength' => '10 mg']);
    makeMedicine($this, ['name' => 'Beta Syrup', 'generic_name' => null, 'strength' => '250 mg/5 ml']);

    $response = $this->get(route('medicines.index', ['search' => $term]))->assertOk();

    foreach (['Alpha Tonic', 'Beta Syrup'] as $name) {
        in_array($name, $found, true) ? $response->assertSee($name) : $response->assertDontSee($name);
    }
})->with([
    'name' => ['ALPHA', ['Alpha Tonic']],
    'generic name' => ['vitamin', ['Alpha Tonic']],
    'strength' => ['250 mg', ['Beta Syrup']],
    'no match' => ['zzz', []],
]);

test('search wildcards are literal and an array search is no filter', function () {
    makeMedicine($this, ['name' => 'Alpha Tonic']);
    makeMedicine($this, ['name' => '100% Pure']);

    $this->get(route('medicines.index', ['search' => '%']))->assertSee('100% Pure')->assertDontSee('Alpha Tonic');
    $this->get(route('medicines.index', ['search' => '_']))->assertDontSee('Alpha Tonic')->assertDontSee('100% Pure');
    $this->get('/medicines?search[]=a&category[]=1&status[]=Active')->assertOk()->assertSee('Alpha Tonic')->assertSee('100% Pure');
});

test('the category filter lists only the active categories of the organization and filters', function () {
    $pain = MedicineCategory::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Pain Relief']);
    $old = MedicineCategory::factory()->inactive()->create(['organization_id' => $this->organization->id, 'name' => 'Retired Cat']);
    MedicineCategory::factory()->create(['name' => 'Foreign Cat']);
    makeMedicine($this, ['name' => 'In Pain', 'medicine_category_id' => $pain->id]);
    makeMedicine($this, ['name' => 'In Retired', 'medicine_category_id' => $old->id]);

    $this->get(route('medicines.index'))->assertSee('Pain Relief')->assertDontSee('Retired Cat</option>', false)->assertDontSee('Foreign Cat');
    $this->get(route('medicines.index', ['category' => $pain->id]))->assertSee('In Pain')->assertDontSee('In Retired');
});

test('an unknown, foreign, inactive or malformed category id is treated as no filter', function (string $kind) {
    $old = MedicineCategory::factory()->inactive()->create(['organization_id' => $this->organization->id]);
    $foreign = MedicineCategory::factory()->create();
    makeMedicine($this, ['name' => 'First One']);
    makeMedicine($this, ['name' => 'Second One']);

    $id = ['unknown' => '999999', 'foreign' => (string) $foreign->id, 'inactive' => (string) $old->id, 'text' => "1' or 1=1", 'wildcard' => '%'][$kind];

    $this->get(route('medicines.index', ['category' => $id]))->assertOk()->assertSee('First One')->assertSee('Second One');
})->with(['unknown', 'foreign', 'inactive', 'text', 'wildcard']);

test('the status filter and combined filters work and an unknown status is no filter', function () {
    $cat = MedicineCategory::factory()->create(['organization_id' => $this->organization->id]);
    makeMedicine($this, ['name' => 'Active Alpha', 'medicine_category_id' => $cat->id]);
    makeMedicine($this, ['name' => 'Retired Alpha', 'medicine_category_id' => $cat->id, 'status' => 'Inactive']);
    makeMedicine($this, ['name' => 'Active Beta']);

    $this->get(route('medicines.index', ['status' => 'Inactive']))->assertSee('Retired Alpha')->assertDontSee('Active Alpha');
    $this->get(route('medicines.index', ['status' => 'Active', 'search' => 'alpha', 'category' => $cat->id]))
        ->assertSee('Active Alpha')->assertDontSee('Retired Alpha')->assertDontSee('Active Beta');
    $this->get(route('medicines.index', ['status' => 'Banana']))->assertSee('Active Beta')->assertSee('Retired Alpha');
});

test('pagination links keep the filters and a page past the end goes to the last page', function () {
    foreach (range(1, 7) as $number) {
        makeMedicine($this, ['name' => 'Alpha '.$number]);
    }
    makeMedicine($this, ['name' => 'Other']);

    $html = $this->get(route('medicines.index', ['search' => 'alpha']))->getContent();
    expect($html)->toContain('search=alpha&amp;page=2');

    $this->get(route('medicines.index', ['search' => 'alpha', 'page' => 9]))->assertRedirect(route('medicines.index', ['search' => 'alpha', 'page' => 2]));
});

test('the empty states differ for no medicines and no matches', function () {
    $this->get(route('medicines.index'))->assertSee('No medicines have been added yet.')->assertSee('Add medicines to begin building the pharmacy catalog.');

    makeMedicine($this, ['name' => 'Something']);
    $this->get(route('medicines.index', ['search' => 'nothing-like-it']))
        ->assertSee('No medicines match the selected filters.')->assertSee('Reset filters to restore the medicine catalog.')->assertSee('Reset Filters');
});

test('the cashier empty state says no medicines are currently available', function () {
    signedInAs('cashier');

    $this->get(route('medicines.index'))->assertSee('No medicines have been added yet.')->assertSee('No medicines are currently available.')->assertDontSee('Add medicines to begin');
});

test('names are escaped', function () {
    makeMedicine($this, ['name' => '<script>alert(1)</script>', 'generic_name' => '<b>x</b>']);

    $this->get(route('medicines.index'))->assertDontSee('<script>alert(1)</script>', false)->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false)->assertDontSee('<b>x</b>', false);
});

test('the list runs the same number of queries for one medicine and for five', function () {
    makeMedicine($this);
    $this->get(route('medicines.index')); // the first request also loads the signed-in user's relations
    DB::enableQueryLog();
    $this->get(route('medicines.index'));
    $one = count(DB::getQueryLog());

    foreach (range(1, 4) as $ignored) {
        makeMedicine($this);
    }
    DB::flushQueryLog();
    $this->get(route('medicines.index'));

    expect(count(DB::getQueryLog()))->toBe($one);
});

test('the form grid spacing rule is important, because Bootstrap margin utilities are', function () {
    expect(file_get_contents(public_path('assets/css/medicines.css')))->toContain('.medicine-form-grid .mb-3 { margin-bottom:0 !important; }');
});

test('the frozen medicines stylesheet no longer has the stray dot that disabled its phone rules', function () {
    expect(file_get_contents(public_path('assets/css/medicines.css')))->not->toContain('.@media');
});
